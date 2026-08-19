<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();
session_write_close();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

if (!verifyCsrf($_POST['csrf'] ?? '')) {
    echo json_encode(['ok' => false, 'error' => 'Invalid request token. Reload the page and try again.']);
    exit;
}

$recId = trim($_POST['rec_id'] ?? '');
$camId = trim($_POST['cam_id'] ?? '');

$config = loadCameras();
$rec = null;
$cam = null;
foreach ($config['recorders'] as $r) {
    if ($r['id'] !== $recId) continue;
    $rec = $r;
    foreach ($r['cameras'] ?? [] as $c) {
        if ($c['id'] === $camId) { $cam = $c; break; }
    }
    break;
}
if (!$rec || !$cam) {
    echo json_encode(['ok' => false, 'error' => 'Camera not found']);
    exit;
}

$auth = $rec['username'] . ':' . $rec['password'];
$url  = rtrim($rec['url'], '/') . '/ISAPI/Streaming/channels/' . $cam['channel'] . '/picture';
$res  = hikGet($url, $auth, 15);

if ($res['code'] !== 200 || !$res['body'] || strlen($res['body']) < 500) {
    $msg = 'Could not capture snapshot.';
    if ($res['err'])             $msg .= ' ' . $res['err'];
    elseif ($res['code'] === 401) $msg .= ' Authentication failed (HTTP 401).';
    elseif ($res['code'])         $msg .= ' HTTP ' . $res['code'];
    else                          $msg .= ' Could not reach the recorder.';
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

$dir = __DIR__ . '/snapshots/previews';
if (!is_dir($dir)) {
    mkdir($dir, 0755, true);
    file_put_contents($dir . '/.htaccess', "Options -Indexes\n");
}

file_put_contents($dir . '/' . $cam['id'] . '.jpg', $res['body']);

echo json_encode(['ok' => true, 'file' => 'snapshots/previews/' . $cam['id'] . '.jpg']);
