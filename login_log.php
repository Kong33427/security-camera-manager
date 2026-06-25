<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

define('LOGIN_LOG_FILE', CONFIG_DIR . 'login_log.json');

$csrf = csrfToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'clear') {
    if (!verifyCsrf($_POST['csrf'] ?? '')) {
        header('Location: login_log.php');
        exit;
    }
    file_put_contents(LOGIN_LOG_FILE, '[]', LOCK_EX);
    header('Location: login_log.php');
    exit;
}

$log = [];
if (file_exists(LOGIN_LOG_FILE)) {
    $log = json_decode(file_get_contents(LOGIN_LOG_FILE), true) ?: [];
}
$log = array_reverse($log);

$filterStatus = $_GET['status'] ?? '';
if ($filterStatus && in_array($filterStatus, ['success', 'failed'])) {
    $log = array_values(array_filter($log, function($e) use ($filterStatus) {
        return $e['status'] === $filterStatus;
    }));
}

$successCount = count(array_filter($log, function($e) { return $e['status'] === 'success'; }));
$failedCount  = count(array_filter($log, function($e) { return $e['status'] === 'failed'; }));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login Log — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
</head>
<body class="admin-page">
<?php $mainTab = 'admin'; $subTab = 'login-log'; include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="admin-card" style="padding:14px 20px">
        <form id="clearForm" method="post" onsubmit="return confirm('Clear all login log entries?')">
            <input type="hidden" name="action" value="clear">
            <input type="hidden" name="csrf"   value="<?= $csrf ?>">
        </form>
        <form method="get" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
            <div class="control-group">
                <label>Status</label>
                <select name="status" onchange="this.form.submit()" style="background:var(--bg);border:1px solid var(--border2);border-radius:var(--radius);color:var(--text);padding:6px 10px;font-size:13px">
                    <option value="">All (<?= count($log) ?>)</option>
                    <option value="success" <?= $filterStatus === 'success' ? 'selected' : '' ?>>Success (<?= $successCount ?>)</option>
                    <option value="failed"  <?= $filterStatus === 'failed'  ? 'selected' : '' ?>>Failed (<?= $failedCount ?>)</option>
                </select>
            </div>
            <?php if ($filterStatus): ?>
                <a href="login_log.php" class="btn btn-ghost btn-sm" style="align-self:flex-end">Clear filter</a>
            <?php endif; ?>
            <span class="muted" style="margin-left:auto;align-self:center"><?= count($log) ?> event<?= count($log) !== 1 ? 's' : '' ?></span>
            <a href="#" onclick="exportCsv(); return false;" class="btn btn-outline btn-sm" style="align-self:flex-end">Export CSV</a>
            <button type="submit" form="clearForm" class="btn btn-ghost btn-sm" style="color:var(--danger);align-self:flex-end">Clear Log</button>
        </form>
    </div>

    <div class="admin-card" style="padding:0;overflow:hidden">
        <?php if (empty($log)): ?>
            <div class="empty-state small"><p>No login events recorded.</p></div>
        <?php else: ?>
        <table class="log-table">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Username</th>
                    <th>Status</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($log as $entry): ?>
                <tr>
                    <td class="log-time"><?= htmlspecialchars($entry['time']) ?></td>
                    <td><?= htmlspecialchars($entry['username']) ?></td>
                    <td>
                        <?php if ($entry['status'] === 'success'): ?>
                            <span style="color:var(--accent);font-family:var(--mono);font-size:12px">✓ Success</span>
                        <?php else: ?>
                            <span style="color:var(--danger);font-family:var(--mono);font-size:12px">✗ Failed</span>
                        <?php endif; ?>
                    </td>
                    <td class="muted" style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars($entry['ip']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

</div>

<script>
function exportCsv() {
    var rows = [['Time','Username','Status','IP']];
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
    a.download = 'login_log_' + new Date().toISOString().slice(0, 10) + '.csv';
    a.click();
}
</script>
<script src="assets/monitor.js"></script>
</body>
</html>
