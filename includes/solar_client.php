<?php
// SMA ennexOS / Sunny Portal client.
//
// Reproduces the PKCE OAuth2 login flow and REST calls used by the official
// ennexOS web app, as documented by the open-source "sma_ennexos_cloud"
// Python library (https://github.com/MauroDruwel/SMA-ennexOS-cloud). This is
// an unofficial/reverse-engineered API — SMA does not publish it — so calls
// beyond login/current-power/plant-name (get logs/events) are best-effort:
// if the shape of a response doesn't match what's expected, the raw JSON is
// surfaced instead of silently showing wrong data.
//
// The alternative is SMA's official, documented "Monitoring API"
// (https://developer.sma.de) which does expose a proper events/logs
// endpoint (GET /v1/plants/{plantId}/logs) — but it requires registering an
// app with SMA, OAuth2 client credentials, and the plant owner explicitly
// granting that app access inside ennexOS's "Third-party applications"
// settings. That's a one-time setup only the account owner can do, so it
// isn't wired up here.

define('SOLAR_AUTH_BASE', 'https://login.sma.energy/auth/realms/SMA');
define('SOLAR_TOKEN_URL', SOLAR_AUTH_BASE . '/protocol/openid-connect/token');
define('SOLAR_AUTHZ_URL', SOLAR_AUTH_BASE . '/protocol/openid-connect/auth');
define('SOLAR_CLIENT_ID', 'SPpbeOS');
define('SOLAR_REDIRECT',  'https://ennexos.sunnyportal.com/dashboard/initialize');
define('SOLAR_API_BASE',  'https://uiapi.sunnyportal.com/api/v1');

define('SOLAR_UA', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36');

class SolarApiException extends Exception {}

function solarB64Url(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function solarRandomString(int $bytes = 32): string {
    return solarB64Url(random_bytes($bytes));
}

/**
 * Shared curl handle helper: returns [httpCode, headersAssoc, body].
 */
function solarCurl(string $url, array $opts, string $cookieJar): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, $opts + [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERAGENT      => SOLAR_UA,
        CURLOPT_COOKIEJAR      => $cookieJar,
        CURLOPT_COOKIEFILE     => $cookieJar,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new SolarApiException('cURL error: ' . $err);
    }
    $code       = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $rawHeaders = substr($raw, 0, $headerSize);
    $body       = substr($raw, $headerSize);

    $headers = [];
    foreach (explode("\r\n", $rawHeaders) as $line) {
        if (strpos($line, ':') !== false) {
            [$k, $v] = explode(':', $line, 2);
            $headers[strtolower(trim($k))] = trim($v);
        }
    }
    return [$code, $headers, $body];
}

/**
 * Full PKCE OAuth2 login. Returns ['access_token'=>..., 'refresh_token'=>...].
 * Throws SolarApiException with a human-readable reason on failure.
 */
function solarLogin(string $username, string $password): array {
    $cookieJar     = tempnam(sys_get_temp_dir(), 'solar_ck_');
    $codeVerifier  = solarRandomString(32);
    $codeChallenge = solarB64Url(hash('sha256', $codeVerifier, true));
    $state         = solarRandomString(32);
    $nonce         = solarRandomString(32);

    try {
        // Step 1: GET the Keycloak login page.
        $authUrl = SOLAR_AUTHZ_URL . '?' . http_build_query([
            'response_type'        => 'code',
            'client_id'             => SOLAR_CLIENT_ID,
            'redirect_uri'          => SOLAR_REDIRECT,
            'scope'                 => 'openid profile',
            'state'                 => $state,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
            'nonce'                 => $nonce,
        ]);
        [$code, , $body] = solarCurl($authUrl, [CURLOPT_HTTPGET => true], $cookieJar);
        if ($code !== 200) {
            throw new SolarApiException("Could not load SMA login page (HTTP $code).");
        }
        if (!preg_match('/<form[^>]*\saction=["\']([^"\']+)["\']/i', $body, $m)) {
            throw new SolarApiException('Could not find the login form on the SMA login page (page layout may have changed).');
        }
        $formAction = html_entity_decode($m[1]);
        $formUrl    = solarResolveUrl(SOLAR_AUTHZ_URL, $formAction);

        // Step 2: POST credentials to the Keycloak login form.
        [$code, $headers] = solarCurl($formUrl, [
            CURLOPT_POST       => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'username'     => $username,
                'password'     => $password,
                'credentialId' => '',
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_FOLLOWLOCATION => false,
        ], $cookieJar);

        $location = $headers['location'] ?? null;
        if (!$location) {
            throw new SolarApiException('Login did not redirect — check the email/password (or 2FA may be required, which this integration cannot complete).');
        }
        $qs = [];
        parse_str((string)parse_url($location, PHP_URL_QUERY), $qs);
        $authCode = $qs['code'] ?? null;
        if (!$authCode) {
            $errDesc = $qs['error_description'] ?? $qs['error'] ?? 'no authorization code in redirect';
            throw new SolarApiException('Login failed: ' . $errDesc);
        }

        // Step 3: Exchange the authorization code for tokens.
        [$code, , $body] = solarCurl(SOLAR_TOKEN_URL, [
            CURLOPT_POST       => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type'    => 'authorization_code',
                'code'          => $authCode,
                'redirect_uri'  => SOLAR_REDIRECT,
                'code_verifier' => $codeVerifier,
                'client_id'     => SOLAR_CLIENT_ID,
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'Origin: https://ennexos.sunnyportal.com',
            ],
        ], $cookieJar);

        $token = json_decode($body, true);
        if ($code !== 200 || empty($token['access_token'])) {
            throw new SolarApiException('Token exchange failed (HTTP ' . $code . '): ' . substr($body, 0, 300));
        }
        return ['access_token' => $token['access_token'], 'refresh_token' => $token['refresh_token'] ?? null];
    } finally {
        @unlink($cookieJar);
    }
}

function solarResolveUrl(string $base, string $relative): string {
    if (preg_match('#^https?://#i', $relative)) return $relative;
    $baseParts = parse_url($base);
    $scheme = $baseParts['scheme'] ?? 'https';
    $host   = $baseParts['host'] ?? '';
    if ($relative[0] === '/') return "$scheme://$host$relative";
    return "$scheme://$host" . rtrim(dirname($baseParts['path'] ?? '/'), '/') . '/' . $relative;
}

function solarApiGet(string $token, string $path, array $params = []): array {
    $url = SOLAR_API_BASE . $path . ($params ? '?' . http_build_query($params) : '');
    $cookieJar = tempnam(sys_get_temp_dir(), 'solar_ck_');
    try {
        [$code, , $body] = solarCurl($url, [
            CURLOPT_HTTPGET   => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Accept: application/json, text/plain, */*',
                'Origin: https://ennexos.sunnyportal.com',
                'Referer: https://ennexos.sunnyportal.com/',
            ],
        ], $cookieJar);
        return ['code' => $code, 'body' => $body, 'json' => json_decode($body, true)];
    } finally {
        @unlink($cookieJar);
    }
}

function solarApiPost(string $token, string $path, array $jsonBody): array {
    $url = SOLAR_API_BASE . $path;
    $cookieJar = tempnam(sys_get_temp_dir(), 'solar_ck_');
    try {
        [$code, , $body] = solarCurl($url, [
            CURLOPT_POST       => true,
            CURLOPT_POSTFIELDS => json_encode($jsonBody),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
                'Accept: application/json, text/plain, */*',
                'Origin: https://ennexos.sunnyportal.com',
                'Referer: https://ennexos.sunnyportal.com/',
            ],
        ], $cookieJar);
        return ['code' => $code, 'body' => $body, 'json' => json_decode($body, true)];
    } finally {
        @unlink($cookieJar);
    }
}

/**
 * Fetch the raw navigation tree (GET /api/v1/navigation) — the same data
 * that backs ennexOS's org/plant sidebar (Portfolio > Plant > Device...,
 * ComponentType values seen in the app: Portfolio, PlantGroup, Plant,
 * SubPlant, Device). Its exact nesting shape (nested "children" vs a flat
 * list linked by parent references) isn't confirmed, so this is returned
 * raw for the caller to interpret defensively — see solarFlattenNavTree().
 */
function solarGetNavigation(string $token): array {
    return solarApiGet($token, '/navigation');
}

function solarDiscoverPlant(string $token): ?string {
    $r = solarApiGet($token, '/navigation');
    if ($r['code'] !== 200) return null;
    $nav = $r['json'];
    if (is_array($nav) && isset($nav[0]['componentId'])) return (string)$nav[0]['componentId'];
    if (is_array($nav) && isset($nav['componentId']))    return (string)$nav['componentId'];
    return null;
}

function solarGetPlantName(string $token, string $componentId): ?string {
    $r = solarApiGet($token, '/plants/' . rawurlencode($componentId));
    if ($r['code'] !== 200) return null;
    return $r['json']['name'] ?? null;
}

/**
 * Full GET /plants/{id} response — same call as solarGetPlantName() but
 * returning everything, since the exact field names for capacity/location
 * aren't documented and we want to inspect what's actually there (city,
 * nominal power, etc.) rather than assume.
 */
function solarGetPlantDetails(string $token, string $componentId): array {
    return solarApiGet($token, '/plants/' . rawurlencode($componentId));
}

/**
 * Today's PV yield (energy, in Wh) for a plant — POST /measurements/search,
 * mirroring the shape used by the open-source sma_ennexos_cloud library's
 * get_daily_energy() (channel "Measurement.Metering.TotWhOut.Pv", daily
 * resolution, "Dif" aggregate = the delta produced that day, not a running
 * total). Returns null if no value could be found in the response, so the
 * caller can distinguish "genuinely zero yield" from "couldn't parse it".
 */
// Formats a DateTime as a true UTC ISO-8601 string with a real "Z" suffix
// (converting first, not just appending the letter) — the earlier version
// of these two functions built the Bangkok-local time string and slapped a
// literal "Z" on it without converting, which mislabels a local time as UTC
// (off by the +7:00 offset). Kept as its own helper so both callers share
// the fix instead of drifting apart again.
function solarUtcIso(DateTime $dt): string {
    $utc = (clone $dt)->setTimezone(new DateTimeZone('UTC'));
    return $utc->format('Y-m-d\TH:i:s.000\Z');
}

function solarGetDailyYield(string $token, string $componentId): array {
    $tz    = new DateTimeZone('Asia/Bangkok');
    $now   = new DateTime('now', $tz);
    $start = (clone $now)->setTime(0, 0, 0);
    $r = solarApiPost($token, '/measurements/search', [
        'queryItems' => [[
            'componentId'    => $componentId,
            'channelId'      => 'Measurement.Metering.TotWhOut.Pv',
            'resolution'     => 'OneDay',
            'timezone'       => 'Asia/Bangkok',
            'aggregate'      => 'Dif',
            'multiAggregate' => 'Sum',
        ]],
        'dateTimeBegin' => solarUtcIso($start),
        'dateTimeEnd'   => solarUtcIso($now),
    ]);
    $wh = null;
    if ($r['code'] === 200 && is_array($r['json'])) {
        foreach ($r['json'] as $channel) {
            if (!is_array($channel) || ($channel['channelId'] ?? null) !== 'Measurement.Metering.TotWhOut.Pv') continue;
            foreach ($channel['values'] ?? [] as $v) {
                if (isset($v['value'])) { $wh = $v['value']; break 2; }
            }
        }
    }
    $r['wh'] = $wh;
    return $r;
}

/**
 * Monthly PV energy for a whole calendar year — POST /measurements/search
 * with resolution "OneMonth" over a full-year date range. This resolution
 * value is a guess by analogy with the confirmed-working "OneDay" used in
 * solarGetDailyYield() (SMA-style APIs commonly use this
 * OneX/{Day,Month,Year} naming) — not documented, so callers should treat
 * a completely empty result as "couldn't confirm this resolution works"
 * rather than "this plant made zero power all year".
 *
 * The end of the range is capped at "now" when $year is the current year —
 * requesting a range that runs into the future (e.g. Jan 1 of next year)
 * got rejected with a 400 validation error.
 *
 * Returns ['byMonth' => [1 => wh|null, ..., 12 => wh|null], 'code', 'body', 'json'].
 */
function solarGetMonthlyEnergy(string $token, string $componentId, int $year): array {
    $tz    = new DateTimeZone('Asia/Bangkok');
    $now   = new DateTime('now', $tz);
    $start = new DateTime("$year-01-01T00:00:00", $tz);
    $end   = new DateTime(($year + 1) . "-01-01T00:00:00", $tz);
    // OneMonth resolution appears to require the range to be aligned to whole
    // month boundaries, not just any day: the baseline years (Jan 1 -> Jan 1,
    // both 1st-of-month) succeeded, but capping at today's midnight (a day
    // boundary, but not a month boundary) still got dateTimeEnd rejected as
    // invalid_value. Cap at the start of the current month instead -- the
    // in-progress month is excluded entirely rather than partially included.
    $monthStart = (clone $now)->modify('first day of this month')->setTime(0, 0, 0);
    if ($end > $monthStart) $end = $monthStart;
    $r = solarApiPost($token, '/measurements/search', [
        'queryItems' => [[
            'componentId'    => $componentId,
            'channelId'      => 'Measurement.Metering.TotWhOut.Pv',
            'resolution'     => 'OneMonth',
            'timezone'       => 'Asia/Bangkok',
            'aggregate'      => 'Dif',
            'multiAggregate' => 'Sum',
        ]],
        'dateTimeBegin' => solarUtcIso($start),
        'dateTimeEnd'   => solarUtcIso($end),
    ]);
    $byMonth = array_fill(1, 12, null);
    if ($r['code'] === 200 && is_array($r['json'])) {
        foreach ($r['json'] as $channel) {
            if (!is_array($channel) || ($channel['channelId'] ?? null) !== 'Measurement.Metering.TotWhOut.Pv') continue;
            foreach ($channel['values'] ?? [] as $v) {
                if (!isset($v['time']) || !isset($v['value'])) continue;
                try {
                    $m = (new DateTime($v['time']))->format('n');
                    $byMonth[(int)$m] = $v['value'];
                } catch (Exception $e) { /* skip unparsable point */ }
            }
        }
    }
    $r['byMonth'] = $byMonth;
    return $r;
}

function solarGetCurrentPower(string $token, string $componentId): array {
    return solarApiGet($token, '/widgets/gauge/power', [
        'componentId' => $componentId,
        'type'        => 'PvProduction',
    ]);
}

/**
 * Pull recent plant event/message log ("customer messages" — the same
 * feature behind the bell icon / Messages page in the ennexOS web app,
 * where event codes like 8001 show up).
 *
 * POST /api/v1/customermessages/search — not in any public SMA doc, but
 * unlike the earlier /logs guess, this shape was read directly out of the
 * ennexOS app's own compiled source (its request-builder function and the
 * fields its results table binds to), not inferred from a sibling endpoint:
 *   request:  { componentId, from: <ISO8601>, offset: 0 }
 *   response: a plain JSON array of message objects, each carrying (at
 *             least) messageId (the event code), eventType,
 *             eventTypeExtension, traceLevel (severity), messageGroupTag,
 *             timestamp, count, plantId/plantName, deviceId/deviceName.
 * The human-readable message text shown in the real UI is composed
 * client-side from translation-key lookups (messageGroupTag/messageId
 * against i18n bundles), which isn't reproduced here — so "message" below
 * is assembled from the raw fields instead of real prose. The raw response
 * is always surfaced too, since this is still an unofficial endpoint.
 */
function solarGetEventLog(string $token, string $componentId, int $days = 30): array {
    $from = (new DateTime('now', new DateTimeZone('UTC')))->modify("-{$days} days");
    return solarApiPost($token, '/customermessages/search', [
        'componentId' => $componentId,
        'from'        => $from->format('Y-m-d\TH:i:s.000\Z'),
        'offset'      => 0,
    ]);
}
