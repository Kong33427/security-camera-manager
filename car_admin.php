<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();
require_once __DIR__ . '/includes/car_devices.php';

$mainTab = 'admin'; $subTab = 'car-cameras';

$plates = array_keys(CAR_DEVICES);
sort($plates);
$overrides = carChannelOverrides();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Car Camera Settings — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="admin-card">
        <h2>Car Camera Channel Count</h2>
        <p class="muted" style="margin:-4px 0 14px;font-size:12px;max-width:640px">
            Sets how many dash-cam channels each vehicle has. The DVR reports a live channel count
            automatically, but a manual value here always overrides it — use this when a vehicle
            has fewer cameras actually installed than its DVR unit supports.
        </p>
        <table class="log-table">
            <thead>
                <tr>
                    <th>Vehicle</th>
                    <th>Device ID</th>
                    <th>Channels</th>
                    <th>Source</th>
                    <th></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($plates as $p):
                    $did      = CAR_DEVICES[$p];
                    $resolved = carResolveChannelCount($p, null, $overrides);
                ?>
                <tr data-plate="<?= htmlspecialchars($p) ?>">
                    <td style="font-family:var(--mono)"><?= htmlspecialchars($p) ?></td>
                    <td class="muted" style="font-family:var(--mono);font-size:11px"><?= htmlspecialchars($did) ?></td>
                    <td>
                        <input type="number" class="ch-count-input" min="1" max="8" value="<?= (int)$resolved['count'] ?>"
                               style="width:56px;background:var(--bg);border:1px solid var(--border2);border-radius:var(--radius);color:var(--text);padding:4px 8px;font-family:var(--mono)">
                    </td>
                    <td class="ch-source muted" style="font-size:11px"><?= $resolved['source'] === 'manual' ? 'Manual' : 'Auto (live)' ?></td>
                    <td>
                        <button class="btn btn-primary btn-xs" onclick="saveChCount(this)">Save</button>
                        <button class="btn btn-ghost btn-xs ch-reset-btn" onclick="resetChCount(this)" style="<?= $resolved['source'] !== 'manual' ? 'display:none' : '' ?>">Reset to Auto</button>
                    </td>
                    <td class="ch-status muted" style="font-size:11px"></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</div>

<script>
function saveChCount(btn) {
    var row   = btn.closest('tr');
    var plate = row.dataset.plate;
    var count = row.querySelector('.ch-count-input').value;
    setRowBusy(row, true);
    postChCount(plate, count).then(function(d) {
        setRowBusy(row, false);
        if (d.ok) {
            applyResult(row, d);
            setRowStatus(row, '✓ Saved', 'var(--accent)');
        } else {
            setRowStatus(row, '✗ ' + (d.error || 'Failed'), 'var(--danger)');
        }
    }).catch(function() {
        setRowBusy(row, false);
        setRowStatus(row, '✗ Network error', 'var(--danger)');
    });
}

function resetChCount(btn) {
    var row   = btn.closest('tr');
    var plate = row.dataset.plate;
    setRowBusy(row, true);
    postChCount(plate, '').then(function(d) {
        setRowBusy(row, false);
        if (d.ok) {
            applyResult(row, d);
            setRowStatus(row, '✓ Reset to auto', 'var(--accent)');
        } else {
            setRowStatus(row, '✗ ' + (d.error || 'Failed'), 'var(--danger)');
        }
    }).catch(function() {
        setRowBusy(row, false);
        setRowStatus(row, '✗ Network error', 'var(--danger)');
    });
}

function postChCount(plate, count) {
    return fetch('car_channel_set.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'plate=' + encodeURIComponent(plate) + '&count=' + encodeURIComponent(count)
    }).then(function(r) { return r.json(); });
}

function applyResult(row, d) {
    row.querySelector('.ch-count-input').value = d.count;
    row.querySelector('.ch-source').textContent = d.source === 'manual' ? 'Manual' : 'Auto (live)';
    row.querySelector('.ch-reset-btn').style.display = d.source === 'manual' ? '' : 'none';
}

function setRowBusy(row, busy) {
    row.querySelectorAll('button').forEach(function(b) { b.disabled = busy; });
}

function setRowStatus(row, text, color) {
    var el = row.querySelector('.ch-status');
    el.textContent = text;
    el.style.color = color;
}
</script>
</body>
</html>
