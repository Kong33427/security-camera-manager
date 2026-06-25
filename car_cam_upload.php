<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

$plate   = $_POST['plate'] ?? '';
$ch      = intval($_POST['ch'] ?? 0);
$dataUrl = $_POST['data']  ?? '';

if (!$plate || !$ch || !$dataUrl) {
    echo json_encode(['ok' => false, 'error' => 'missing params']);
    exit;
}

if (strpos($dataUrl, 'data:image/jpeg;base64,') !== 0) {
    echo json_encode(['ok' => false, 'error' => 'invalid data URL']);
    exit;
}

$b64  = substr($dataUrl, strlen('data:image/jpeg;base64,'));
$data = base64_decode($b64, true);
if ($data === false || strlen($data) < 100) {
    echo json_encode(['ok' => false, 'error' => 'decode failed']);
    exit;
}

// Check JPEG magic bytes
if (ord($data[0]) !== 0xFF || ord($data[1]) !== 0xD8) {
    echo json_encode(['ok' => false, 'error' => 'not a JPEG']);
    exit;
}

$safe    = preg_replace('/[^a-zA-Z0-9\-]/', '-', $plate);
$date    = date('Y-m-d');
$snapDir = __DIR__ . '/snapshots/' . $date;
if (!is_dir($snapDir)) mkdir($snapDir, 0755, true);

$filename = 'car-' . $safe . '-ch' . $ch . '.jpg';
$path     = $snapDir . '/' . $filename;
$rel      = 'snapshots/' . $date . '/' . $filename;

if (file_put_contents($path, $data) === false) {
    echo json_encode(['ok' => false, 'error' => 'write failed']);
    exit;
}

echo json_encode(['ok' => true, 'file' => $rel, 'size' => strlen($data)]);
