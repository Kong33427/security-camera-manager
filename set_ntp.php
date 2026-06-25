<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();
session_write_close();
header('Content-Type: application/json');

$recId     = $_GET['rec_id']   ?? '';
$ntpServer = trim($_GET['ntp_host'] ?? 'pool.ntp.org');
$ntpPort   = max(1, min(65535, (int)($_GET['ntp_port'] ?? 123)));

if (!$recId || !$ntpServer) {
    echo json_encode(['ok' => false, 'message' => 'Missing parameters.']); exit;
}

$config = loadCameras();
$rec = null;
foreach ($config['recorders'] as $r) {
    if ($r['id'] === $recId) { $rec = $r; break; }
}
if (!$rec) { echo json_encode(['ok' => false, 'message' => 'Recorder not found.']); exit; }

$base = rtrim($rec['url'], '/');
$auth = $rec['username'] . ':' . $rec['password'];

// Step 1: GET current time config to preserve the device timezone
$r = hikGet($base . '/ISAPI/System/time', $auth);
if ($r['code'] !== 200 || !$r['body']) {
    echo json_encode(['ok' => false, 'message' => 'Could not read current time config (HTTP ' . $r['code'] . ').']); exit;
}
$xml      = hikParseXml($r['body']);
$timeZone = ($xml && trim((string)$xml->timeZone)) ? trim((string)$xml->timeZone) : 'CST-7:00:00';

// Step 2: PUT timeMode = NTP (preserve existing timezone)
$putTime = '<?xml version="1.0" encoding="UTF-8"?>'
    . '<Time><timeMode>NTP</timeMode><timeZone>' . htmlspecialchars($timeZone, ENT_XML1) . '</timeZone></Time>';

$ch = curl_init($base . '/ISAPI/System/time');
curl_setopt_array($ch, hikCurlOpts($auth) + [
    CURLOPT_CUSTOMREQUEST => 'PUT',
    CURLOPT_POSTFIELDS    => $putTime,
    CURLOPT_HTTPHEADER    => ['Content-Type: application/xml; charset=UTF-8'],
]);
curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($code !== 200) {
    echo json_encode(['ok' => false, 'message' => 'Failed to set NTP mode (HTTP ' . $code . '). Check credentials or firmware version.']); exit;
}

// Step 3: PUT NTP server config (try two common Hikvision endpoint paths)
$putNtp = '<?xml version="1.0" encoding="UTF-8"?>'
    . '<NTPServer>'
    . '<id>1</id>'
    . '<addressingFormatType>hostname</addressingFormatType>'
    . '<hostName>' . htmlspecialchars($ntpServer, ENT_XML1) . '</hostName>'
    . '<portNo>' . $ntpPort . '</portNo>'
    . '<synchronizeInterval>60</synchronizeInterval>'
    . '</NTPServer>';

$ntpOk    = false;
$lastCode = 0;
foreach ([$base . '/ISAPI/System/time/ntpServers/1', $base . '/ISAPI/System/NTP'] as $url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, hikCurlOpts($auth) + [
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_POSTFIELDS    => $putNtp,
        CURLOPT_HTTPHEADER    => ['Content-Type: application/xml; charset=UTF-8'],
    ]);
    curl_exec($ch);
    $lastCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($lastCode === 200) { $ntpOk = true; break; }
}

if (!$ntpOk) {
    echo json_encode([
        'ok'      => true,
        'partial' => true,
        'message' => 'NTP mode enabled (timezone: ' . $timeZone . '). '
            . 'NTP server config returned HTTP ' . $lastCode . ' — verify server address on the device.',
    ]);
} else {
    echo json_encode([
        'ok'      => true,
        'partial' => false,
        'message' => 'NTP enabled. Server: ' . $ntpServer . ':' . $ntpPort . '. Timezone: ' . $timeZone . '.',
    ]);
}
