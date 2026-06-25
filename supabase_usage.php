<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();
session_write_close();

header('Content-Type: application/json');

$type    = $_GET['type'] ?? 'security';
$cfgFile = $type === 'car'
    ? __DIR__ . '/config/car_line_settings.json'
    : __DIR__ . '/config/line_settings.json';

if (!file_exists($cfgFile)) {
    echo json_encode(['ok' => false, 'error' => 'Not configured']);
    exit;
}

$cfg    = json_decode(file_get_contents($cfgFile), true) ?: [];
$url    = rtrim(trim($cfg['supabase_url']    ?? ''), '/');
$key    = trim($cfg['supabase_key']           ?? '');
$bucket = trim($cfg['supabase_bucket']        ?? 'snapshots');

if (!$url || !$key) {
    echo json_encode(['ok' => false, 'error' => 'Supabase not configured in LINE settings']);
    exit;
}

function sbList(string $url, string $key, string $bucket, string $prefix): array {
    $ch = curl_init($url . '/storage/v1/object/list/' . $bucket);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['prefix' => $prefix, 'limit' => 1000, 'offset' => 0]),
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !$body) return [];
    return json_decode($body, true) ?: [];
}

// Step 1: list root to find date folders
$root    = sbList($url, $key, $bucket, '');
$folders = [];
$files   = [];
foreach ($root as $obj) {
    if ($obj['id'] === null) {
        $folders[] = $obj['name'];
    } else {
        $files[] = $obj;
    }
}

// Step 2: list each folder's contents in parallel
$capped = false;
if ($folders) {
    $mh      = curl_multi_init();
    $handles = [];
    foreach ($folders as $folder) {
        $ch = curl_init($url . '/storage/v1/object/list/' . $bucket);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['prefix' => $folder . '/', 'limit' => 1000, 'offset' => 0]),
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$folder] = $ch;
    }
    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.5);
    } while ($running > 0);
    foreach ($handles as $folder => $ch) {
        $body = curl_multi_getcontent($ch);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
        if (!$body) continue;
        $objs = json_decode($body, true) ?: [];
        if (count($objs) >= 1000) $capped = true;
        foreach ($objs as $obj) {
            if ($obj['id'] !== null) $files[] = $obj;
        }
    }
    curl_multi_close($mh);
}

$totalFiles = 0;
$totalBytes = 0;
foreach ($files as $obj) {
    if (isset($obj['metadata']['size'])) {
        $totalFiles++;
        $totalBytes += (int) $obj['metadata']['size'];
    }
}

sort($folders);
echo json_encode([
    'ok'          => true,
    'files'       => $totalFiles,
    'bytes'       => $totalBytes,
    'folders'     => count($folders),
    'date_range'  => $folders ? $folders[0] . ' – ' . end($folders) : null,
    'capped'      => $capped,
    'bucket'      => $bucket,
]);
