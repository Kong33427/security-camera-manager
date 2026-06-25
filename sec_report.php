<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('security_cam');

$logFile = CONFIG_DIR . 'status_log.json';
$log = [];
if (file_exists($logFile)) {
    $log = json_decode(file_get_contents($logFile), true) ?: [];
}

$period = $_GET['period'] ?? 'month';
$now    = time();
if ($period === 'week')      $cutoff = $now - 7 * 86400;
elseif ($period === 'month') $cutoff = strtotime(date('Y-m-01'));
else                         $cutoff = 0;

if ($cutoff) {
    $log = array_values(array_filter($log, function($e) use ($cutoff) {
        return strtotime($e['time']) >= $cutoff;
    }));
}

$stats = [];
foreach ($log as $entry) {
    $key = ($entry['camera_name'] ?? '') . '||' . ($entry['recorder'] ?? '');
    if (!isset($stats[$key])) {
        $stats[$key] = [
            'camera'     => $entry['camera_name'] ?? '—',
            'recorder'   => $entry['recorder']    ?? '—',
            'events'     => 0,
            'total_secs' => 0,
            'completed'  => 0,
            'last'       => '',
        ];
    }
    $stats[$key]['events']++;
    if ($entry['duration'] !== null) {
        $stats[$key]['total_secs'] += $entry['duration'];
        $stats[$key]['completed']++;
    }
    if ($entry['time'] > $stats[$key]['last']) $stats[$key]['last'] = $entry['time'];
}

uasort($stats, function($a, $b) { return $b['total_secs'] <=> $a['total_secs']; });

$totalEvents     = count($log);
$totalSecs       = array_sum(array_column($stats, 'total_secs'));
$affectedCameras = count($stats);

function fmtDur(int $secs): string {
    if ($secs === 0)  return '0s';
    if ($secs < 60)   return $secs . 's';
    if ($secs < 3600) return floor($secs / 60) . 'm ' . ($secs % 60) . 's';
    return floor($secs / 3600) . 'h ' . floor(($secs % 3600) / 60) . 'm';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Security Camera Report — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
<style>
.stat-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; }
.stat-card { text-align:center; padding:20px; }
.stat-val  { font-size:28px; font-weight:700; font-family:var(--mono); line-height:1; }
.stat-lbl  { font-size:12px; color:var(--text-dim); margin-top:6px; }
</style>
</head>
<body class="admin-page">
<?php $mainTab = 'security'; $subTab = 'sec-report'; include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="admin-card" style="padding:14px 20px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <?php foreach (['week' => 'This Week', 'month' => 'This Month', 'all' => 'All Time'] as $p => $label): ?>
            <a href="?period=<?= $p ?>" class="btn btn-sm <?= $period === $p ? 'btn-outline' : 'btn-ghost' ?>"
               style="<?= $period === $p ? 'color:var(--accent)' : '' ?>"><?= $label ?></a>
        <?php endforeach; ?>
        <a href="log.php" class="btn btn-ghost btn-sm" style="margin-left:auto">View Full Log →</a>
    </div>

    <div class="stat-grid">
        <div class="admin-card stat-card">
            <div class="stat-val" style="color:var(--danger)"><?= $totalEvents ?></div>
            <div class="stat-lbl">Offline Events</div>
        </div>
        <div class="admin-card stat-card">
            <div class="stat-val"><?= $totalSecs ? fmtDur($totalSecs) : '—' ?></div>
            <div class="stat-lbl">Total Downtime</div>
        </div>
        <div class="admin-card stat-card">
            <div class="stat-val"><?= $affectedCameras ?></div>
            <div class="stat-lbl">Cameras Affected</div>
        </div>
    </div>

    <div class="admin-card" style="padding:0;overflow:hidden">
        <?php if (empty($stats)): ?>
            <div class="empty-state small"><p>No events recorded for this period.</p></div>
        <?php else: ?>
        <table class="log-table">
            <thead>
                <tr>
                    <th>Camera</th>
                    <th>Recorder</th>
                    <th>Events</th>
                    <th>Total Downtime</th>
                    <th>Avg Duration</th>
                    <th>Last Incident</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($stats as $s):
                    $avg    = $s['completed'] ? intval($s['total_secs'] / $s['completed']) : null;
                    $danger = $s['total_secs'] > 3600;
                ?>
                <tr>
                    <td><?= htmlspecialchars($s['camera']) ?></td>
                    <td class="muted"><?= htmlspecialchars($s['recorder']) ?></td>
                    <td class="log-duration"><?= $s['events'] ?></td>
                    <td class="log-duration"<?= $danger ? ' style="color:var(--danger)"' : '' ?>><?= $s['total_secs'] ? fmtDur($s['total_secs']) : '—' ?></td>
                    <td class="muted"><?= $avg !== null ? fmtDur($avg) : '—' ?></td>
                    <td class="log-time"><?= htmlspecialchars($s['last']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

</div>
<script src="assets/monitor.js"></script>
</body>
</html>
