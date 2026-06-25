<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();

header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');

define('STATUS_CACHE',         CONFIG_DIR . 'camera_status.json');
define('STATUS_LOG_FILE',      CONFIG_DIR . 'status_log.json');
define('MAX_LOG',              1000);
define('FAIL_THRESHOLD',       3);    // minimum consecutive failures before declaring offline
define('OFFLINE_CONFIRM_SECS', 60);   // must also be failing for this many seconds

$config = loadCameras();

$allCams = [];
foreach ($config['recorders'] as $rec) {
    $baseUrl = rtrim($rec['url'], '/');
    foreach ($rec['cameras'] ?? [] as $cam) {
        if (!empty($cam['enabled'])) {
            // InputProxy status: lightweight XML, no frame capture. Channel 101→id 1, 201→id 2, etc.
            $inputId  = (int)($cam['channel'] / 100);
            $allCams[] = [
                'id'       => $cam['id'],
                'name'     => $cam['name'],
                'recorder' => $rec['name'],
                'url'      => $baseUrl . '/ISAPI/ContentMgmt/InputProxy/channels/' . $inputId . '/status',
                'auth'     => $rec['username'] . ':' . $rec['password'],
            ];
        }
    }
}

if (empty($allCams)) {
    echo json_encode(['ok' => true, 'statuses' => [], 'offline_since' => []]);
    exit;
}

$cache = [];
if (file_exists(STATUS_CACHE)) {
    $cache = json_decode(file_get_contents(STATUS_CACHE), true) ?: [];
}

// Parallel GET requests per camera — GET is reliable with Digest auth on Hikvision;
// HEAD can return a TCP reset on some firmware versions, producing a false code=0.
// RETURNTRANSFER buffers the response (discarded after code check); on a local network
// this is fast and guarantees the HTTP code is always populated before curl_getinfo().
$mh      = curl_multi_init();
$handles = [];
foreach ($allCams as $cam) {
    $ch = curl_init($cam['url']);
    curl_setopt_array($ch, hikCurlOpts($cam['auth'], 10, 8));
    curl_multi_add_handle($mh, $ch);
    $handles[$cam['id']] = ['ch' => $ch, 'cam' => $cam];
}

do {
    $mrc = curl_multi_exec($mh, $active);
    if ($active) curl_multi_select($mh);
} while ($active > 0 && $mrc === CURLM_OK);

$now          = date('Y-m-d H:i:s');
$newCache     = [];
$statuses     = [];
$offlineSince = [];
$newOffline   = [];
$patchIds     = [];

foreach ($handles as $id => $item) {
    $ch   = $item['ch'];
    $cam  = $item['cam'];
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $body = curl_multi_getcontent($ch);

    curl_multi_remove_handle($mh, $ch);
    curl_close($ch);

    if ($code === 200 && $body) {
        // Parse <online>true</online> from InputProxy status response
        $xml       = hikParseXml($body);
        $reachable = $xml && strtolower(trim((string)$xml->online)) === 'true';
    } elseif ($code === 404) {
        // InputProxy not supported (analog DVR without IP channels) — keep last known status
        $prev      = $cache[$id] ?? null;
        $reachable = $prev ? (bool)$prev['online'] : true;
    } else {
        // code 0 = NVR unreachable (timeout/DNS/refused); 401/403 = auth failure; treat all as offline
        $reachable = false;
    }

    $prev      = $cache[$id] ?? null;
    $failCount = $prev['fail_count'] ?? 0;
    $wasOnline = $prev ? $prev['online'] : null;

    if ($reachable) {
        $wasConfirmedOffline = ($prev && $prev['online'] === false);
        $newCache[$id] = [
            'online'          => true,
            'checked'         => $now,
            'fail_count'      => 0,
            'first_fail_time' => null,
        ];
        if ($wasConfirmedOffline && isset($prev['offline_since'])) {
            $patchIds[$id] = max(0, time() - strtotime($prev['offline_since']));
        }
        $statuses[$id] = true;
    } else {
        $failCount++;
        $firstFail  = $prev['first_fail_time'] ?? $now;
        $failingFor = time() - strtotime($firstFail);

        $confirmedOffline = ($failCount >= FAIL_THRESHOLD) && ($failingFor >= OFFLINE_CONFIRM_SECS);
        $since = isset($prev['offline_since']) ? $prev['offline_since'] : $firstFail;

        $newCache[$id] = [
            'online'          => $confirmedOffline ? false : ($wasOnline ?? true),
            'checked'         => $now,
            'fail_count'      => $failCount,
            'first_fail_time' => $firstFail,
            'offline_since'   => $confirmedOffline ? $since : ($prev['offline_since'] ?? null),
        ];

        if ($confirmedOffline) {
            $offlineSince[$id] = $since;
            if (!$prev || $prev['online'] !== false) {
                $newOffline[] = [
                    'time'        => $since,
                    'camera_id'   => $id,
                    'camera_name' => $cam['name'],
                    'recorder'    => $cam['recorder'],
                    'event'       => 'offline',
                    'duration'    => null,
                ];
            }
        }
        $statuses[$id] = $confirmedOffline ? false : ($wasOnline ?? true);
    }
}
curl_multi_close($mh);

file_put_contents(STATUS_CACHE, json_encode($newCache), LOCK_EX);

if ($patchIds || $newOffline) {
    $log = file_exists(STATUS_LOG_FILE)
        ? (json_decode(file_get_contents(STATUS_LOG_FILE), true) ?: [])
        : [];

    $remaining = $patchIds;
    for ($i = count($log) - 1; $i >= 0 && $remaining; $i--) {
        $cid = $log[$i]['camera_id'] ?? '';
        if (isset($remaining[$cid]) && $log[$i]['event'] === 'offline' && $log[$i]['duration'] === null) {
            $log[$i]['duration'] = $remaining[$cid];
            unset($remaining[$cid]);
        }
    }

    foreach ($newOffline as $entry) $log[] = $entry;
    if (count($log) > MAX_LOG) $log = array_slice($log, -MAX_LOG);
    file_put_contents(STATUS_LOG_FILE, json_encode($log), LOCK_EX);
}

echo json_encode([
    'ok'           => true,
    'statuses'     => $statuses,
    'offline_since'=> $offlineSince,
]);
