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

$base = realpath(__DIR__ . '/snapshots');
if (!$base || !is_dir($base)) {
    echo json_encode(['ok' => true, 'deleted' => 0]);
    exit;
}

$deleted = 0;

// Delete all .jpg files
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($base, RecursiveDirectoryIterator::SKIP_DOTS)
);
foreach ($it as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'jpg') {
        unlink($file->getPathname());
        $deleted++;
    }
}

// Remove now-empty date subdirectories
foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
    if (realpath(dirname($dir)) === $base) {
        @rmdir($dir);
    }
}

echo json_encode(['ok' => true, 'deleted' => $deleted]);
