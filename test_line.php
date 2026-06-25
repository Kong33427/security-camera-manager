<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

$type    = trim($_POST['config_type'] ?? 'security');
$cfgFile = $type === 'car'
    ? __DIR__ . '/config/car_line_settings.json'
    : __DIR__ . '/config/line_settings.json';
$label   = $type === 'car' ? 'Car Camera Manager' : 'Security Camera Manager';

if (!file_exists($cfgFile)) {
    echo json_encode(['ok' => false, 'error' => 'LINE not configured']);
    exit;
}

$cfg = json_decode(file_get_contents($cfgFile), true);
if (!is_array($cfg)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid config']);
    exit;
}

$useTestGroup = !empty($cfg['use_test_group']);
$token        = trim($cfg['channel_access_token'] ?? '');
$groupIds     = $useTestGroup ? ($cfg['test_group_ids'] ?? []) : ($cfg['group_ids'] ?? []);

if (!$token) {
    echo json_encode(['ok' => false, 'error' => 'Channel Access Token is empty']);
    exit;
}
if (empty($groupIds)) {
    echo json_encode(['ok' => false, 'error' => 'No Group IDs configured']);
    exit;
}

$beYY    = ((int)date('Y') + 543) % 100;
$dateStr = (int)date('j') . '-' . (int)date('n') . '-' . $beYY;
$text    = "\xE2\x9C\x85 LINE Test OK\n" . $dateStr . ' ' . date('H:i:s') . "\n" . $label;

$errors  = [];
$success = 0;

foreach ($groupIds as $groupId) {
    $groupId = trim($groupId);
    if (!$groupId) continue;
    $payload = json_encode(['to' => $groupId, 'messages' => [['type' => 'text', 'text' => $text]]]);
    $ch = curl_init('https://api.line.me/v2/bot/message/push');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code === 200) {
        $success++;
    } else {
        $resp     = json_decode($body, true);
        $errors[] = $groupId . ': HTTP ' . $code . ' — ' . ($resp['message'] ?? $body);
    }
}

if ($success > 0 && empty($errors)) {
    echo json_encode(['ok' => true,  'message' => 'Sent to ' . $success . ' group(s)']);
} elseif ($success > 0) {
    echo json_encode(['ok' => true,  'message' => $success . ' sent, ' . count($errors) . ' failed: ' . implode('; ', $errors)]);
} else {
    echo json_encode(['ok' => false, 'error'   => implode('; ', $errors)]);
}
