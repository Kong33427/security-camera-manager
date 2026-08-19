<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
session_write_close();
header('Content-Type: application/json');

$recId  = $_GET['rec_id'] ?? '';
$config = loadCameras();
$rec    = null;
foreach ($config['recorders'] as $r) {
    if ($r['id'] === $recId) { $rec = $r; break; }
}
if (!$rec) {
    echo json_encode(['ok' => false, 'message' => 'Recorder not found.']); exit;
}

$base = rtrim($rec['url'], '/');
$auth = $rec['username'] . ':' . $rec['password'];

$channels = [];
$firstErr = ['code' => 0, 'err' => ''];

// 1) Try NVR InputProxy (IP cameras attached to NVR)
$r1 = hikGet($base . '/ISAPI/ContentMgmt/InputProxy/channels', $auth);
$firstErr = ['code' => $r1['code'], 'err' => $r1['err']];
if ($r1['code'] === 200 && $r1['body']) {
    $xml = hikParseXml($r1['body']);
    if ($xml) {
        foreach ($xml->children() as $ch) {
            $id  = (int)$ch->id;
            $ip  = trim((string)($ch->sourceInputPortDescriptor->ipAddress ?? ''));
            if ($id > 0) {
                $channels[] = [
                    'id'      => $id,
                    'name'    => trim((string)$ch->name) ?: 'Camera ' . $id,
                    'channel' => $id * 100 + 1,
                    'ip'      => $ip,
                ];
            }
        }
    }
}

// 2) Try Video Inputs (DVR analog / direct NVR channels)
if (empty($channels)) {
    $r2 = hikGet($base . '/ISAPI/System/Video/inputs/channels', $auth);
    if ($r2['code'] === 200 && $r2['body']) {
        $xml = hikParseXml($r2['body']);
        if ($xml) {
            foreach ($xml->children() as $ch) {
                $id = (int)$ch->id;
                if ($id > 0) {
                    $channels[] = [
                        'id'      => $id,
                        'name'    => trim((string)$ch->name) ?: 'Camera ' . $id,
                        'channel' => $id * 100 + 1,
                        'ip'      => '',
                    ];
                }
            }
        }
    }
}

// Guard against the recorder itself reporting the same default name (e.g.
// factory default "Camera 01") for more than one channel — that duplicate
// would otherwise get written straight into cameras.json. Fall back to a
// synthesized per-channel name for any name seen more than once.
if (!empty($channels)) {
    $nameCounts = array_count_values(array_column($channels, 'name'));
    foreach ($channels as &$ch) {
        if ($nameCounts[$ch['name']] > 1) {
            $ch['name'] = 'Camera ' . $ch['id'];
        }
    }
    unset($ch);
}

// 3) Fallback: probe channels 101–1601 with snapshot requests
if (empty($channels)) {
    for ($i = 1; $i <= 16; $i++) {
        $ch_num = $i * 100 + 1;
        $probe  = hikGet($base . '/ISAPI/Streaming/channels/' . $ch_num . '/picture', $auth);
        if ($probe['code'] === 200) {
            $channels[] = ['id' => $i, 'name' => 'Camera ' . $i, 'channel' => $ch_num, 'ip' => ''];
        }
    }
    if (empty($channels)) {
        $msg = 'No cameras found.';
        if ($firstErr['err'])             $msg .= ' Error: ' . $firstErr['err'];
        elseif ($firstErr['code'] === 401) $msg .= ' Authentication failed (HTTP 401). Check username/password.';
        elseif ($firstErr['code'] === 0)   $msg .= ' Could not reach the recorder. Check the URL and network.';
        else                               $msg .= ' HTTP ' . $firstErr['code'];
        echo json_encode(['ok' => false, 'message' => $msg]); exit;
    }
}

// Mark cameras already added to this recorder, and check which of those
// still show up in the fresh scan (so stale/removed cameras can be flagged).
$existingCams      = $rec['cameras'] ?? [];
$existingChannels  = array_column($existingCams, 'channel');
$discoveredChannels = array_column($channels, 'channel');

foreach ($channels as &$ch) {
    $ch['already_added'] = in_array($ch['channel'], $existingChannels);
}
unset($ch);

$existingOut = [];
foreach ($existingCams as $c) {
    $existingOut[] = [
        'id'      => $c['id'],
        'name'    => $c['name'],
        'channel' => (int)$c['channel'],
        'found'   => in_array((int)$c['channel'], $discoveredChannels),
    ];
}

echo json_encode(['ok' => true, 'channels' => $channels, 'existing' => $existingOut]);
