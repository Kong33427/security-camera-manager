<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
header('Content-Type: application/json');

$recId  = $_GET['rec_id'] ?? '';
$config = loadCameras();
$rec    = null;
foreach ($config['recorders'] as $r) {
    if ($r['id'] === $recId) { $rec = $r; break; }
}
if (!$rec) {
    echo json_encode(['ok' => false, 'message' => 'Recorder not found.']); exit;
}

$auth = $rec['username'] . ':' . $rec['password'];
$r    = hikGet(rtrim($rec['url'], '/') . '/ISAPI/System/deviceInfo', $auth, 8);

if ($r['err']) {
    echo json_encode(['ok' => false, 'message' => 'cURL error: ' . $r['err']]); exit;
}

if ($r['code'] === 200) {
    $model = '';
    if (preg_match('/<deviceName>(.*?)<\/deviceName>/i', $r['body'], $m)) $model = $m[1];
    elseif (preg_match('/<model>(.*?)<\/model>/i', $r['body'], $m))       $model = $m[1];
    echo json_encode(['ok' => true, 'message' => 'HTTP 200' . ($model ? ' — Device: ' . htmlspecialchars($model) : '')]);
} elseif ($r['code'] === 401) {
    echo json_encode(['ok' => false, 'message' => 'HTTP 401 — Invalid credentials.']);
} elseif ($r['code'] === 0) {
    echo json_encode(['ok' => false, 'message' => 'Could not reach ' . htmlspecialchars($rec['url']) . '. Check URL and network.']);
} else {
    echo json_encode(['ok' => false, 'message' => 'HTTP ' . $r['code'] . ' from recorder.']);
}
