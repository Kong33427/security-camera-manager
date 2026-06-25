<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Admin only']);
    exit;
}

$path = trim($_POST['path'] ?? '');

// Validate: must be inside snapshots/, must be a .jpg
if (!preg_match('#^snapshots/\d{4}-\d{2}-\d{2}/[^/]+\.jpg$#', $path)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid path']);
    exit;
}

$abs = __DIR__ . '/' . $path;
$realBase = realpath(__DIR__ . '/snapshots');

if (!$realBase || !file_exists($abs)) {
    echo json_encode(['ok' => false, 'error' => 'File not found']);
    exit;
}

// Double-check resolved path stays within snapshots dir
$real = realpath($abs);
if (!$real || strpos($real, $realBase) !== 0) {
    echo json_encode(['ok' => false, 'error' => 'Path traversal denied']);
    exit;
}

unlink($abs);
echo json_encode(['ok' => true]);
