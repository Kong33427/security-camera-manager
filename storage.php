<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

function readCfg(string $file): array {
    if (!file_exists($file)) return [];
    return json_decode(file_get_contents($file), true) ?: [];
}

$secCfg = readCfg(__DIR__ . '/config/line_settings.json');
$carCfg = readCfg(__DIR__ . '/config/car_line_settings.json');

$configs = [
    'security' => [
        'label'  => 'Security Cameras',
        'url'    => rtrim(trim($secCfg['supabase_url'] ?? ''), '/'),
        'bucket' => trim($secCfg['supabase_bucket'] ?? 'snapshots'),
        'ready'  => !empty($secCfg['supabase_url']) && !empty($secCfg['supabase_key']),
    ],
    'car' => [
        'label'  => 'Car Cameras',
        'url'    => rtrim(trim($carCfg['supabase_url'] ?? ''), '/'),
        'bucket' => trim($carCfg['supabase_bucket'] ?? 'snapshots'),
        'ready'  => !empty($carCfg['supabase_url']) && !empty($carCfg['supabase_key']),
    ],
];

function fmtBytes(int $bytes): string {
    if ($bytes < 1024)           return $bytes . ' B';
    if ($bytes < 1024 * 1024)    return round($bytes / 1024, 1) . ' KB';
    if ($bytes < 1024 ** 3)      return round($bytes / (1024 * 1024), 1) . ' MB';
    return round($bytes / (1024 ** 3), 2) . ' GB';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Storage — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
<style>
.storage-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:16px; }
.storage-meta { font-size:12px; color:var(--text-dim); font-family:var(--mono); margin-bottom:16px; line-height:1.8; }
.storage-stat { display:flex; justify-content:space-between; align-items:baseline; padding:8px 0; border-bottom:1px solid var(--border); }
.storage-stat:last-child { border-bottom:none; }
.storage-stat-lbl { font-size:12px; color:var(--text-dim); }
.storage-stat-val { font-size:18px; font-weight:700; font-family:var(--mono); }
</style>
</head>
<body class="admin-page">
<?php $mainTab = 'admin'; $subTab = 'storage'; include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="storage-grid">
    <?php foreach ($configs as $type => $cfg): ?>
        <div class="admin-card" id="card-<?= $type ?>">
            <h2><?= htmlspecialchars($cfg['label']) ?></h2>

            <?php if (!$cfg['ready']): ?>
                <p class="muted" style="font-size:13px">Supabase is not configured in the LINE settings for this section.</p>
            <?php else: ?>
                <div class="storage-meta">
                    <div>Bucket: <strong style="color:var(--text)"><?= htmlspecialchars($cfg['bucket']) ?></strong></div>
                    <div>URL: <span style="color:var(--text-muted)"><?= htmlspecialchars($cfg['url']) ?></span></div>
                </div>
                <div id="stats-<?= $type ?>" style="display:none">
                    <div class="storage-stat">
                        <span class="storage-stat-lbl">Files stored</span>
                        <span class="storage-stat-val" id="val-files-<?= $type ?>">—</span>
                    </div>
                    <div class="storage-stat">
                        <span class="storage-stat-lbl">Total size</span>
                        <span class="storage-stat-val" id="val-size-<?= $type ?>">—</span>
                    </div>
                    <div class="storage-stat">
                        <span class="storage-stat-lbl">Date folders</span>
                        <span class="storage-stat-val" id="val-folders-<?= $type ?>">—</span>
                    </div>
                    <div class="storage-stat">
                        <span class="storage-stat-lbl">Date range</span>
                        <span class="storage-stat-val" style="font-size:13px" id="val-range-<?= $type ?>">—</span>
                    </div>
                </div>
                <div id="error-<?= $type ?>" style="display:none;color:var(--danger);font-size:13px;margin-bottom:12px"></div>
                <button class="btn btn-outline btn-sm" id="btn-<?= $type ?>" onclick="checkUsage('<?= $type ?>')">Check Usage</button>
                <span id="spin-<?= $type ?>" style="display:none;font-size:12px;color:var(--text-dim);margin-left:10px">Scanning bucket…</span>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    </div>

</div>

<script>
function fmtBytes(b) {
    if (b < 1024)             return b + ' B';
    if (b < 1024*1024)        return (b/1024).toFixed(1) + ' KB';
    if (b < 1024*1024*1024)   return (b/(1024*1024)).toFixed(1) + ' MB';
    return (b/(1024*1024*1024)).toFixed(2) + ' GB';
}

function checkUsage(type) {
    var btn  = document.getElementById('btn-'  + type);
    var spin = document.getElementById('spin-' + type);
    var err  = document.getElementById('error-'  + type);
    var stats = document.getElementById('stats-' + type);

    btn.disabled  = true;
    spin.style.display = '';
    err.style.display  = 'none';
    stats.style.display = 'none';

    fetch('supabase_usage.php?type=' + type + '&t=' + Date.now())
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (!d.ok) {
                err.textContent    = '✗ ' + d.error;
                err.style.display  = '';
            } else {
                document.getElementById('val-files-'   + type).textContent = d.files + (d.capped ? '+' : '');
                document.getElementById('val-size-'    + type).textContent = fmtBytes(d.bytes);
                document.getElementById('val-folders-' + type).textContent = d.folders;
                document.getElementById('val-range-'   + type).textContent = d.date_range || '—';
                stats.style.display = '';
            }
        })
        .catch(function() {
            err.textContent   = '✗ Request failed';
            err.style.display = '';
        })
        .finally(function() {
            btn.disabled       = false;
            spin.style.display = 'none';
        });
}
</script>
<script src="assets/monitor.js"></script>
</body>
</html>
