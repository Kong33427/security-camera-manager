<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'POST required']);
    exit;
}

$config     = loadCameras();
$recorders  = $config['recorders'];
$recorderId = trim($_POST['recorder_id'] ?? '');

if ($recorderId === 'all') {
    $targets = array_values(array_filter($recorders, function ($r) {
        return (bool) array_filter($r['cameras'] ?? [], function($c) { return !empty($c['enabled']); });
    }));
} else {
    $targets = array_values(array_filter($recorders, function($r) use ($recorderId) { return $r['id'] === $recorderId; }));
}

if (empty($targets)) {
    echo json_encode(['ok' => false, 'error' => 'Recorder not found']);
    exit;
}

$results = [];
foreach ($targets as $rec) {
    $results[] = captureRecorder($rec);
}

echo json_encode(['ok' => true, 'results' => $results]);
exit;

// ── Core capture function ────────────────────────────────────────────────────

function captureRecorder(array $rec): array
{
    $cameras = array_values(array_filter($rec['cameras'] ?? [], function($c) { return !empty($c['enabled']); }));

    if (empty($cameras)) {
        return ['recorder' => $rec['name'], 'ok' => false, 'error' => 'No enabled cameras'];
    }

    // Fetch all snapshots in parallel via curl_multi
    $mh      = curl_multi_init();
    $handles = [];
    $auth    = $rec['username'] . ':' . $rec['password'];

    foreach ($cameras as $i => $cam) {
        $url = rtrim($rec['url'], '/') . '/ISAPI/Streaming/channels/' . $cam['channel'] . '/picture';
        $ch  = curl_init($url);
        curl_setopt_array($ch, hikCurlOpts($auth, 15, 10));
        curl_multi_add_handle($mh, $ch);
        $handles[$i] = ['ch' => $ch, 'cam' => $cam];
    }

    do {
        $mrc = curl_multi_exec($mh, $active);
        if ($active) curl_multi_select($mh, 0.5);
    } while ($active > 0 && $mrc === CURLM_OK);

    $tiles         = [];
    $captured      = 0;
    $failed        = 0;
    $failedCameras = [];

    foreach ($handles as $i => $item) {
        $body = curl_multi_getcontent($item['ch']);
        $code = curl_getinfo($item['ch'], CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $item['ch']);
        curl_close($item['ch']);

        $img = ($code === 200 && $body && strlen($body) > 500) ? @imagecreatefromstring($body) : false;
        if ($img) {
            $captured++;
        } else {
            $failed++;
            $failedCameras[] = $item['cam']['name'];
        }
        $tiles[$i] = ['cam' => $item['cam'], 'img' => $img];
    }
    curl_multi_close($mh);

    // Build composite grid image
    $count   = count($cameras);
    $cols    = $count <= 1 ? 1 : ($count <= 4 ? 2 : ($count <= 9 ? 3 : 4));
    $rows    = (int) ceil($count / $cols);
    $thumbW  = 320;
    $thumbH  = 240;
    $gap     = 3;
    $labelH  = 22;
    $headerH = 50;

    $totalW  = $gap + $cols * ($thumbW + $gap);
    $totalH  = $headerH + $gap + $rows * ($thumbH + $labelH + $gap);

    $canvas = imagecreatetruecolor($totalW, $totalH);

    $cBg      = imagecolorallocate($canvas, 15, 15, 25);
    $cHdr     = imagecolorallocate($canvas, 0, 22, 16);
    $cLabel   = imagecolorallocate($canvas, 22, 22, 38);
    $cGreen   = imagecolorallocate($canvas, 0, 215, 115);
    $cWhite   = imagecolorallocate($canvas, 205, 205, 210);
    $cGray    = imagecolorallocate($canvas, 100, 100, 118);
    $cRed     = imagecolorallocate($canvas, 200, 55, 55);
    $cOffline = imagecolorallocate($canvas, 35, 35, 55);
    $cBorder  = imagecolorallocate($canvas, 48, 48, 68);

    imagefilledrectangle($canvas, 0, 0, $totalW - 1, $totalH - 1, $cBg);
    imagefilledrectangle($canvas, 0, 0, $totalW - 1, $headerH - 1, $cHdr);

    imagestring($canvas, 5, 12, 8,  $rec['name'], $cGreen);
    imagestring($canvas, 3, 12, 28, date('Y-m-d  H:i:s') . '  (Asia/Bangkok)', $cWhite);

    $countStr = $captured . '/' . $count . ' cameras';
    imagestring($canvas, 3, $totalW - strlen($countStr) * imagefontwidth(3) - 10, 28, $countStr, $cGray);

    foreach ($tiles as $i => $tile) {
        $col = $i % $cols;
        $row = (int) floor($i / $cols);
        $x   = $gap + $col * ($thumbW + $gap);
        $y   = $headerH + $gap + $row * ($thumbH + $labelH + $gap);

        if ($tile['img']) {
            imagecopyresampled($canvas, $tile['img'], $x, $y, 0, 0,
                $thumbW, $thumbH, imagesx($tile['img']), imagesy($tile['img']));
            imagedestroy($tile['img']);
        } else {
            imagefilledrectangle($canvas, $x, $y, $x + $thumbW - 1, $y + $thumbH - 1, $cOffline);
            $txt = 'NO SIGNAL';
            imagestring($canvas, 4,
                (int)($x + ($thumbW - strlen($txt) * imagefontwidth(4)) / 2),
                (int)($y + ($thumbH - imagefontheight(4)) / 2),
                $txt, $cRed);
        }

        imagerectangle($canvas, $x, $y, $x + $thumbW - 1, $y + $thumbH - 1, $cBorder);

        imagefilledrectangle($canvas, $x, $y + $thumbH, $x + $thumbW - 1, $y + $thumbH + $labelH - 1, $cLabel);
        imagestring($canvas, 2, $x + 4, $y + $thumbH + 5, $tile['cam']['name'], $cWhite);
    }

    // Save to disk
    $snapshotBase = __DIR__ . '/snapshots';
    $dateDir      = $snapshotBase . '/' . date('Y-m-d');

    if (!is_dir($snapshotBase)) {
        mkdir($snapshotBase, 0755, true);
        file_put_contents($snapshotBase . '/.htaccess', "Options -Indexes\n");
    }
    if (!is_dir($dateDir)) {
        mkdir($dateDir, 0755, true);
    }

    $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $rec['name']);
    $filename = $safeName . '_' . date('H-i-s') . '.jpg';
    $filepath = $dateDir . '/' . $filename;

    imagejpeg($canvas, $filepath, 88);
    imagedestroy($canvas);

    return [
        'recorder'       => $rec['name'],
        'recorder_id'    => $rec['id'],
        'ok'             => true,
        'file'           => 'snapshots/' . date('Y-m-d') . '/' . $filename,
        'captured'       => $captured,
        'failed'         => $failed,
        'total'          => $count,
        'failed_cameras' => $failedCameras,
    ];
}

