<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');

$recId  = $_GET['rec_id'] ?? '';
$config = loadCameras();
$rec    = null;
foreach ($config['recorders'] as $r) {
    if ($r['id'] === $recId) { $rec = $r; break; }
}
if (!$rec) { echo json_encode(['ok' => false, 'message' => 'Recorder not found.']); exit; }

$base = rtrim($rec['url'], '/');
$auth = $rec['username'] . ':' . $rec['password'];

$curlBase = hikCurlOpts($auth, 5, 3);

// Build target list: NVR first, then cameras with stored IPs
$targets = [];
$targets[] = ['type' => 'nvr', 'label' => $rec['name'], 'url' => $base . '/ISAPI/System/time'];
foreach ($rec['cameras'] as $cam) {
    $ip = trim($cam['ip'] ?? '');
    if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) continue;
    $targets[] = [
        'type'  => 'camera',
        'label' => $cam['name'],
        'ip'    => $ip,
        'url'   => 'http://' . $ip . '/ISAPI/System/time',
    ];
}

// Fire all requests in parallel
$mh      = curl_multi_init();
$handles = [];
foreach ($targets as $i => $t) {
    $ch = curl_init($t['url']);
    curl_setopt_array($ch, $curlBase + [CURLOPT_USERPWD => $auth]);
    curl_multi_add_handle($mh, $ch);
    $handles[$i] = $ch;
}
do {
    $mrc = curl_multi_exec($mh, $active);
    if ($active) curl_multi_select($mh);
} while ($active > 0 && $mrc === CURLM_OK);

$serverNow = new DateTime('now', new DateTimeZone('Asia/Bangkok'));
$serverTs  = $serverNow->getTimestamp();

$nvrResult     = null;
$cameraResults = [];

foreach ($targets as $i => $t) {
    $ch   = $handles[$i];
    $body = curl_multi_getcontent($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_multi_remove_handle($mh, $ch);
    curl_close($ch);

    $result          = parseTime($body, $code, $err, $serverTs);
    $result['label'] = $t['label'];
    if (isset($t['ip'])) $result['ip'] = $t['ip'];

    if ($t['type'] === 'nvr') $nvrResult = $result;
    else $cameraResults[] = $result;
}
curl_multi_close($mh);

echo json_encode([
    'ok'          => true,
    'server_time' => $serverNow->format('Y-m-d H:i:s'),
    'nvr'         => $nvrResult,
    'cameras'     => $cameraResults,
]);

function parseTime(?string $body, int $code, string $err, int $serverTs): array {
    if ($err)          return ['ok' => false, 'error' => $err];
    if ($code === 401) return ['ok' => false, 'error' => 'Authentication failed'];
    if ($code === 0)   return ['ok' => false, 'error' => 'Unreachable'];
    if ($code !== 200) return ['ok' => false, 'error' => 'HTTP ' . $code];
    if (!$body)        return ['ok' => false, 'error' => 'Empty response'];

    $xml = hikParseXml($body);
    if (!$xml) return ['ok' => false, 'error' => 'XML parse failed'];

    $localTime = trim((string)$xml->localTime);
    if (!$localTime) return ['ok' => false, 'error' => 'No time in response'];

    try {
        $deviceDt  = new DateTime($localTime);
        $offsetSec = $serverTs - $deviceDt->getTimestamp(); // positive = device behind server
        return [
            'ok'         => true,
            'time'       => $deviceDt->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d H:i:s'),
            'mode'       => trim((string)$xml->timeMode) ?: null,
            'offset_sec' => $offsetSec,
        ];
    } catch (Exception $e) {
        return ['ok' => false, 'error' => 'Parse error'];
    }
}
