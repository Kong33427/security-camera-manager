<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
@ini_set('display_errors', '0');
set_time_limit(180);

require_once __DIR__ . '/includes/car_devices.php';
define('REC_HOST',    CAR_HOST);
define('REC_USER',    CAR_USER);
define('REC_PASS',    CAR_PASS);
define('REC_DEVICES', CAR_DEVICES);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// ── Input ─────────────────────────────────────────────────────────────────────
$plate    = $_GET['plate'] ?? '';
$queryAll = (strtoupper(trim($plate)) === 'ALL');
$debug    = !empty($_GET['debug']);

if ($queryAll) {
    $days     = max(1, min(14, (int)($_GET['days'] ?? 7)));   // cap at 14 for all-vehicle queries
    $vehicles = REC_DEVICES;
} else {
    $days    = max(1, min(30, (int)($_GET['days'] ?? 7)));
    $devIdno = REC_DEVICES[$plate] ?? null;
    if (!$devIdno) {
        echo json_encode(['ok' => false, 'error' => 'Unknown vehicle']);
        exit;
    }
    $vehicles = [$plate => $devIdno];
}

// Build date list (oldest first)
$dates = [];
for ($i = $days - 1; $i >= 0; $i--) {
    $dates[] = date('Y-m-d', strtotime("-{$i} days"));
}

// ── Login via Open API ────────────────────────────────────────────────────────
$loginCh = curl_init(REC_HOST . '/StandardApiAction_login.action?' . http_build_query([
    'account'  => REC_USER,
    'password' => REC_PASS,
]));
curl_setopt_array($loginCh, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_USERAGENT      => 'Mozilla/5.0',
]);
$loginBody = json_decode(curl_exec($loginCh), true);
curl_close($loginCh);

$jsession = $loginBody['jsession'] ?? null;
if (!$jsession || ($loginBody['result'] ?? -1) !== 0) {
    echo json_encode(['ok' => false, 'error' => 'Cannot login to car DVR']);
    exit;
}

// ── Exclude vehicles that are currently turned off (All-vehicles mode only) ───
// A parked/powered-off vehicle has no recording to evaluate — showing it as a
// coverage gap would be noise, not a real fault.
$excludedOffline = [];
if ($queryAll) {
    $statusCh = curl_init(REC_HOST . '/StandardApiAction_getDeviceStatus.action?' . http_build_query([
        'jsession' => $jsession,
        'devIdno'  => implode(',', array_values($vehicles)),
        'driver'   => '0',
    ]));
    curl_setopt_array($statusCh, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_USERAGENT      => 'Mozilla/5.0',
    ]);
    $statusBody = json_decode(curl_exec($statusCh), true);
    curl_close($statusCh);

    $onlineMap = [];
    foreach ($statusBody['status'] ?? [] as $s) {
        $onlineMap[$s['id']] = ($s['ol'] ?? 0) === 1;
    }
    foreach ($vehicles as $pl => $did) {
        if (empty($onlineMap[$did])) {
            $excludedOffline[] = $pl;
            unset($vehicles[$pl]);
        }
    }
}

// ── Fire all vehicle × date queries in parallel ───────────────────────────────
// Key format: "plate\x00date" to allow plates with any URL-safe characters
$mh      = curl_multi_init();
$handles = [];

foreach ($vehicles as $pl => $did) {
    foreach ($dates as $date) {
        [$yr, $mo, $da] = explode('-', $date);
        $url = REC_HOST . '/StandardApiAction_getVideoFileInfo.action?' . http_build_query([
            'DevIDNO'  => $did,
            'LOC'      => '1',
            'CHN'      => '-1',
            'YEAR'     => $yr,
            'MON'      => $mo,
            'DAY'      => $da,
            'RECTYPE'  => '-1',
            'FILEATTR' => '2',
            'BEG'      => '0',
            'END'      => '86399',
            'ARM1'     => '0',
            'ARM2'     => '0',
            'RES'      => '0',
            'STREAM'   => '0',
            'STORE'    => '0',
            'jsession' => $jsession,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_USERAGENT      => 'Mozilla/5.0',
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$pl . "\x00" . $date] = $ch;
    }
}

$running = null;
do {
    curl_multi_exec($mh, $running);
    curl_multi_select($mh, 0.5);
} while ($running > 0);

// ── Parse one day's API response body ────────────────────────────────────────
function parseDayBody($body, int $chanCount = 4) {
    $data     = ($body !== false && $body !== '') ? json_decode($body, true) : null;
    $fileList = $data['files'] ?? [];
    $success  = $data !== null && is_array($fileList);

    $byCh = [];
    foreach ($fileList as $f) {
        $chn = (int)($f['chn'] ?? -1);
        if ($chn < 0) continue;
        $chLabel = 'CH' . ($chn + 1);
        // Clamp to this day's 0–86400s window — a file can genuinely run past
        // midnight into the next day, and its raw 'end' reflects that. Without
        // clamping per-file, one such file can inflate the total past 86400s,
        // which then gets capped to 100% and hides a real gap earlier in the day.
        $beg = max(0, min(86400, (int)($f['beg'] ?? 0)));
        $end = max(0, min(86400, (int)($f['end'] ?? 0)));
        if ($end > $beg) {
            $byCh[$chLabel][] = ['beg' => $beg, 'end' => $end];
        }
    }

    $channels = [];
    for ($c = 1; $c <= $chanCount; $c++) {
        $chLabel = 'CH' . $c;
        $files   = $byCh[$chLabel] ?? [];

        usort($files, function ($a, $b) { return $a['beg'] - $b['beg']; });
        $merged = [];
        foreach ($files as $seg) {
            if (!$merged || $seg['beg'] > $merged[count($merged)-1]['end']) {
                $merged[] = $seg;
            } else {
                $merged[count($merged)-1]['end'] = max($merged[count($merged)-1]['end'], $seg['end']);
            }
        }

        $covSec = 0;
        foreach ($merged as $seg) $covSec += $seg['end'] - $seg['beg'];
        $covSec = min(86400, $covSec);
        $covPct = round($covSec / 864, 1);

        $channels[$chLabel] = [
            'files'        => count($files),
            'covered_sec'  => $covSec,
            'coverage_pct' => $covPct,
            'segs'         => array_map(function ($s) { return [$s['beg'], $s['end']]; }, $merged),
        ];
    }

    return [
        'channels'    => $channels,
        'total_files' => count($fileList),
        'api_ok'      => $success,
    ];
}

// ── Collect results ───────────────────────────────────────────────────────────
$allVehicleData = [];

foreach ($handles as $key => $ch) {
    [$pl, $date] = explode("\x00", $key, 2);
    $body = curl_multi_getcontent($ch);
    curl_multi_remove_handle($mh, $ch);
    curl_close($ch);
    $chanCount = carResolveChannelCount($pl, null)['count'];
    $allVehicleData[$pl][$date] = parseDayBody($body, $chanCount);
}
curl_multi_close($mh);

// ── Attach logged offline/lost/not_recording events for exact timing ──────────
$statusLogFile = CONFIG_DIR . 'car_status_log.json';
$statusLog     = [];
if (file_exists($statusLogFile)) {
    $statusLog = json_decode(file_get_contents($statusLogFile), true) ?: [];
}
// Events span every day from their start until they were resolved (duration known)
// or, if still unresolved (duration === null), until today — not just their start day.
$eventsByPlateDate = [];
foreach ($statusLog as $e) {
    $pl = $e['plate'] ?? null;
    $t  = $e['time']  ?? null;
    if (!$pl || !$t || !isset($vehicles[$pl])) continue;
    $ch = $e['channel'] ?? '';
    if (preg_match('/^CH(\d+)$/', $ch, $m) && (int)$m[1] > carResolveChannelCount($pl, null)['count']) continue;
    $startTs = strtotime($t);
    if ($startTs === false) continue;
    $endTs     = $e['duration'] !== null ? $startTs + (int)$e['duration'] : max($startTs, time());
    $startDate = date('Y-m-d', $startTs);
    $endDate   = date('Y-m-d', $endTs);
    foreach ($dates as $d) {
        if ($d >= $startDate && $d <= $endDate) {
            $eventsByPlateDate[$pl][$d][] = $e;
        }
    }
}
foreach ($allVehicleData as $pl => &$byDate) {
    foreach ($byDate as $date => &$dayData) {
        $dayEvents = $eventsByPlateDate[$pl][$date] ?? [];
        usort($dayEvents, function ($a, $b) { return strcmp($a['time'], $b['time']); });
        $dayData['events'] = $dayEvents;
    }
    unset($dayData);
}
unset($byDate);

// ── Output ────────────────────────────────────────────────────────────────────
if ($queryAll) {
    $channelCounts = [];
    foreach ($vehicles as $pl => $did) {
        $channelCounts[$pl] = carResolveChannelCount($pl, null)['count'];
    }
    echo json_encode([
        'ok'               => true,
        'mode'             => 'all',
        'plates'           => array_keys($vehicles),
        'dates'            => $dates,
        'vehicles'         => $allVehicleData,
        'excluded_offline' => $excludedOffline,
        'channel_counts'   => $channelCounts,
    ], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode([
        'ok'            => true,
        'mode'          => 'single',
        'plate'         => $plate,
        'devIdno'       => $devIdno,
        'dates'         => $dates,
        'days'          => $allVehicleData[$plate] ?? [],
        'channel_count' => carResolveChannelCount($plate, null)['count'],
    ], JSON_UNESCAPED_UNICODE);
}
