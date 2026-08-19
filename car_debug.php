<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('car_cam');
$mainTab = 'car'; $subTab = 'debug';

require_once __DIR__ . '/includes/car_devices.php';

$plates     = array_keys(CAR_DEVICES);
sort($plates);
$plateParam = trim($_GET['plate'] ?? 'ALL');
$viewAll    = (strtoupper($plateParam) === 'ALL') || !isset(CAR_DEVICES[$plateParam]);
$plate      = $viewAll ? null : $plateParam;
$devId      = $viewAll ? null : CAR_DEVICES[$plate];

function carGet(string $path): ?array {
    $ch = curl_init(CAR_HOST . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0',
    ]);
    $body = curl_exec($ch);
    curl_close($ch);
    return ($body !== false && $body !== '') ? json_decode($body, true) : null;
}

function fmtDur(?int $secs): string {
    if ($secs === null) return '—';
    if ($secs < 60)    return $secs . 's';
    if ($secs < 3600)  return floor($secs / 60) . 'm ' . ($secs % 60) . 's';
    return floor($secs / 3600) . 'h ' . floor(($secs % 3600) / 60) . 'm';
}

$eventMeta = [
    'offline'       => ['label' => 'Vehicle Offline', 'color' => 'var(--danger)', 'bg' => 'rgba(224,64,64,.15)'],
    'lost'          => ['label' => 'Camera Lost',     'color' => '#e8a020',        'bg' => 'rgba(232,160,32,.15)'],
    'not_recording' => ['label' => 'Not Recording',   'color' => '#f59e0b',        'bg' => 'rgba(245,158,11,.15)'],
];

$logFile = CONFIG_DIR . 'car_status_log.json';
$fullLog = [];
if (file_exists($logFile)) {
    $fullLog = json_decode(file_get_contents($logFile), true) ?: [];
}
$fullLog = array_values(array_filter($fullLog, function ($e) {
    $ch = $e['channel'] ?? '';
    if (preg_match('/^CH(\d+)$/', $ch, $m)) {
        return (int)$m[1] <= carResolveChannelCount($e['plate'] ?? '', null)['count'];
    }
    return true;
}));
$earliestLogTime = null;
foreach ($fullLog as $e) {
    if ($earliestLogTime === null || $e['time'] < $earliestLogTime) $earliestLogTime = $e['time'];
}

$cacheFile = CONFIG_DIR . 'car_status_cache.json';
$cache = [];
if (file_exists($cacheFile)) {
    $decoded = json_decode(file_get_contents($cacheFile), true);
    if (is_array($decoded)) $cache = $decoded;
}

$liveError = null;

if (!$viewAll) {
    // ── Single-vehicle view ────────────────────────────────────────────────────
    $liveStatus = null;
    $liveInfo   = null;

    $login = carGet('/StandardApiAction_login.action?account=' . urlencode(CAR_USER) . '&password=' . urlencode(CAR_PASS));
    if (!$login || ($login['result'] ?? -1) !== 0 || empty($login['jsession'])) {
        $liveError = 'Cannot connect to car DVR at ' . CAR_HOST;
    } else {
        $jsession   = $login['jsession'];
        $statusData = carGet('/StandardApiAction_getDeviceStatus.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode($devId) . '&driver=0');
        $liveStatus = $statusData['status'][0] ?? null;
        $infoData   = carGet('/StandardApiAction_getLoadDeviceInfo.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode($devId));
        if ($infoData && ($infoData['result'] ?? -1) == 0) {
            $liveInfo = $infoData['devstaus'] ?? null;
        }
    }
    $isOnlineNow = $liveStatus ? (($liveStatus['ol'] ?? 0) === 1) : null;
    $channelResolved = carResolveChannelCount($plate, isset($liveInfo['ChanNum']) ? intval($liveInfo['ChanNum']) : null);

    $cacheEntries = [];
    foreach ($cache as $key => $val) {
        if (strpos($key, $plate . '|') === 0) {
            $cacheEntries[substr($key, strlen($plate) + 1)] = $val;
        }
    }

    $history = array_values(array_filter($fullLog, function ($e) use ($plate) {
        return ($e['plate'] ?? '') === $plate;
    }));
    $history = array_reverse($history);

    $eventCounts = ['offline' => 0, 'lost' => 0, 'not_recording' => 0];
    foreach ($history as $e) {
        $ev = $e['event'] ?? '';
        if (isset($eventCounts[$ev])) $eventCounts[$ev]++;
    }
} else {
    // ── Fleet overview ─────────────────────────────────────────────────────────
    $liveOnlineMap = [];
    $login = carGet('/StandardApiAction_login.action?account=' . urlencode(CAR_USER) . '&password=' . urlencode(CAR_PASS));
    if (!$login || ($login['result'] ?? -1) !== 0 || empty($login['jsession'])) {
        $liveError = 'Cannot connect to car DVR at ' . CAR_HOST . ' — showing cached/log data only.';
    } else {
        $jsession   = $login['jsession'];
        $allDevIds  = array_values(CAR_DEVICES);
        $statusData = carGet('/StandardApiAction_getDeviceStatus.action?jsession=' . urlencode($jsession) . '&devIdno=' . urlencode(implode(',', $allDevIds)) . '&driver=0');
        foreach ($statusData['status'] ?? [] as $s) {
            $liveOnlineMap[$s['id']] = ($s['ol'] ?? 0) === 1;
        }
    }

    $flagFile    = CONFIG_DIR . 'car_flags.json';
    $repairFlags = [];
    if (file_exists($flagFile)) {
        $decoded = json_decode(file_get_contents($flagFile), true);
        if (is_array($decoded)) $repairFlags = $decoded;
    }

    $weekCutoff = date('Y-m-d H:i:s', time() - 7 * 86400);
    $fleetRows  = [];

    foreach ($plates as $pl) {
        $did      = CAR_DEVICES[$pl];
        $plateLog = array_values(array_filter($fullLog, function ($e) use ($pl) {
            return ($e['plate'] ?? '') === $pl;
        }));

        $ongoingGroups = [];
        foreach ($plateLog as $e) {
            if ($e['duration'] !== null) continue;
            $key = $e['event'] . '|' . $e['time'];
            if (!isset($ongoingGroups[$key])) {
                $ongoingGroups[$key] = ['event' => $e['event'], 'time' => $e['time'], 'channels' => []];
            }
            $ongoingGroups[$key]['channels'][] = $e['channel'];
        }

        $recentCount = count(array_filter($plateLog, function ($e) use ($weekCutoff) {
            return ($e['time'] ?? '') >= $weekCutoff;
        }));

        $lastEvent = null;
        foreach ($plateLog as $e) {
            if ($lastEvent === null || $e['time'] > $lastEvent['time']) $lastEvent = $e;
        }

        $devCache = $cache[$pl . '|DEVICE'] ?? null;
        $chResolved = carResolveChannelCount($pl, null);

        $fleetRows[] = [
            'plate'          => $pl,
            'online'         => $liveOnlineMap[$did] ?? null,
            'offline_since'  => $devCache['offline_since'] ?? null,
            'ongoing_groups' => array_values($ongoingGroups),
            'recent_count'   => $recentCount,
            'last_event'     => $lastEvent,
            'repair'         => !empty($repairFlags[$pl]),
            'channel_count'  => $chResolved['count'],
            'channel_source' => $chResolved['source'],
        ];
    }

    usort($fleetRows, function ($a, $b) {
        $priority = function ($r) {
            if (!empty($r['ongoing_groups'])) return 0;
            if ($r['online'] === false) return 1;
            if ($r['online'] === true) return 2;
            return 3;
        };
        $pa = $priority($a);
        $pb = $priority($b);
        if ($pa !== $pb) return $pa - $pb;
        return strcmp($a['plate'], $b['plate']);
    });

    $fleetOnlineCount = count(array_filter($fleetRows, function ($r) { return $r['online'] === true; }));
    $fleetIssueCount  = count(array_filter($fleetRows, function ($r) { return !empty($r['ongoing_groups']); }));
    $fleetEventsWeek  = array_sum(array_column($fleetRows, 'recent_count'));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Vehicle Debug — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
<style>
.stat-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; }
.stat-card { text-align:center; padding:18px; }
.stat-val  { font-size:24px; font-weight:700; font-family:var(--mono); line-height:1; }
.stat-lbl  { font-size:12px; color:var(--text-dim); margin-top:6px; }
.dbg-section-title { font-size:13px; font-weight:600; color:var(--text); margin:22px 0 10px; }
.dbg-kv { display:grid; grid-template-columns:repeat(auto-fill,minmax(200px,1fr)); gap:10px 20px; padding:16px 20px; }
.dbg-kv div span.k { display:block; font-size:11px; color:var(--text-muted); }
.dbg-kv div span.v { display:block; font-size:13px; font-family:var(--mono); color:var(--text); margin-top:2px; }
.dbg-raw { background:var(--bg); border:1px solid var(--border2); border-radius:var(--radius); padding:12px; font-family:var(--mono); font-size:11px; color:var(--text-dim); overflow-x:auto; white-space:pre-wrap; word-break:break-all; }
.dbg-notice { padding:12px 20px; font-size:12px; color:var(--text-dim); border-left:3px solid var(--accent); background:rgba(0,201,106,.06); }
.event-badge { display:inline-block; padding:2px 8px; border-radius:4px; font-size:11px; font-family:var(--mono); margin:1px 0; }
.fleet-plate-link { color:var(--accent,#4fa3ff); text-decoration:none; font-family:var(--mono); font-size:13px; }
.fleet-plate-link:hover { text-decoration:underline; }
</style>
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="admin-card" style="padding:14px 20px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <form method="get" style="display:flex;align-items:center;gap:10px">
            <div class="control-group">
                <label>Vehicle</label>
                <select name="plate" onchange="this.form.submit()" style="background:var(--bg);border:1px solid var(--border2);border-radius:var(--radius);color:var(--text);padding:6px 10px;font-size:13px">
                    <option value="ALL" <?= $viewAll ? 'selected' : '' ?>>★ All Vehicles</option>
                    <?php foreach ($plates as $p): ?>
                        <option value="<?= htmlspecialchars($p) ?>" <?= (!$viewAll && $plate === $p) ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
        <?php if (!$viewAll): ?>
            <span class="muted" style="font-family:var(--mono);font-size:12px">devIdno: <?= htmlspecialchars($devId) ?></span>
        <?php endif; ?>
        <a href="car_debug.php?plate=<?= urlencode($viewAll ? 'ALL' : $plate) ?>" class="btn btn-outline btn-sm" style="margin-left:auto">↺ Refresh Live Status</a>
    </div>

    <div class="dbg-notice">
        Device-level online/offline tracking (the GPS unit's connectivity itself, separate from per-camera signal loss)
        was added to the monitor on <?= date('Y-m-d') ?>. Events before that date only reflect
        per-channel <strong>Camera Lost</strong> / <strong>Not Recording</strong> checks — the log has no record of whether
        a vehicle unit itself dropped offline prior to this. Log history available from
        <strong><?= $earliestLogTime ? htmlspecialchars($earliestLogTime) : 'n/a' ?></strong> onward.
    </div>

    <?php if ($viewAll): ?>

        <div class="stat-grid" style="margin-top:16px">
            <div class="admin-card stat-card">
                <div class="stat-val" style="color:var(--accent)"><?= $fleetOnlineCount ?> / <?= count($fleetRows) ?></div>
                <div class="stat-lbl">Vehicles Online</div>
            </div>
            <div class="admin-card stat-card">
                <div class="stat-val" style="color:<?= $fleetIssueCount ? 'var(--danger)' : 'var(--text)' ?>"><?= $fleetIssueCount ?></div>
                <div class="stat-lbl">Vehicles With Active Issues</div>
            </div>
            <div class="admin-card stat-card">
                <div class="stat-val"><?= $fleetEventsWeek ?></div>
                <div class="stat-lbl">Events Logged (last 7 days)</div>
            </div>
        </div>

        <div class="dbg-section-title">Fleet Status — <?= count($fleetRows) ?> vehicles</div>
        <div class="admin-card" style="padding:0;overflow:hidden">
            <?php if ($liveError): ?>
                <div class="empty-state small"><p><?= htmlspecialchars($liveError) ?></p></div>
            <?php endif; ?>
            <table class="log-table">
                <thead>
                    <tr>
                        <th>Vehicle</th>
                        <th>Live Status</th>
                        <th>Ch</th>
                        <th>Active Issue</th>
                        <th>Events (7d)</th>
                        <th>Last Event</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($fleetRows as $row): ?>
                    <tr<?= $row['repair'] ? ' style="border-left:3px solid #f59e0b"' : '' ?>>
                        <td>
                            <a href="car_debug.php?plate=<?= urlencode($row['plate']) ?>" class="fleet-plate-link"><?= htmlspecialchars($row['plate']) ?></a>
                            <?php if ($row['repair']): ?><span style="font-size:10px;padding:2px 6px;background:rgba(245,158,11,.15);color:#f59e0b;border-radius:4px;margin-left:6px">⚙ Repair</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($row['online'] === null): ?>
                                <span class="muted">?</span>
                            <?php elseif ($row['online']): ?>
                                <span style="color:var(--accent)">● Online</span>
                            <?php else: ?>
                                <span class="muted">— Off<?= $row['offline_since'] ? ' since ' . htmlspecialchars(substr($row['offline_since'], 5)) : '' ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="log-duration">
                            <?= $row['channel_count'] ?><?php if ($row['channel_source'] === 'manual'): ?><span class="muted" title="Manual override" style="font-size:10px"> (manual)</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if (empty($row['ongoing_groups'])): ?>
                                <span class="muted">—</span>
                            <?php else: ?>
                                <?php foreach ($row['ongoing_groups'] as $g):
                                    $meta   = $eventMeta[$g['event']] ?? ['label' => $g['event'], 'color' => 'var(--text-dim)', 'bg' => 'rgba(255,255,255,.08)'];
                                    $chans  = array_unique($g['channels']);
                                    sort($chans);
                                ?>
                                    <div><span class="event-badge" style="background:<?= $meta['bg'] ?>;color:<?= $meta['color'] ?>" title="since <?= htmlspecialchars($g['time']) ?>">
                                        <?= htmlspecialchars($meta['label']) ?><?= $chans ? ' (' . htmlspecialchars(implode(',', $chans)) . ')' : '' ?>
                                    </span></div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td class="log-duration"><?= $row['recent_count'] ?></td>
                        <td class="log-time"><?= $row['last_event'] ? htmlspecialchars($row['last_event']['time']) : '—' ?></td>
                        <td><a href="car_debug.php?plate=<?= urlencode($row['plate']) ?>" class="btn btn-outline btn-sm">Debug →</a></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php else: ?>

        <div class="stat-grid" style="margin-top:16px">
            <div class="admin-card stat-card">
                <div class="stat-val" style="color:<?= $isOnlineNow === null ? 'var(--text-muted)' : ($isOnlineNow ? 'var(--accent)' : 'var(--danger)') ?>">
                    <?= $isOnlineNow === null ? '?' : ($isOnlineNow ? 'ONLINE' : 'OFFLINE') ?>
                </div>
                <div class="stat-lbl">Live Status (right now)</div>
            </div>
            <div class="admin-card stat-card">
                <div class="stat-val"><?= $eventCounts['offline'] ?></div>
                <div class="stat-lbl">Vehicle Offline Events Logged</div>
            </div>
            <div class="admin-card stat-card">
                <div class="stat-val"><?= $eventCounts['lost'] + $eventCounts['not_recording'] ?></div>
                <div class="stat-lbl">Camera Lost / Not Recording Events</div>
            </div>
        </div>

        <div class="dbg-section-title">Live API Response</div>
        <div class="admin-card" style="padding:0;overflow:hidden">
            <?php if ($liveError): ?>
                <div class="empty-state small"><p><?= htmlspecialchars($liveError) ?></p></div>
            <?php else: ?>
            <div class="dbg-kv">
                <div><span class="k">ol (online flag)</span><span class="v"><?= htmlspecialchars((string)($liveStatus['ol'] ?? 'n/a')) ?></span></div>
                <div><span class="k">gt (last GPS/status time)</span><span class="v"><?= htmlspecialchars((string)($liveStatus['gt'] ?? 'n/a')) ?></span></div>
                <div><span class="k">Record (bitmask)</span><span class="v"><?= htmlspecialchars((string)($liveInfo['Record'] ?? 'n/a')) ?></span></div>
                <div><span class="k">VideoLost (bitmask)</span><span class="v"><?= htmlspecialchars((string)($liveInfo['VideoLost'] ?? 'n/a')) ?></span></div>
                <div><span class="k">ChanNum</span><span class="v"><?= htmlspecialchars((string)($liveInfo['ChanNum'] ?? 'n/a')) ?></span></div>
            </div>
            <div style="padding:0 20px 16px">
                <div class="dbg-raw">getDeviceStatus: <?= htmlspecialchars(json_encode($liveStatus, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: 'null') ?>

getLoadDeviceInfo.devstaus: <?= htmlspecialchars(json_encode($liveInfo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: 'null') ?></div>
            </div>
            <?php endif; ?>
        </div>

        <div class="dbg-section-title">Last Recorded Cache State (from monitor)</div>
        <div class="admin-card" style="padding:0;overflow:hidden">
            <?php if (empty($cacheEntries)): ?>
                <div class="empty-state small"><p>No cache entry yet for this vehicle — monitor hasn't checked it since this debug feature was deployed.</p></div>
            <?php else: ?>
            <table class="log-table">
                <thead><tr><th>Key</th><th>Status</th><th>Last Checked</th><th>Since</th></tr></thead>
                <tbody>
                    <?php foreach ($cacheEntries as $key => $val):
                        $since = $val['offline_since'] ?? $val['lost_since'] ?? $val['not_rec_since'] ?? null;
                    ?>
                    <tr>
                        <td class="muted"><?= htmlspecialchars($key) ?></td>
                        <td><?= htmlspecialchars((string)($val['status'] ?? ($val['online'] ? 'online' : 'offline'))) ?></td>
                        <td class="log-time"><?= htmlspecialchars($val['checked'] ?? '—') ?></td>
                        <td class="muted"><?= $since ? htmlspecialchars($since) : '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <div class="dbg-section-title">Event History — <?= htmlspecialchars($plate) ?> (<?= count($history) ?> event<?= count($history) !== 1 ? 's' : '' ?>)</div>
        <div class="admin-card" style="padding:0;overflow:hidden">
            <?php if (empty($history)): ?>
                <div class="empty-state small"><p>No events recorded for this vehicle in the log.</p></div>
            <?php else: ?>
            <table class="log-table">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Event</th>
                        <th>Channel</th>
                        <th>Duration</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $entry):
                        $ev   = $entry['event'] ?? '';
                        $meta = $eventMeta[$ev] ?? ['label' => $ev, 'color' => 'var(--text-dim)', 'bg' => 'rgba(255,255,255,.08)'];
                    ?>
                    <tr>
                        <td class="log-time"><?= htmlspecialchars($entry['time']) ?></td>
                        <td><span class="event-badge" style="background:<?= $meta['bg'] ?>;color:<?= $meta['color'] ?>"><?= htmlspecialchars($meta['label']) ?></span></td>
                        <td class="muted"><?= htmlspecialchars($entry['channel']) ?></td>
                        <td class="log-duration">
                            <?php if ($entry['duration'] === null): ?>
                                <span style="color:var(--danger);font-family:var(--mono);font-size:12px">Ongoing</span>
                            <?php else: ?>
                                <?= fmtDur($entry['duration']) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

    <?php endif; ?>

</div>
<script src="assets/monitor.js"></script>
</body>
</html>
