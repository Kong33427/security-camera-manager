<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();

header('Content-Type: application/json');
ob_start();

function respond(array $data): void {
    if (ob_get_level() > 0) ob_clean();
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    respond(['ok' => false, 'error' => 'POST required']);
}

if (!empty($_POST['files']) && !hasPermission('snapshots')) {
    respond(['ok' => false, 'error' => 'Snapshot permission required']);
}

$configType = trim($_POST['config_type'] ?? 'security');
$cfgFile = $configType === 'car'
    ? __DIR__ . '/config/car_line_settings.json'
    : __DIR__ . '/config/line_settings.json';
if (!file_exists($cfgFile)) {
    respond(['ok' => false, 'error' => 'LINE not configured']);
}
$cfg = json_decode(file_get_contents($cfgFile), true);
if (!is_array($cfg) || empty($cfg['enabled'])) {
    respond(['ok' => false, 'error' => 'LINE is disabled']);
}

$token        = trim($cfg['channel_access_token'] ?? '');
$useTestGroup = !empty($cfg['use_test_group']);
$groupIds     = $useTestGroup ? ($cfg['test_group_ids'] ?? []) : ($cfg['group_ids'] ?? []);
$supabaseUrl    = rtrim(trim($cfg['supabase_url']    ?? ''), '/');
$supabaseKey    = trim($cfg['supabase_key']           ?? '');
$supabaseBucket = trim($cfg['supabase_bucket']        ?? 'snapshots');
$retentionDays  = max(0, (int)($cfg['supabase_retention_days'] ?? 0));
if (!$token || empty($groupIds)) {
    respond(['ok' => false, 'error' => 'Missing token or group IDs']);
}

$summary = trim($_POST['summary'] ?? '');
$files   = isset($_POST['files']) && is_array($_POST['files']) ? $_POST['files'] : [];

if (!$summary) {
    respond(['ok' => false, 'error' => 'No message text']);
}

// Upload snapshots to Supabase: car files → one composite per plate; others → individual
$imageUrls    = [];
$imageWarnings = [];

if ($supabaseUrl && $supabaseKey) {
    $expiresIn = 49 * 24 * 3600;   // 7 weeks in seconds

    // Separate car files (group by plate) from security-cam files
    $carGroups  = [];   // plateSafe => ['date' => '...', 'paths' => [ch => abs_path]]
    $otherFiles = [];
    foreach ($files as $file) {
        $file = trim($file);
        if (preg_match('#^snapshots/(\d{4}-\d{2}-\d{2})/(car-(.+)-ch(\d+)\.jpg)$#', $file, $m)) {
            $abs = __DIR__ . '/' . $file;
            if (!file_exists($abs)) { $imageWarnings[] = 'File not found: ' . $file; continue; }
            $plateSafe = $m[3];
            if (!isset($carGroups[$plateSafe])) $carGroups[$plateSafe] = ['date' => $m[1], 'paths' => []];
            $carGroups[$plateSafe]['paths'][(int)$m[4]] = $abs;
        } else {
            $otherFiles[] = $file;
        }
    }

    if (!function_exists('imagecreatefromjpeg')) {
        $imageWarnings[] = 'GD extension not available — cannot create composite images';
    }

    // One composite image per car (all channels tiled into a 2-column grid)
    foreach ($carGroups as $plateSafe => $g) {
        ksort($g['paths']);
        $tmp = compositeCarImages(array_values($g['paths']));
        if (!$tmp) { $imageWarnings[] = 'Composite failed for ' . $plateSafe; continue; }
        $storagePath = $g['date'] . '/car-' . $plateSafe . '-composite.jpg';
        $GLOBALS['_sb_last_err'] = '';
        $uploadCode  = supabaseUploadWithCode($tmp, $supabaseUrl, $supabaseKey, $supabaseBucket, $storagePath);
        if ($uploadCode === 200) {
            $url = supabaseSignedUrl($supabaseUrl, $supabaseKey, $supabaseBucket, $storagePath, $expiresIn);
            if ($url) $imageUrls[] = $url;
            else $imageWarnings[] = 'Sign URL failed for ' . $plateSafe;
        } else {
            $detail = $GLOBALS['_sb_last_err'] ?? '';
            $imageWarnings[] = 'Upload HTTP ' . $uploadCode . ($detail ? ' (' . $detail . ')' : '') . ' for ' . $plateSafe;
        }
        @unlink($tmp);
    }

    // Security-cam files uploaded individually (unchanged)
    foreach ($otherFiles as $file) {
        if (!preg_match('#^snapshots/(\d{4}-\d{2}-\d{2})/([^/]+\.jpg)$#', $file, $m)) continue;
        $abs = __DIR__ . '/' . $file;
        if (!file_exists($abs)) { $imageWarnings[] = 'File not found: ' . $file; continue; }
        $storagePath = $m[1] . '/' . $m[2];
        $GLOBALS['_sb_last_err'] = '';
        $uploadCode  = supabaseUploadWithCode($abs, $supabaseUrl, $supabaseKey, $supabaseBucket, $storagePath);
        if ($uploadCode !== 200) {
            $detail = $GLOBALS['_sb_last_err'] ?? '';
            $imageWarnings[] = 'Upload HTTP ' . $uploadCode . ($detail ? ' (' . $detail . ')' : '') . ' for ' . $m[2];
            continue;
        }
        $url = supabaseSignedUrl($supabaseUrl, $supabaseKey, $supabaseBucket, $storagePath, $expiresIn);
        if ($url) $imageUrls[] = $url;
        else $imageWarnings[] = 'Sign URL failed for ' . $m[2];
    }
} elseif ($files) {
    $imageWarnings[] = 'Supabase not configured — images skipped';
}

// Build LINE messages: text summary + one flex grid with all images (3 columns)
$messages = [['type' => 'text', 'text' => $summary]];

if ($imageUrls) {
    $cols   = min(3, count($imageUrls));
    $chunks = array_chunk($imageUrls, $cols);
    $rows   = [];

    foreach ($chunks as $chunk) {
        $cells = [];
        foreach ($chunk as $url) {
            $cells[] = [
                'type'        => 'image',
                'url'         => $url,
                'flex'        => 1,
                'aspectRatio' => '4:3',
                'aspectMode'  => 'cover',
                'action'      => ['type' => 'uri', 'label' => 'View', 'uri' => $url],
            ];
        }
        while (count($cells) < $cols) {
            $cells[] = ['type' => 'box', 'layout' => 'vertical', 'contents' => [], 'flex' => 1];
        }
        $rows[] = ['type' => 'box', 'layout' => 'horizontal', 'spacing' => 'none', 'contents' => $cells];
    }

    $messages[] = [
        'type'     => 'flex',
        'altText'  => count($imageUrls) . ' camera snapshots',
        'contents' => [
            'type' => 'bubble',
            'size' => 'mega',
            'body' => [
                'type'       => 'box',
                'layout'     => 'vertical',
                'paddingAll' => 'none',
                'spacing'    => 'none',
                'contents'   => $rows,
            ],
        ],
    ];
}

// Push to each group
$sent   = 0;
$errors = [];

foreach ($groupIds as $groupId) {
    $groupId = trim($groupId);
    if (!$groupId) continue;
    $payload = json_encode(['to' => $groupId, 'messages' => $messages]);
    $ch = curl_init('https://api.line.me/v2/bot/message/push');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200) {
        $sent++;
    } else {
        $resp     = json_decode($body, true);
        $errors[] = 'HTTP ' . $code . ': ' . ($resp['message'] ?? substr($body, 0, 80));
    }
}

cleanupSnapshots();
if ($supabaseUrl && $supabaseKey && $retentionDays > 0) {
    cleanupSupabaseOldFiles($supabaseUrl, $supabaseKey, $supabaseBucket, $retentionDays);
}

$imgCount = count($imageUrls);
$imgNote  = ($supabaseUrl && $supabaseKey)
    ? ' with ' . $imgCount . ' image' . ($imgCount !== 1 ? 's' : '')
    : ' (text only — configure Supabase in LINE settings for images)';

$warnNote = $imageWarnings ? ' [' . implode('; ', $imageWarnings) . ']' : '';

if ($sent > 0 && empty($errors)) {
    respond(['ok' => true,  'message' => 'Sent to ' . count($groupIds) . ' group(s)' . $imgNote . $warnNote]);
} elseif ($sent > 0) {
    respond(['ok' => true,  'message' => 'Partial: ' . implode('; ', $errors) . $warnNote]);
} else {
    respond(['ok' => false, 'error'   => (implode('; ', $errors) ?: 'No groups sent') . $warnNote]);
}

function cleanupSupabaseOldFiles(string $projectUrl, string $serviceKey, string $bucket, int $days): void
{
    $cutoff = date('Y-m-d', strtotime('-' . $days . ' days'));

    // List root to find date folders
    $ch = curl_init($projectUrl . '/storage/v1/object/list/' . $bucket);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['prefix' => '', 'limit' => 1000, 'offset' => 0]),
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $serviceKey, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $body = curl_exec($ch);
    curl_close($ch);

    $root = ($body !== false) ? (json_decode($body, true) ?: []) : [];
    if (!is_array($root) || array_keys($root) !== range(0, count($root) - 1)) $root = [];
    $oldFolders = array_filter($root, function($obj) use ($cutoff) {
        return is_array($obj)
            && ($obj['id'] ?? '') === null
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $obj['name'] ?? '')
            && $obj['name'] < $cutoff;
    });

    foreach ($oldFolders as $folder) {
        $prefix = $folder['name'] . '/';

        // List files in this folder
        $ch = curl_init($projectUrl . '/storage/v1/object/list/' . $bucket);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['prefix' => $prefix, 'limit' => 1000, 'offset' => 0]),
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $serviceKey, 'Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);

        $files = ($body !== false) ? (json_decode($body, true) ?: []) : [];
        $prefixes = [];
        foreach ($files as $f) {
            if (is_array($f) && !empty($f['id'])) $prefixes[] = $folder['name'] . '/' . $f['name'];
        }
        if (!$prefixes) continue;

        // Bulk delete
        $ch = curl_init($projectUrl . '/storage/v1/object/' . $bucket);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'DELETE',
            CURLOPT_POSTFIELDS     => json_encode(['prefixes' => $prefixes]),
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $serviceKey, 'Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        curl_exec($ch);
        curl_close($ch);
    }
}

function cleanupSnapshots(): void
{
    $base = __DIR__ . '/snapshots';
    if (!is_dir($base)) return;

    foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $name = basename($dir);
        if ($name === '.tmp') {
            foreach (glob($dir . '/*') ?: [] as $f) @unlink($f);
            continue;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $name)) continue;
        foreach (glob($dir . '/*.jpg') ?: [] as $f) @unlink($f);
        @rmdir($dir);
    }
}

function compositeCarImages(array $filePaths): ?string
{
    if (!function_exists('imagecreatefromjpeg')) return null;

    $images = [];
    foreach ($filePaths as $path) {
        $img = @imagecreatefromjpeg($path);
        if ($img !== false) $images[] = $img;
    }
    if (!$images) return null;

    $n      = count($images);
    $cols   = $n === 1 ? 1 : 2;
    $rows   = (int) ceil($n / $cols);
    $cellW  = 640;
    $cellH  = 480;

    $canvas = imagecreatetruecolor($cellW * $cols, $cellH * $rows);
    imagefill($canvas, 0, 0, imagecolorallocate($canvas, 0, 0, 0));

    foreach ($images as $i => $img) {
        $col = $i % $cols;
        $row = (int) floor($i / $cols);
        imagecopyresampled($canvas, $img,
            $col * $cellW, $row * $cellH, 0, 0,
            $cellW, $cellH, imagesx($img), imagesy($img));
        imagedestroy($img);
    }

    $tmpDir = __DIR__ . '/snapshots/.tmp';
    if (!is_dir($tmpDir)) mkdir($tmpDir, 0755, true);
    $tmp = $tmpDir . '/car-composite-' . uniqid() . '.jpg';
    $ok  = imagejpeg($canvas, $tmp, 85);
    imagedestroy($canvas);
    return ($ok && file_exists($tmp)) ? $tmp : null;
}

function supabaseUploadWithCode(string $filePath, string $projectUrl, string $serviceKey, string $bucket, string $storagePath): int
{
    $data = file_get_contents($filePath);
    if ($data === false || $data === '') {
        $GLOBALS['_sb_last_err'] = 'cannot read file: ' . basename($filePath);
        return 0;
    }

    $ch = curl_init($projectUrl . '/storage/v1/object/' . $bucket . '/' . $storagePath);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => $data,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $serviceKey,
            'Content-Type: image/jpeg',
            'Content-Length: ' . strlen($data),
            'x-upsert: true',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($code !== 200) {
        $detail = $err ?: ($resp ? substr(strip_tags($resp), 0, 80) : '');
        $GLOBALS['_sb_last_err'] = $detail;
    }
    return $code;
}

function supabaseUpload(string $filePath, string $projectUrl, string $serviceKey, string $bucket, string $storagePath): bool
{
    return supabaseUploadWithCode($filePath, $projectUrl, $serviceKey, $bucket, $storagePath) === 200;
}

function supabaseSignedUrl(string $projectUrl, string $serviceKey, string $bucket, string $storagePath, int $expiresIn): ?string
{
    $ch = curl_init($projectUrl . '/storage/v1/object/sign/' . $bucket . '/' . $storagePath);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['expiresIn' => $expiresIn]),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $serviceKey,
            'Content-Type: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200) return null;
    $resp = json_decode($body, true);
    $path = $resp['signedURL'] ?? null;
    if (!$path) return null;

    if (strpos($path, 'http') === 0) return $path;
    if (strpos($path, '/object/') === 0) return $projectUrl . '/storage/v1' . $path;
    return $projectUrl . $path;
}
