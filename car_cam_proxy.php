<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
@ini_set('display_errors', '0');
set_time_limit(60);

require_once __DIR__ . '/includes/car_devices.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function carGet(string $path): ?array {
    $ch = curl_init(CAR_HOST . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0',
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    return ($body !== false && $body !== '') ? json_decode($body, true) : null;
}

// Login
$login = carGet('/StandardApiAction_login.action?account=' . urlencode(CAR_USER) . '&password=' . urlencode(CAR_PASS));
if (!$login || ($login['result'] ?? -1) !== 0 || empty($login['jsession'])) {
    echo json_encode(['ok' => false, 'error' => 'Cannot connect to car DVR at ' . CAR_HOST]);
    exit;
}
$jsession = $login['jsession'];

// Batch device status (online flag + plate/vid)
$allDevIds = array_values(CAR_DEVICES);
$statusData = carGet('/StandardApiAction_getDeviceStatus.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode(implode(',', $allDevIds)) . '&driver=0');

$statusMap = [];
foreach ($statusData['status'] ?? [] as $s) {
    $statusMap[$s['id']] = $s;
}

// Per-channel detail for online devices — parallel via curl_multi
$infoMap    = [];
$onlineIds  = array_filter($allDevIds, function($did) use ($statusMap) { return ($statusMap[$did]['ol'] ?? 0) === 1; });

if ($onlineIds) {
    $mh      = curl_multi_init();
    $handles = [];
    foreach ($onlineIds as $did) {
        $ch = curl_init(CAR_HOST . '/StandardApiAction_getLoadDeviceInfo.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode($did));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0',
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$did] = $ch;
    }
    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.5);
    } while ($running > 0);
    foreach ($handles as $did => $ch) {
        $body = curl_multi_getcontent($ch);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
        if (!$body) continue;
        $info = json_decode($body, true);
        if ($info && ($info['result'] ?? -1) == 0 && isset($info['devstaus'])) {
            $infoMap[$did] = $info['devstaus'];
        }
    }
    curl_multi_close($mh);
}

// Load repair flags
$repairFlags = [];
$flagFile    = CONFIG_DIR . 'car_flags.json';
if (file_exists($flagFile)) {
    $decoded = json_decode(file_get_contents($flagFile), true);
    if (is_array($decoded)) $repairFlags = $decoded;
}

// Build car list
$cars = [];
foreach (CAR_DEVICES as $plate => $did) {
    $s        = $statusMap[$did] ?? null;
    $isOnline = ($s['ol'] ?? 0) === 1;
    $info     = $infoMap[$did] ?? null;

    $resolved = carResolveChannelCount($plate, isset($info['ChanNum']) ? intval($info['ChanNum']) : null);
    $cc       = $resolved['count'];
    $record   = intval($info['Record']    ?? 0);
    $lost     = intval($info['VideoLost'] ?? 0);

    $channels = [];
    for ($i = 1; $i <= $cc; $i++) {
        $bit = 1 << ($i - 1);
        if (!$isOnline) {
            $status = 'parked';          // whole device offline → vehicle turned off, not a fault
        } elseif ($lost & $bit) {
            $status = 'lost';
        } elseif ($record & $bit) {
            $status = 'recording';
        } else {
            $status = 'online';
        }
        $channels[] = ['ch' => $i, 'name' => 'CH' . $i, 'status' => $status];
    }

    $cars[] = [
        'plate'          => $plate,
        'devIdno'        => $did,
        'online'         => $isOnline,
        'channels'       => $channels,
        'repair'         => !empty($repairFlags[$plate]),
        'channel_source' => $resolved['source'],
    ];
}

// ── Status logging ───────────────────────────────────────────────────────────
$logFile   = CONFIG_DIR . 'car_status_log.json';
$cacheFile = CONFIG_DIR . 'car_status_cache.json';
$prevCache = [];
if (file_exists($cacheFile)) {
    $decoded = json_decode(file_get_contents($cacheFile), true);
    if (is_array($decoded)) $prevCache = $decoded;
}

$newCache  = [];
$newLost   = [];
$patchKeys = [];
$now       = date('Y-m-d H:i:s');

foreach ($cars as $car) {
    $plate = $car['plate'];

    // Track device-level online/offline (the GPS unit's 'ol' flag itself)
    $devKey        = $plate . '|DEVICE';
    $prevDev       = $prevCache[$devKey] ?? null;
    $prevDevOnline = $prevDev['online'] ?? null;
    $newCache[$devKey] = ['online' => $car['online'], 'checked' => $now];
    if ($car['online']) {
        if ($prevDevOnline === false) {
            $since = $prevDev['offline_since'] ?? null;
            $patchKeys['offline|' . $devKey] = $since ? max(0, time() - strtotime($since)) : null;
        }
    } else {
        $newCache[$devKey]['offline_since'] = ($prevDevOnline === false && isset($prevDev['offline_since']))
            ? $prevDev['offline_since'] : $now;
        if ($prevDevOnline !== null && $prevDevOnline !== false) {
            $newLost[] = ['time' => $now, 'plate' => $plate, 'channel' => 'DEVICE', 'event' => 'offline', 'duration' => null];
        }
    }

    foreach ($car['channels'] as $ch) {
        $key        = $plate . '|' . $ch['name'];
        $status     = $ch['status'];
        $prev       = $prevCache[$key] ?? null;
        $prevStatus = $prev['status'] ?? null;

        $newCache[$key] = ['status' => $status, 'checked' => $now];

        if ($status === 'lost') {
            $newCache[$key]['lost_since'] = ($prevStatus === 'lost' && isset($prev['lost_since']))
                ? $prev['lost_since'] : $now;
            if ($prevStatus !== null && $prevStatus !== 'lost') {
                $newLost[] = ['time' => $now, 'plate' => $plate, 'channel' => $ch['name'], 'event' => 'lost', 'duration' => null];
            }
        } elseif ($prevStatus === 'lost') {
            $lostSince = $prev['lost_since'] ?? null;
            $patchKeys['lost|' . $key] = $lostSince ? max(0, time() - strtotime($lostSince)) : null;
        }

        // Track not_recording: vehicle online but camera not recording
        if ($status === 'online') {
            if ($prevStatus !== 'online') {
                $newCache[$key]['not_rec_since'] = $now;
                if ($prevStatus !== null) {
                    $newLost[] = ['time' => $now, 'plate' => $plate, 'channel' => $ch['name'], 'event' => 'not_recording', 'duration' => null];
                }
            } else {
                $newCache[$key]['not_rec_since'] = $prev['not_rec_since'] ?? $now;
            }
        } elseif ($prevStatus === 'online') {
            $nr = $prev['not_rec_since'] ?? null;
            $patchKeys['not_recording|' . $key] = $nr ? max(0, time() - strtotime($nr)) : null;
        }
    }
}

file_put_contents($cacheFile, json_encode($newCache, JSON_UNESCAPED_UNICODE), LOCK_EX);

if ($patchKeys || $newLost) {
    $log = file_exists($logFile) ? (json_decode(file_get_contents($logFile), true) ?: []) : [];
    $remaining = $patchKeys;
    for ($i = count($log) - 1; $i >= 0 && $remaining; $i--) {
        $evKey = ($log[$i]['event'] ?? '') . '|' . ($log[$i]['plate'] ?? '') . '|' . ($log[$i]['channel'] ?? '');
        if (isset($remaining[$evKey]) && $log[$i]['duration'] === null) {
            $log[$i]['duration'] = $remaining[$evKey];
            unset($remaining[$evKey]);
        }
    }
    foreach ($newLost as $entry) $log[] = $entry;
    if (count($log) > 1000) $log = array_slice($log, -1000);
    file_put_contents($logFile, json_encode($log, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

// Sort: online first, then by plate
usort($cars, function ($a, $b) {
    if ($a['online'] !== $b['online']) return $b['online'] - $a['online'];
    return strcmp($a['plate'], $b['plate']);
});

echo json_encode(['ok' => true, 'cars' => $cars]);
