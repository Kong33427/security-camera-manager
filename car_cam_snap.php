<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
set_time_limit(120);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

define('CAR_HOST',   'http://101.109.240.50:88');
define('CAR_HLS',    'http://101.109.240.50:6604');
define('CAR_USER',   'admin');
define('CAR_PASS',   'Thep.625');
define('FFMPEG_BIN', 'C:/ffmpeg/bin/ffmpeg.exe');

define('CAR_DEVICES', [
    '1135'        => '000000000000',
    '1ฒท-5994'   => '0130506',
    '2ฒง-6109'   => '617000140443',
    '2ฒน-8625'   => '117000040666',
    '2ฒฌ-9096'   => '717000090608',
    '3ฒฆ-8568'   => '117000040694',
    '3ฒส-1135'   => '0250363',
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
    'ตธ-4750'     => '618000150320',
    'นข-1723'     => '618000150938',
    'นร-888'      => '517000060166',
    'บล-3507'     => '418000181156',
    'ฒภ-1735'     => '717000090606',
    'ฒว-1631'     => '117000040692',
]);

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

// ffmpeg must be installed
if (!file_exists(FFMPEG_BIN)) {
    echo json_encode(['ok' => true, 'files' => [], 'note' => 'ffmpeg not installed at ' . FFMPEG_BIN]);
    exit;
}

// Login
$login = carGet('/StandardApiAction_login.action?account=' . urlencode(CAR_USER) . '&password=' . urlencode(CAR_PASS));
if (!$login || ($login['result'] ?? -1) !== 0 || empty($login['jsession'])) {
    echo json_encode(['ok' => true, 'files' => []]);
    exit;
}
$jsession = $login['jsession'];

// Batch device status
$allDevIds  = array_values(CAR_DEVICES);
$statusData = carGet('/StandardApiAction_getDeviceStatus.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode(implode(',', $allDevIds)) . '&driver=0');

$statusMap = [];
foreach ($statusData['status'] ?? [] as $s) {
    $statusMap[$s['id']] = $s;
}

// Collect snapshot targets: online vehicles, working channels only
$snapTargets = [];
foreach (CAR_DEVICES as $plate => $did) {
    if (($statusMap[$did]['ol'] ?? 0) !== 1) continue; // skip parked/offline

    // Initialize HLS session for this device (required before port 6604 responds)
    carGet('/StandardApiAction_getVideoDevice.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode($did));

    // Get per-channel detail
    $info = carGet('/StandardApiAction_getLoadDeviceInfo.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode($did));
    if (!$info || ($info['result'] ?? -1) != 0 || empty($info['devstaus'])) continue;

    $ds   = $info['devstaus'];
    $cc   = min(4, max(1, intval($ds['ChanNum'] ?? 4)));
    $lost = intval($ds['VideoLost'] ?? 0);
    $safe = preg_replace('/[^a-zA-Z0-9\-]/', '-', $plate);

    for ($i = 1; $i <= $cc; $i++) {
        if ($lost & (1 << ($i - 1))) continue; // skip no-signal channels
        $snapTargets[] = [
            'did'      => $did,
            'ch'       => $i - 1,   // 0-indexed in HLS URL
            'filename' => 'car-' . $safe . '-ch' . $i . '.jpg',
        ];
    }
}

// Prepare snapshot directory
$date    = date('Y-m-d');
$snapDir = __DIR__ . DIRECTORY_SEPARATOR . 'snapshots' . DIRECTORY_SEPARATOR . $date;
if (!is_dir($snapDir)) mkdir($snapDir, 0755, true);

$files = [];

if ($snapTargets) {
    // Launch all ffmpeg capture processes in parallel
    $handles = [];
    foreach ($snapTargets as $t) {
        $m3u8 = CAR_HLS . '/hls/1_' . $t['did'] . '_' . $t['ch'] . '_1.m3u8?JSESSIONID=' . $jsession;
        $out  = $snapDir . DIRECTORY_SEPARATOR . $t['filename'];
        // -t 20: limit input read time so ffmpeg doesn't hang on live streams
        $cmd  = '"' . FFMPEG_BIN . '" -y -t 20 -i "' . $m3u8 . '" -vframes 1 -q:v 2 "' . $out . '"';
        $desc = [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']];
        $proc = proc_open($cmd, $desc, $pipes);
        if ($proc) {
            $handles[] = [
                'proc'  => $proc,
                'pipes' => $pipes,
                'out'   => $out,
                'rel'   => 'snapshots/' . $date . '/' . $t['filename'],
            ];
        }
    }

    // Wait for all processes to complete
    foreach ($handles as $h) {
        stream_get_contents($h['pipes'][1]);
        stream_get_contents($h['pipes'][2]);
        fclose($h['pipes'][0]);
        fclose($h['pipes'][1]);
        fclose($h['pipes'][2]);
        proc_close($h['proc']);
        if (file_exists($h['out']) && filesize($h['out']) > 1000) {
            $files[] = $h['rel'];
        }
    }
}

echo json_encode(['ok' => true, 'files' => $files]);
