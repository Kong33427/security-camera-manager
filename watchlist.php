<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('security_cam');
session_write_close();
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store');

define('WATCHLIST_FILE', CONFIG_DIR . 'watchlist.json');

function loadWatchlist(): array {
    if (!file_exists(WATCHLIST_FILE)) return ['cameras' => [], 'interval' => 15, 'threshold' => 5];
    $d = json_decode(file_get_contents(WATCHLIST_FILE), true);
    return is_array($d) ? $d : ['cameras' => [], 'interval' => 15, 'threshold' => 5];
}

function saveWatchlist(array $data): void {
    file_put_contents(WATCHLIST_FILE, json_encode($data, JSON_PRETTY_PRINT), LOCK_EX);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    echo json_encode(['ok' => true, 'watchlist' => loadWatchlist()]);
    exit;
}

if ($method === 'POST') {
    $input  = json_decode(file_get_contents('php://input'), true) ?: [];
    $action = $input['action'] ?? '';
    $wl     = loadWatchlist();

    if ($action === 'add') {
        $id = trim($input['camera_id'] ?? '');
        if ($id && !in_array($id, $wl['cameras'], true)) {
            $wl['cameras'][] = $id;
            saveWatchlist($wl);
        }
        echo json_encode(['ok' => true, 'cameras' => $wl['cameras']]);
    } elseif ($action === 'remove') {
        $id = trim($input['camera_id'] ?? '');
        $wl['cameras'] = array_values(array_filter($wl['cameras'], function($c) use ($id) { return $c !== $id; }));
        saveWatchlist($wl);
        echo json_encode(['ok' => true, 'cameras' => $wl['cameras']]);
    } elseif ($action === 'add_all') {
        $ids = array_values(array_filter(array_map('trim', (array)($input['camera_ids'] ?? [])), function($id) { return $id !== ''; }));
        foreach ($ids as $id) {
            if (!in_array($id, $wl['cameras'], true)) $wl['cameras'][] = $id;
        }
        saveWatchlist($wl);
        echo json_encode(['ok' => true, 'cameras' => $wl['cameras']]);
    } elseif ($action === 'remove_all') {
        $wl['cameras'] = [];
        saveWatchlist($wl);
        echo json_encode(['ok' => true, 'cameras' => $wl['cameras']]);
    } elseif ($action === 'settings') {
        $wl['interval']  = max(10, min(3600, (int)($input['interval']  ?? 15)));
        $wl['threshold'] = max(1,  min(50,   (int)($input['threshold'] ?? 5)));
        saveWatchlist($wl);
        echo json_encode(['ok' => true]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unknown action']);
    }
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
