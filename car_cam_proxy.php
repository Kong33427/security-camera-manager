<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
@ini_set('display_errors', '0');
set_time_limit(60);

define('CAR_HOST', 'http://101.109.240.50:88');
define('CAR_USER', 'admin');
define('CAR_PASS', 'Thep.625');

define('CAR_DEVICES', [
    '1ฒท-5994'   => '0130506',
    '2ฒง-6109'   => '617000140443',
    '2ฒน-8625'   => '117000040666',
    '2ฒฌ-9096'   => '717000090608',
    '3ฒฆ-8568'   => '117000040694',
    '81-7892'     => '0250352',
    '81-8841'     => '117000040669',
    '81-9140'     => '0130552',
    '81-9298'     => '0200404',
    '82-3312'     => '418000180624',
    '82-3939'     => '117000040668',
    '82-4625'     => '418000180623',
    '88-5987'     => '717000090609',
    '88-8100'     => '117000060246',
    '89-1116'     => '0130577',
    'นข-1723'     => '618000150938',
    'ฒภ-1735'     => '717000090606',
]);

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

    $cc       = min(4, max(1, intval($info['ChanNum'] ?? 4)));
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
        'plate'    => $plate,
        'devIdno'  => $did,
        'online'   => $isOnline,
        'channels' => $channels,
        'repair'   => !empty($repairFlags[$plate]),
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
            $lostSince       = $prev['lost_since'] ?? null;
            $patchKeys[$key] = $lostSince ? max(0, time() - strtotime($lostSince)) : null;
        }
    }
}

file_put_contents($cacheFile, json_encode($newCache, JSON_UNESCAPED_UNICODE), LOCK_EX);

if ($patchKeys || $newLost) {
    $log = file_exists($logFile) ? (json_decode(file_get_contents($logFile), true) ?: []) : [];
    $remaining = $patchKeys;
    for ($i = count($log) - 1; $i >= 0 && $remaining; $i--) {
        $k = ($log[$i]['plate'] ?? '') . '|' . ($log[$i]['channel'] ?? '');
        if (isset($remaining[$k]) && $log[$i]['event'] === 'lost' && $log[$i]['duration'] === null) {
            $log[$i]['duration'] = $remaining[$k];
            unset($remaining[$k]);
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
