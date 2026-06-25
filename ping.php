<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');

$config = loadCameras();

// Resolve target: camera (id=) or recorder (rec_id=)
if (!empty($_GET['rec_id'])) {
    $rid = $_GET['rec_id'];
    $rec = null;
    foreach ($config['recorders'] as $r) {
        if ($r['id'] === $rid) { $rec = $r; break; }
    }
    if (!$rec) { echo json_encode(['ok' => false, 'message' => 'Recorder not found.']); exit; }

    $host = parse_url($rec['url'], PHP_URL_HOST);
    $port = (int)(parse_url($rec['url'], PHP_URL_PORT) ?: 80);

    // TCP port test — more meaningful than ICMP ping for an NVR HTTP service
    $t0   = microtime(true);
    $fp   = @fsockopen($host, $port, $errno, $errstr, 5);
    $ms   = (int)round((microtime(true) - $t0) * 1000);
    $open = $fp !== false;
    if ($fp) fclose($fp);

    echo json_encode([
        'ok'       => true,
        'ip'       => $host . ':' . $port,
        'name'     => $rec['name'],
        'type'     => 'tcp',
        'sent'     => 1,
        'recv'     => $open ? 1 : 0,
        'lost'     => $open ? 0 : 1,
        'loss'     => $open ? 0 : 100,
        'min'      => $open ? $ms : null,
        'max'      => $open ? $ms : null,
        'avg'      => $open ? $ms : null,
        'reachable'=> $open,
    ]);
    exit;
} else {
    $id     = $_GET['id'] ?? '';
    $result = getCameraById($id);
    if (!$result) { echo json_encode(['ok' => false, 'message' => 'Camera not found.']); exit; }
    $host  = trim($result['camera']['ip'] ?? '');
    $label = $result['camera']['name'];
    if (!$host || !filter_var($host, FILTER_VALIDATE_IP)) {
        echo json_encode(['ok' => false, 'message' => 'No IP address stored for this camera.']); exit;
    }
}

// Windows ping: 4 packets, 2s timeout per packet
exec('ping -n 4 -w 2000 ' . escapeshellarg($host) . ' 2>&1', $lines, $ret);
$raw = implode("\n", $lines);

$sent = $recv = $lost = $loss = null;
if (preg_match('/Sent\s*=\s*(\d+),\s*Received\s*=\s*(\d+),\s*Lost\s*=\s*(\d+)\s*\((\d+)%/i', $raw, $m)) {
    $sent = (int)$m[1]; $recv = (int)$m[2]; $lost = (int)$m[3]; $loss = (int)$m[4];
}

$min = $max = $avg = null;
if (preg_match('/Minimum\s*=\s*(\d+)ms.*?Maximum\s*=\s*(\d+)ms.*?Average\s*=\s*(\d+)ms/i', $raw, $m)) {
    $min = (int)$m[1]; $max = (int)$m[2]; $avg = (int)$m[3];
}

echo json_encode([
    'ok'       => true,
    'ip'       => $host,
    'name'     => $label,
    'sent'     => $sent, 'recv' => $recv, 'lost' => $lost, 'loss' => $loss,
    'min'      => $min,  'max'  => $max,  'avg'  => $avg,
    'reachable'=> ($recv !== null && $recv > 0),
]);
