<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('security_cam');

define('LOG_FILE', CONFIG_DIR . 'status_log.json');

$csrf = csrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'clear') {
    if (!verifyCsrf($_POST['csrf'] ?? '')) {
        header('Location: log.php');
        exit;
    }
    file_put_contents(LOG_FILE, '[]', LOCK_EX);
    header('Location: log.php');
    exit;
}

$log = [];
if (file_exists(LOG_FILE)) {
    $log = json_decode(file_get_contents(LOG_FILE), true) ?: [];
}
$log = array_reverse($log); // newest first

$cameraNames = array_unique(array_column($log, 'camera_name'));
sort($cameraNames);

$filterCam = $_GET['camera'] ?? '';
if ($filterCam) {
    $log = array_values(array_filter($log, function($e) use ($filterCam) {
        return $e['camera_name'] === $filterCam;
    }));
}

function formatDuration(?int $secs): string {
    if ($secs === null) return '—';
    if ($secs < 60)    return $secs . 's';
    if ($secs < 3600)  return floor($secs / 60) . 'm ' . ($secs % 60) . 's';
    return floor($secs / 3600) . 'h ' . floor(($secs % 3600) / 60) . 'm';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Offline Log — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
</head>
<body class="admin-page">
<?php $mainTab = 'security'; $subTab = 'log'; include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="admin-card" style="padding:14px 20px">
        <form id="clearForm" method="post" onsubmit="return confirm('Clear all log entries?')">
            <input type="hidden" name="action" value="clear">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
        </form>
        <form method="get" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
            <div class="control-group">
                <label>Camera</label>
                <select name="camera" onchange="this.form.submit()" style="background:var(--bg);border:1px solid var(--border2);border-radius:var(--radius);color:var(--text);padding:6px 10px;font-size:13px">
                    <option value="">All cameras</option>
                    <?php foreach ($cameraNames as $n): ?>
                        <option value="<?= htmlspecialchars($n) ?>" <?= $filterCam === $n ? 'selected' : '' ?>><?= htmlspecialchars($n) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($filterCam): ?>
                <a href="log.php" class="btn btn-ghost btn-sm" style="align-self:flex-end">Clear filter</a>
            <?php endif; ?>
            <span class="muted" style="margin-left:auto;align-self:center"><?= count($log) ?> event<?= count($log) !== 1 ? 's' : '' ?></span>
            <a href="#" onclick="exportCsv(); return false;" class="btn btn-outline btn-sm" style="align-self:flex-end">Export CSV</a>
            <button type="submit" form="clearForm" class="btn btn-ghost btn-sm" style="color:var(--danger);align-self:flex-end">Clear Log</button>
        </form>
    </div>

    <div class="admin-card" style="padding:0;overflow:hidden">
        <?php if (empty($log)): ?>
            <div class="empty-state small"><p>No offline events recorded.</p></div>
        <?php else: ?>
        <table class="log-table">
            <thead>
                <tr>
                    <th>Time offline</th>
                    <th>Camera</th>
                    <th>Recorder</th>
                    <th>Duration offline</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($log as $entry): ?>
                <tr>
                    <td class="log-time"><?= htmlspecialchars($entry['time']) ?></td>
                    <td><?= htmlspecialchars($entry['camera_name']) ?></td>
                    <td class="muted"><?= htmlspecialchars($entry['recorder']) ?></td>
                    <td class="log-duration">
                        <?php if ($entry['duration'] === null): ?>
                            <span style="color:var(--danger);font-family:var(--mono);font-size:12px">Ongoing</span>
                        <?php else: ?>
                            <?= formatDuration($entry['duration']) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

</div>

<script>
function exportCsv() {
    var rows = [['Time Offline','Camera','Recorder','Duration']];
    document.querySelectorAll('.log-table tbody tr').forEach(function(tr) {
        var cells = tr.querySelectorAll('td');
        rows.push([
            cells[0].textContent.trim(),
            cells[1].textContent.trim(),
            cells[2].textContent.trim(),
            cells[3].textContent.trim(),
        ]);
    });
    var csv = rows.map(function(r) {
        return r.map(function(c) { return '"' + c.replace(/"/g, '""') + '"'; }).join(',');
    }).join('\n');
    var a = document.createElement('a');
    a.href = 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv);
    a.download = 'offline_log_' + new Date().toISOString().slice(0, 10) + '.csv';
    a.click();
}
</script>
<script src="assets/monitor.js"></script>
</body>
</html>
