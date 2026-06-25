<?php
// Run via Windows Task Scheduler — not accessible from browser.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit(1); }

$type = $argv[1] ?? '';
if (!in_array($type, ['security', 'car'], true)) {
    echo "Usage: php task_monitor.php security|car\n";
    exit(1);
}

require_once __DIR__ . '/includes/config.php';

if ($type === 'security') {
    runSecurityMonitor();
} else {
    runCarMonitor();
}

// ── Security camera monitor ──────────────────────────────────────────────────

function runSecurityMonitor(): void
{
    $STATUS_CACHE    = CONFIG_DIR . 'camera_status.json';
    $STATUS_LOG_FILE = CONFIG_DIR . 'status_log.json';
    $FAIL_THRESHOLD  = 3;
    $OFFLINE_CONFIRM = 60;

    $config  = loadCameras();
    $allCams = [];
    foreach ($config['recorders'] as $rec) {
        $baseUrl = rtrim($rec['url'], '/');
        foreach ($rec['cameras'] ?? [] as $cam) {
            if (!empty($cam['enabled'])) {
                $inputId  = (int)($cam['channel'] / 100);
                $allCams[] = [
                    'id'       => $cam['id'],
                    'name'     => $cam['name'],
                    'recorder' => $rec['name'],
                    'url'      => $baseUrl . '/ISAPI/ContentMgmt/InputProxy/channels/' . $inputId . '/status',
                    'auth'     => $rec['username'] . ':' . $rec['password'],
                ];
            }
        }
    }

    if (!$allCams) { echo "No cameras configured.\n"; return; }

    $cache = file_exists($STATUS_CACHE) ? (json_decode(file_get_contents($STATUS_CACHE), true) ?: []) : [];

    $mh      = curl_multi_init();
    $handles = [];
    foreach ($allCams as $cam) {
        $ch = curl_init($cam['url']);
        curl_setopt_array($ch, hikCurlOpts($cam['auth'], 10, 8));
        curl_multi_add_handle($mh, $ch);
        $handles[$cam['id']] = ['ch' => $ch, 'cam' => $cam];
    }
    do {
        $mrc = curl_multi_exec($mh, $active);
        if ($active) curl_multi_select($mh);
    } while ($active > 0 && $mrc === CURLM_OK);

    $now        = date('Y-m-d H:i:s');
    $newCache   = [];
    $newOffline = [];
    $patchIds   = [];

    foreach ($handles as $id => $item) {
        $ch   = $item['ch'];
        $cam  = $item['cam'];
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $body = curl_multi_getcontent($ch);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);

        if ($code === 200 && $body) {
            $xml       = hikParseXml($body);
            $reachable = $xml && strtolower(trim((string)$xml->online)) === 'true';
        } elseif ($code === 404 || $code === 0) {
            $prev      = $cache[$id] ?? null;
            $reachable = $prev ? (bool)$prev['online'] : true;
        } else {
            $reachable = false;
        }

        $prev      = $cache[$id] ?? null;
        $failCount = $prev['fail_count'] ?? 0;
        $wasOnline = $prev ? $prev['online'] : null;

        if ($reachable) {
            $newCache[$id] = ['online' => true, 'checked' => $now, 'fail_count' => 0, 'first_fail_time' => null];
            if (($prev['online'] ?? null) === false && isset($prev['offline_since'])) {
                $patchIds[$id] = max(0, time() - strtotime($prev['offline_since']));
            }
        } else {
            $failCount++;
            $firstFail        = $prev['first_fail_time'] ?? $now;
            $failingFor       = time() - strtotime($firstFail);
            $confirmedOffline = ($failCount >= $FAIL_THRESHOLD) && ($failingFor >= $OFFLINE_CONFIRM);
            $since            = $prev['offline_since'] ?? $firstFail;
            $newCache[$id]    = [
                'online'          => $confirmedOffline ? false : ($wasOnline ?? true),
                'checked'         => $now,
                'fail_count'      => $failCount,
                'first_fail_time' => $firstFail,
                'offline_since'   => $confirmedOffline ? $since : ($prev['offline_since'] ?? null),
            ];
            if ($confirmedOffline && (!$prev || $prev['online'] !== false)) {
                $newOffline[] = ['time' => $since, 'camera_id' => $id, 'camera_name' => $cam['name'],
                                 'recorder' => $cam['recorder'], 'event' => 'offline', 'duration' => null];
                echo "[$now] OFFLINE: {$cam['name']} ({$cam['recorder']})\n";
            }
        }
    }
    curl_multi_close($mh);

    file_put_contents($STATUS_CACHE, json_encode($newCache), LOCK_EX);

    if ($patchIds || $newOffline) {
        $log = file_exists($STATUS_LOG_FILE) ? (json_decode(file_get_contents($STATUS_LOG_FILE), true) ?: []) : [];
        $remaining = $patchIds;
        for ($i = count($log) - 1; $i >= 0 && $remaining; $i--) {
            $cid = $log[$i]['camera_id'] ?? '';
            if (isset($remaining[$cid]) && $log[$i]['event'] === 'offline' && $log[$i]['duration'] === null) {
                $log[$i]['duration'] = $remaining[$cid];
                unset($remaining[$cid]);
            }
        }
        foreach ($newOffline as $entry) $log[] = $entry;
        if (count($log) > 1000) $log = array_slice($log, -1000);
        file_put_contents($STATUS_LOG_FILE, json_encode($log), LOCK_EX);
        foreach ($patchIds as $id => $dur) echo "[$now] RECOVERED: camera $id after {$dur}s\n";
    }

    $online = count(array_filter($newCache, fn($c) => $c['online']));
    echo "[$now] Security: $online/" . count($allCams) . " cameras online.\n";
}

// ── Car camera monitor ───────────────────────────────────────────────────────

function runCarMonitor(): void
{
    $CAR_HOST = 'http://101.109.240.50:88';
    $CAR_USER = 'admin';
    $CAR_PASS = 'Thep.625';
    $DEVICES  = [
        '1ฒท-5994' => '0130506',    '2ฒง-6109' => '617000140443',
        '2ฒน-8625' => '117000040666', '2ฒฌ-9096' => '717000090608',
        '3ฒฆ-8568' => '117000040694', '81-7892'   => '0250352',
        '81-8841'   => '117000040669', '81-9140'   => '0130552',
        '81-9298'   => '0200404',     '82-3312'   => '418000180624',
        '82-3939'   => '117000040668', '82-4625'   => '418000180623',
        '88-5987'   => '717000090609', '88-8100'   => '117000060246',
        '89-1116'   => '0130577',     'นข-1723'   => '618000150938',
        'ฒภ-1735'   => '717000090606',
    ];

    $LOG_FILE   = CONFIG_DIR . 'car_status_log.json';
    $CACHE_FILE = CONFIG_DIR . 'car_status_cache.json';

    $carGet = function(string $path) use ($CAR_HOST): ?array {
        $ch = curl_init($CAR_HOST . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
                                CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'Mozilla/5.0']);
        $body = curl_exec($ch);
        curl_close($ch);
        return ($body !== false && $body !== '') ? json_decode($body, true) : null;
    };

    $login = $carGet('/StandardApiAction_login.action?account=' . urlencode($CAR_USER) . '&password=' . urlencode($CAR_PASS));
    if (!$login || ($login['result'] ?? -1) !== 0 || empty($login['jsession'])) {
        echo "Cannot connect to car DVR at $CAR_HOST\n"; return;
    }
    $jsession = $login['jsession'];

    $allDevIds  = array_values($DEVICES);
    $statusData = $carGet('/StandardApiAction_getDeviceStatus.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode(implode(',', $allDevIds)) . '&driver=0');
    $statusMap  = [];
    foreach ($statusData['status'] ?? [] as $s) $statusMap[$s['id']] = $s;

    $infoMap   = [];
    $onlineIds = array_filter($allDevIds, fn($did) => ($statusMap[$did]['ol'] ?? 0) === 1);

    if ($onlineIds) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($onlineIds as $did) {
            $ch = curl_init($CAR_HOST . '/StandardApiAction_getLoadDeviceInfo.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode($did));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
                                    CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'Mozilla/5.0']);
            curl_multi_add_handle($mh, $ch);
            $handles[$did] = $ch;
        }
        $running = null;
        do { curl_multi_exec($mh, $running); curl_multi_select($mh, 0.5); } while ($running > 0);
        foreach ($handles as $did => $ch) {
            $body = curl_multi_getcontent($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            if (!$body) continue;
            $info = json_decode($body, true);
            if ($info && ($info['result'] ?? -1) == 0 && isset($info['devstaus'])) $infoMap[$did] = $info['devstaus'];
        }
        curl_multi_close($mh);
    }

    $cars = [];
    foreach ($DEVICES as $plate => $did) {
        $s        = $statusMap[$did] ?? null;
        $isOnline = ($s['ol'] ?? 0) === 1;
        $info     = $infoMap[$did] ?? null;
        $cc       = min(4, max(1, intval($info['ChanNum'] ?? 4)));
        $record   = intval($info['Record'] ?? 0);
        $lost     = intval($info['VideoLost'] ?? 0);
        $channels = [];
        for ($i = 1; $i <= $cc; $i++) {
            $bit = 1 << ($i - 1);
            if (!$isOnline)       $status = 'parked';
            elseif ($lost & $bit)   $status = 'lost';
            elseif ($record & $bit) $status = 'recording';
            else                    $status = 'online';
            $channels[] = ['ch' => $i, 'name' => 'CH' . $i, 'status' => $status];
        }
        $cars[] = ['plate' => $plate, 'online' => $isOnline, 'channels' => $channels];
    }

    $prevCache = file_exists($CACHE_FILE) ? (json_decode(file_get_contents($CACHE_FILE), true) ?: []) : [];
    $newCache  = [];
    $newLost   = [];
    $patchKeys = [];
    $now       = date('Y-m-d H:i:s');

    foreach ($cars as $car) {
        $plate = $car['plate'];
        foreach ($car['channels'] as $ch) {
            $key        = $plate . '|' . $ch['name'];
            $status     = $ch['status'];
            $prev       = $prevCache[$key] ?? null;
            $prevStatus = $prev['status'] ?? null;
            $newCache[$key] = ['status' => $status, 'checked' => $now];
            if ($status === 'lost') {
                $newCache[$key]['lost_since'] = ($prevStatus === 'lost' && isset($prev['lost_since'])) ? $prev['lost_since'] : $now;
                if ($prevStatus !== null && $prevStatus !== 'lost') {
                    $newLost[] = ['time' => $now, 'plate' => $plate, 'channel' => $ch['name'], 'event' => 'lost', 'duration' => null];
                    echo "[$now] LOST: $plate {$ch['name']}\n";
                }
            } elseif ($prevStatus === 'lost') {
                $lostSince       = $prev['lost_since'] ?? null;
                $patchKeys[$key] = $lostSince ? max(0, time() - strtotime($lostSince)) : null;
                echo "[$now] RECOVERED: $plate {$ch['name']}\n";
            }
        }
    }

    file_put_contents($CACHE_FILE, json_encode($newCache, JSON_UNESCAPED_UNICODE), LOCK_EX);

    if ($patchKeys || $newLost) {
        $log = file_exists($LOG_FILE) ? (json_decode(file_get_contents($LOG_FILE), true) ?: []) : [];
        $remaining = $patchKeys;
        for ($i = count($log) - 1; $i >= 0 && $remaining; $i--) {
            $k = ($log[$i]['plate'] ?? '') . '|' . ($log[$i]['channel'] ?? '');
            if (isset($remaining[$k]) && $log[$i]['event'] === 'lost' && $log[$i]['duration'] === null) {
                $log[$i]['duration'] = $remaining[$k];
                unset($remaining[$k]);
            }
        }
        foreach ($newLost as $entry) $log[] = $entry;
        if (count($log) > 1000) $log = array_slice($log, -1000);
        file_put_contents($LOG_FILE, json_encode($log, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    $online = count(array_filter($cars, fn($c) => $c['online']));
    echo "[$now] Car: $online/" . count($cars) . " vehicles online.\n";
}
