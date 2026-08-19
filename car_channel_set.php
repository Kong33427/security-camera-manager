<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('car_cam');
require_once __DIR__ . '/includes/car_devices.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

$plate = trim($_POST['plate'] ?? '');
if (!$plate || !isset(CAR_DEVICES[$plate])) {
    echo json_encode(['ok' => false, 'error' => 'Unknown vehicle']);
    exit;
}

$countRaw = trim($_POST['count'] ?? '');
$count    = ($countRaw === '' || (int)$countRaw <= 0) ? null : (int)$countRaw;

carSaveChannelOverride($plate, $count);

$resolved = carResolveChannelCount($plate, null);
echo json_encode(['ok' => true, 'count' => $resolved['count'], 'source' => $resolved['source']]);
