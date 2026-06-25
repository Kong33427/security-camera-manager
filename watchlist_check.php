<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store');

define('WATCHLIST_FILE', CONFIG_DIR . 'watchlist.json');
define('WATCHLIST_LOG',  CONFIG_DIR . 'watchlist_log.json');
define('WATCHLIST_REF',  __DIR__ . '/snapshots/watchlist_ref');
define('WATCHLIST_EVTS', __DIR__ . '/snapshots/watchlist_events');
define('MAX_WLOG', 500);

function loadWatchlist(): array {
    if (!file_exists(WATCHLIST_FILE)) return ['cameras' => [], 'interval' => 15, 'threshold' => 5];
    $d = json_decode(file_get_contents(WATCHLIST_FILE), true);
    return is_array($d) ? $d : ['cameras' => [], 'interval' => 60, 'threshold' => 5];
}

$wl        = loadWatchlist();
$watchIds  = $wl['cameras'] ?? [];
$threshold = max(1, (int)($wl['threshold'] ?? 5));

if (empty($watchIds)) {
    echo json_encode(['ok' => true, 'results' => []]);
    exit;
}

// Build camera map from config
$config = loadCameras();
$camMap = [];
foreach ($config['recorders'] as $rec) {
    foreach ($rec['cameras'] ?? [] as $cam) {
        if (!empty($cam['enabled'])) {
            $camMap[$cam['id']] = [
                'camera'   => $cam,
                'recorder' => $rec,
                'auth'     => $rec['username'] . ':' . $rec['password'],
                'snapUrl'  => rtrim($rec['url'], '/') . '/ISAPI/Streaming/channels/' . $cam['channel'] . '/picture',
            ];
        }
    }
}

$targets = array_intersect_key($camMap, array_flip($watchIds));
if (empty($targets)) {
    echo json_encode(['ok' => true, 'results' => []]);
    exit;
}

// Fetch all snapshots in parallel
$mh      = curl_multi_init();
$handles = [];
foreach ($targets as $id => $info) {
    $ch = curl_init($info['snapUrl']);
    curl_setopt_array($ch, hikCurlOpts($info['auth'], 15, 10));
    curl_multi_add_handle($mh, $ch);
    $handles[$id] = $ch;
}
do {
    $mrc = curl_multi_exec($mh, $active);
    if ($active) curl_multi_select($mh, 0.5);
} while ($active > 0 && $mrc === CURLM_OK);

foreach ([WATCHLIST_REF, WATCHLIST_EVTS] as $dir) {
    if (!is_dir($dir)) mkdir($dir, 0755, true);
}

$results = [];
$newLogs = [];
$now     = date('Y-m-d H:i:s');

foreach ($handles as $id => $ch) {
    $body = curl_multi_getcontent($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_multi_remove_handle($mh, $ch);
    curl_close($ch);

    $info    = $targets[$id];
    $camName = $info['camera']['name'];
    $recName = $info['recorder']['name'];

    if ($code !== 200 || !$body || strlen($body) < 500) {
        $results[$id] = ['ok' => false, 'error' => 'fetch_failed'];
        continue;
    }

    $img = @imagecreatefromstring($body);
    if (!$img) {
        $results[$id] = ['ok' => false, 'error' => 'bad_image'];
        continue;
    }

    $refFile   = WATCHLIST_REF . '/' . $id . '.jpg';
    $changePct = 0.0;
    $isChange  = false;

    if (file_exists($refFile)) {
        $ref = @imagecreatefromjpeg($refFile);
        if ($ref) {
            $changePct = compareImages($ref, $img);
            $isChange  = $changePct >= $threshold;
            imagedestroy($ref);
        }
    }

    // Always update reference so we track incremental drift, not just the baseline.
    // Only replace if write succeeds — a failed write would corrupt the reference.
    $tmpRef = $refFile . '.tmp';
    if (imagejpeg($img, $tmpRef, 85)) {
        rename($tmpRef, $refFile);
    } elseif (file_exists($tmpRef)) {
        unlink($tmpRef);
    }

    if ($isChange) {
        $dateDir = WATCHLIST_EVTS . '/' . date('Y-m-d');
        if (!is_dir($dateDir)) mkdir($dateDir, 0755, true);
        $safeId   = preg_replace('/[^a-zA-Z0-9_-]/', '_', $id);
        $snapFile = $dateDir . '/' . $safeId . '_' . date('H-i-s') . '.jpg';
        imagejpeg($img, $snapFile, 88);
        $snapRel  = 'snapshots/watchlist_events/' . date('Y-m-d') . '/' . basename($snapFile);

        $newLogs[] = [
            'time'        => $now,
            'camera_id'   => $id,
            'camera_name' => $camName,
            'recorder'    => $recName,
            'change_pct'  => round($changePct, 1),
            'snapshot'    => $snapRel,
        ];
    }

    imagedestroy($img);

    $results[$id] = [
        'ok'         => true,
        'change_pct' => round($changePct, 1),
        'is_change'  => $isChange,
    ];
}
curl_multi_close($mh);

if ($newLogs) {
    $log = file_exists(WATCHLIST_LOG)
        ? (json_decode(file_get_contents(WATCHLIST_LOG), true) ?: [])
        : [];
    foreach ($newLogs as $entry) $log[] = $entry;
    if (count($log) > MAX_WLOG) $log = array_slice($log, -MAX_WLOG);
    file_put_contents(WATCHLIST_LOG, json_encode($log), LOCK_EX);
}

echo json_encode(['ok' => true, 'results' => $results, 'threshold' => $threshold]);

// ── Pixel-difference comparison ──────────────────────────────────────────────
// Samples a 50×50 grid; counts samples where combined RGB diff > 90 (≈30/channel).
// Returns the percentage of "changed" samples.
function compareImages(GdImage $ref, GdImage $cur): float {
    $w = min(imagesx($ref), imagesx($cur));
    $h = min(imagesy($ref), imagesy($cur));
    if ($w < 2 || $h < 2) return 0.0;

    $nx    = 50;
    $ny    = 50;
    $stepX = max(1, (int)($w / $nx));
    $stepY = max(1, (int)($h / $ny));

    $total   = 0;
    $changed = 0;

    for ($py = 0; $py < $h; $py += $stepY) {
        for ($px = 0; $px < $w; $px += $stepX) {
            $total++;
            $c1   = imagecolorat($ref, $px, $py);
            $c2   = imagecolorat($cur, $px, $py);
            $diff = abs(($c1 >> 16 & 0xFF) - ($c2 >> 16 & 0xFF))
                  + abs(($c1 >>  8 & 0xFF) - ($c2 >>  8 & 0xFF))
                  + abs(($c1       & 0xFF) - ($c2       & 0xFF));
            if ($diff > 90) $changed++;
        }
    }

    return $total > 0 ? ($changed / $total) * 100.0 : 0.0;
}
