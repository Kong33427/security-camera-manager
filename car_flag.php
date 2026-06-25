<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

$plate  = trim($_POST['plate'] ?? '');
$action = trim($_POST['action'] ?? '');

if (!$plate || !in_array($action, ['set', 'clear'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid params']);
    exit;
}

$file  = __DIR__ . '/config/car_flags.json';
$flags = [];
if (file_exists($file)) {
    $decoded = json_decode(file_get_contents($file), true);
    if (is_array($decoded)) $flags = $decoded;
}

if ($action === 'set') {
    $flags[$plate] = true;
} else {
    unset($flags[$plate]);
}

file_put_contents($file, json_encode($flags, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo json_encode(['ok' => true]);
