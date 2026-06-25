<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('security_cam');

define('WATCHLIST_LOG', CONFIG_DIR . 'watchlist_log.json');

$csrf = csrfToken();
$_SESSION['watchlist_last_viewed'] = date('Y-m-d H:i:s');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'clear') {
    if (verifyCsrf($_POST['csrf'] ?? '')) {
        file_put_contents(WATCHLIST_LOG, '[]', LOCK_EX);
    }
    header('Location: watchlist_log.php');
    exit;
}

$log = [];
if (file_exists(WATCHLIST_LOG)) {
    $log = json_decode(file_get_contents(WATCHLIST_LOG), true) ?: [];
}
$log = array_reverse($log);

$camNames = array_unique(array_column($log, 'camera_name'));
sort($camNames);

$filterCam = $_GET['camera'] ?? '';
if ($filterCam) {
    $log = array_values(array_filter($log, function($e) use ($filterCam) { return $e['camera_name'] === $filterCam; }));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Watchlist Log — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
</head>
<body class="admin-page">
<?php $mainTab = 'security'; $subTab = 'watchlist-log'; include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="admin-card" style="padding:14px 20px">
        <form id="clearForm" method="post" onsubmit="return confirm('Clear all watchlist log entries?')">
            <input type="hidden" name="action" value="clear">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
        </form>
        <form method="get" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
            <div class="control-group">
                <label>Camera</label>
                <select name="camera" onchange="this.form.submit()" style="background:var(--bg);border:1px solid var(--border2);border-radius:var(--radius);color:var(--text);padding:6px 10px;font-size:13px">
                    <option value="">All cameras</option>
                    <?php foreach ($camNames as $n): ?>
                        <option value="<?= htmlspecialchars($n) ?>" <?= $filterCam === $n ? 'selected' : '' ?>><?= htmlspecialchars($n) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($filterCam): ?>
                <a href="watchlist_log.php" class="btn btn-ghost btn-sm" style="align-self:flex-end">Clear filter</a>
            <?php endif; ?>
            <span class="muted" style="margin-left:auto;align-self:center"><?= count($log) ?> event<?= count($log) !== 1 ? 's' : '' ?></span>
            <a href="#" onclick="exportCsv(); return false;" class="btn btn-outline btn-sm" style="align-self:flex-end">Export CSV</a>
            <button type="submit" form="clearForm" class="btn btn-ghost btn-sm" style="color:var(--danger);align-self:flex-end">Clear Log</button>
        </form>
    </div>

    <div class="admin-card" style="padding:0;overflow:hidden">
        <?php if (empty($log)): ?>
            <div class="empty-state small"><p>No change events recorded yet.</p></div>
        <?php else: ?>
        <table class="log-table">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Camera</th>
                    <th>Recorder</th>
                    <th>Change</th>
                    <th>Snapshot</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($log as $entry): ?>
                <tr>
                    <td class="log-time"><?= htmlspecialchars($entry['time']) ?></td>
                    <td><?= htmlspecialchars($entry['camera_name']) ?></td>
                    <td class="muted"><?= htmlspecialchars($entry['recorder']) ?></td>
                    <td>
                        <?php $pct = (float)($entry['change_pct'] ?? 0); ?>
                        <span style="font-family:var(--mono);font-size:12px;color:<?= $pct >= 20 ? 'var(--danger)' : ($pct >= 10 ? '#ffaa00' : 'var(--text)') ?>">
                            <?= htmlspecialchars(number_format($pct, 1)) ?>%
                        </span>
                    </td>
                    <td>
                        <?php if (!empty($entry['snapshot']) && file_exists(__DIR__ . '/' . $entry['snapshot'])): ?>
                            <a href="<?= htmlspecialchars($entry['snapshot']) ?>" target="_blank" rel="noopener"
                               style="display:inline-block;border-radius:3px;overflow:hidden;line-height:0">
                                <img src="<?= htmlspecialchars($entry['snapshot']) ?>"
                                     style="width:80px;height:60px;object-fit:cover;border-radius:3px;display:block"
                                     alt="Event snapshot">
                            </a>
                        <?php else: ?>
                            <span class="muted">—</span>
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
    var rows = [['Time','Camera','Recorder','Change %','Snapshot']];
    document.querySelectorAll('.log-table tbody tr').forEach(function(tr) {
        var cells = tr.querySelectorAll('td');
        rows.push([
            cells[0].textContent.trim(),
            cells[1].textContent.trim(),
            cells[2].textContent.trim(),
            cells[3].textContent.trim(),
            cells[4].querySelector('a') ? cells[4].querySelector('a').href : '',
        ]);
    });
    var csv = rows.map(function(r) {
        return r.map(function(c) { return '"' + c.replace(/"/g, '""') + '"'; }).join(',');
    }).join('\n');
    var a = document.createElement('a');
    a.href = 'data:text/csv;charset=utf-8,' + encodeURIComponent(csv);
    a.download = 'watchlist_log_' + new Date().toISOString().slice(0, 10) + '.csv';
    a.click();
}
</script>
<script src="assets/monitor.js"></script>
</body>
</html>
