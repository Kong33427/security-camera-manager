<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

function readLineCfg(string $file): array {
    if (!file_exists($file)) return [];
    $d = json_decode(file_get_contents($file), true);
    return is_array($d) ? $d : [];
}

$sec = readLineCfg(__DIR__ . '/config/line_settings.json');
$car = readLineCfg(__DIR__ . '/config/car_line_settings.json');

$secEnabled    = !empty($sec['enabled']);
$secToken      = $sec['channel_access_token'] ?? '';
$secGroupIds   = implode("\n", $sec['group_ids']      ?? []);
$secTestIds    = implode("\n", $sec['test_group_ids']  ?? []);
$secUseTest    = !empty($sec['use_test_group']);
$secSbUrl      = $sec['supabase_url']              ?? '';
$secSbKey      = $sec['supabase_key']              ?? '';
$secSbBucket   = $sec['supabase_bucket']           ?? 'snapshots';
$secRetention  = (int)($sec['supabase_retention_days'] ?? 0);

$carEnabled    = !empty($car['enabled']);
$carToken      = $car['channel_access_token'] ?? '';
$carGroupIds   = implode("\n", $car['group_ids']      ?? []);
$carTestIds    = implode("\n", $car['test_group_ids']  ?? []);
$carUseTest    = !empty($car['use_test_group']);
$carSbUrl      = $car['supabase_url']              ?? '';
$carSbKey      = $car['supabase_key']              ?? '';
$carSbBucket   = $car['supabase_bucket']           ?? 'snapshots';
$carRetention  = (int)($car['supabase_retention_days'] ?? 0);

$RETENTION_OPTS = [0 => 'Keep forever', 7 => '7 days', 14 => '14 days', 30 => '30 days', 90 => '90 days'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>LINE Settings — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
<style>
.line-grid  { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
@media(max-width:900px) { .line-grid { grid-template-columns:1fr; } }
.line-field { margin-bottom:14px; }
.line-field label { display:block; font-size:11px; color:var(--text-dim); text-transform:uppercase; letter-spacing:.06em; margin-bottom:5px; }
.line-field input,
.line-field textarea,
.line-field select { width:100%; background:var(--bg); border:1px solid var(--border2); border-radius:var(--radius); padding:8px 10px; color:var(--text); font-size:13px; font-family:var(--mono); outline:none; transition:border-color .15s; }
.line-field input:focus,
.line-field textarea:focus { border-color:var(--accent); }
.line-field textarea { resize:vertical; min-height:70px; }
.line-hint  { font-size:11px; color:var(--text-muted); margin-top:4px; }
.line-toggle { display:flex; align-items:center; gap:8px; margin-bottom:14px; }
.line-toggle input[type=checkbox] { width:16px; height:16px; cursor:pointer; accent-color:var(--accent); }
.line-toggle label { font-size:13px; color:var(--text-dim); cursor:pointer; }
.mode-toggle { display:flex; border:1px solid var(--border2); border-radius:var(--radius); overflow:hidden; width:fit-content; margin-top:2px; }
.mode-option { display:flex; }
.mode-option input[type=radio] { display:none; }
.mode-option span { padding:5px 14px; font-size:12px; cursor:pointer; color:var(--text-dim); transition:all .15s; user-select:none; }
.mode-option input:checked + span { background:var(--accent); color:#000; font-weight:600; }
.mode-option.test input:checked + span { background:#ff9500; color:#000; }
.mode-option:not(:last-child) span { border-right:1px solid var(--border2); }
</style>
</head>
<body class="admin-page">
<?php $mainTab = 'admin'; $subTab = 'line'; include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">
<div class="line-grid">

<!-- ── Security Camera LINE ────────────────────────────────────────────── -->
<div class="admin-card">
    <h2 style="margin-bottom:18px">
        <svg width="18" height="18" viewBox="0 0 48 48" fill="none" style="vertical-align:middle;margin-right:6px"><rect x="4" y="8" width="40" height="32" rx="6" fill="#06C755" fill-opacity=".15" stroke="#06C755" stroke-width="2"/><path d="M24 14c-8 0-14 4.5-14 10 0 4.5 3.5 8.4 8.6 9.8l-1.2 4.2 5-3.2C23.6 35 23.8 35 24 35c8 0 14-4.5 14-10S32 14 24 14z" fill="#06C755"/></svg>
        Security Camera LINE
    </h2>
    <div class="line-toggle">
        <input type="checkbox" id="secEnabled" <?= $secEnabled ? 'checked' : '' ?>>
        <label for="secEnabled">Send to LINE group after each capture</label>
    </div>
    <div class="line-field">
        <label>Channel Access Token</label>
        <input type="text" id="secToken" value="<?= htmlspecialchars($secToken) ?>" placeholder="Long-lived channel access token" autocomplete="off">
        <div class="line-hint">LINE Developers → Your channel → Messaging API → Issue token</div>
    </div>
    <div class="line-field">
        <label>Send To</label>
        <div class="mode-toggle">
            <label class="mode-option">
                <input type="radio" name="secMode" id="secModeReal" value="real" <?= !$secUseTest ? 'checked' : '' ?>>
                <span>Real Group</span>
            </label>
            <label class="mode-option test">
                <input type="radio" name="secMode" id="secModeTest" value="test" <?= $secUseTest ? 'checked' : '' ?>>
                <span>Test Group</span>
            </label>
        </div>
    </div>
    <div class="line-field">
        <label>Real Group ID(s) <span style="font-weight:400">(one per line)</span></label>
        <textarea id="secGroupIds" placeholder="C1234abcd..."><?= htmlspecialchars($secGroupIds) ?></textarea>
    </div>
    <div class="line-field">
        <label>Test Group ID(s) <span style="font-weight:400">(one per line)</span></label>
        <textarea id="secTestGroupIds" placeholder="C1234abcd..."><?= htmlspecialchars($secTestIds) ?></textarea>
    </div>
    <div class="line-field">
        <label>Supabase Project URL</label>
        <input type="text" id="secSbUrl" value="<?= htmlspecialchars($secSbUrl) ?>" placeholder="https://xxxxxxxxxxxx.supabase.co" autocomplete="off">
    </div>
    <div class="line-field">
        <label>Supabase Service Role Key</label>
        <input type="text" id="secSbKey" value="<?= htmlspecialchars($secSbKey) ?>" placeholder="eyJhbGciOiJIUzI1NiIs..." autocomplete="off">
        <div class="line-hint">Project Settings → API → <strong>service_role</strong> secret key</div>
    </div>
    <div class="line-field">
        <label>Storage Bucket</label>
        <input type="text" id="secSbBucket" value="<?= htmlspecialchars($secSbBucket) ?>" placeholder="snapshots" autocomplete="off">
        <div class="line-hint">Create a <strong>private</strong> bucket in Supabase Storage. Default: <code>snapshots</code></div>
    </div>
    <div class="line-field">
        <label>Image Retention</label>
        <select id="secRetention">
            <?php foreach ($RETENTION_OPTS as $v => $l): ?>
            <option value="<?= $v ?>" <?= $secRetention === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
        </select>
        <div class="line-hint">Images older than this are automatically deleted from Supabase after each send.</div>
    </div>
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <button class="btn btn-primary btn-sm" onclick="saveLine('sec')">Save Settings</button>
        <button class="btn btn-outline btn-sm" onclick="testLine('sec')">Send Test</button>
        <span id="secStatus" style="font-size:12px;color:var(--text-dim)"></span>
    </div>
</div>

<!-- ── Car Camera LINE ─────────────────────────────────────────────────── -->
<div class="admin-card">
    <h2 style="margin-bottom:18px">
        <svg width="18" height="18" viewBox="0 0 48 48" fill="none" style="vertical-align:middle;margin-right:6px"><rect x="4" y="8" width="40" height="32" rx="6" fill="#06C755" fill-opacity=".15" stroke="#06C755" stroke-width="2"/><path d="M24 14c-8 0-14 4.5-14 10 0 4.5 3.5 8.4 8.6 9.8l-1.2 4.2 5-3.2C23.6 35 23.8 35 24 35c8 0 14-4.5 14-10S32 14 24 14z" fill="#06C755"/></svg>
        Car Camera LINE
    </h2>
    <div class="line-toggle">
        <input type="checkbox" id="carEnabled" <?= $carEnabled ? 'checked' : '' ?>>
        <label for="carEnabled">Send to LINE group after each capture</label>
    </div>
    <div class="line-field">
        <label>Channel Access Token</label>
        <input type="text" id="carToken" value="<?= htmlspecialchars($carToken) ?>" placeholder="Long-lived channel access token" autocomplete="off">
        <div class="line-hint">LINE Developers → Your channel → Messaging API → Issue token</div>
    </div>
    <div class="line-field">
        <label>Send To</label>
        <div class="mode-toggle">
            <label class="mode-option">
                <input type="radio" name="carMode" id="carModeReal" value="real" <?= !$carUseTest ? 'checked' : '' ?>>
                <span>Real Group</span>
            </label>
            <label class="mode-option test">
                <input type="radio" name="carMode" id="carModeTest" value="test" <?= $carUseTest ? 'checked' : '' ?>>
                <span>Test Group</span>
            </label>
        </div>
    </div>
    <div class="line-field">
        <label>Real Group ID(s) <span style="font-weight:400">(one per line)</span></label>
        <textarea id="carGroupIds" placeholder="C1234abcd..."><?= htmlspecialchars($carGroupIds) ?></textarea>
    </div>
    <div class="line-field">
        <label>Test Group ID(s) <span style="font-weight:400">(one per line)</span></label>
        <textarea id="carTestGroupIds" placeholder="C1234abcd..."><?= htmlspecialchars($carTestIds) ?></textarea>
    </div>
    <div class="line-field">
        <label>Supabase Project URL</label>
        <input type="text" id="carSbUrl" value="<?= htmlspecialchars($carSbUrl) ?>" placeholder="https://xxxxxxxxxxxx.supabase.co" autocomplete="off">
    </div>
    <div class="line-field">
        <label>Supabase Service Role Key</label>
        <input type="text" id="carSbKey" value="<?= htmlspecialchars($carSbKey) ?>" placeholder="eyJhbGciOiJIUzI1NiIs..." autocomplete="off">
        <div class="line-hint">Project Settings → API → <strong>service_role</strong> secret key</div>
    </div>
    <div class="line-field">
        <label>Storage Bucket</label>
        <input type="text" id="carSbBucket" value="<?= htmlspecialchars($carSbBucket) ?>" placeholder="snapshots" autocomplete="off">
        <div class="line-hint">Create a <strong>private</strong> bucket in Supabase Storage. Default: <code>snapshots</code></div>
    </div>
    <div class="line-field">
        <label>Image Retention</label>
        <select id="carRetention">
            <?php foreach ($RETENTION_OPTS as $v => $l): ?>
            <option value="<?= $v ?>" <?= $carRetention === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
        </select>
        <div class="line-hint">Images older than this are automatically deleted from Supabase after each send.</div>
    </div>
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <button class="btn btn-primary btn-sm" onclick="saveLine('car')">Save Settings</button>
        <button class="btn btn-outline btn-sm" onclick="testLine('car')">Send Test</button>
        <span id="carStatus" style="font-size:12px;color:var(--text-dim)"></span>
    </div>
</div>

</div><!-- /line-grid -->
</div><!-- /admin-body -->

<script>
var ENDPOINTS = {
    sec: { type: 'security' },
    car: { type: 'car'      },
};

function saveLine(p) {
    var fd = new FormData();
    fd.append('config_type',             ENDPOINTS[p].type);
    fd.append('enabled',                 document.getElementById(p + 'Enabled').checked ? '1' : '');
    fd.append('channel_access_token',    document.getElementById(p + 'Token').value);
    fd.append('use_test_group',          document.getElementById(p + 'ModeTest').checked ? '1' : '');
    fd.append('group_ids',               document.getElementById(p + 'GroupIds').value);
    fd.append('test_group_ids',          document.getElementById(p + 'TestGroupIds').value);
    fd.append('supabase_url',            document.getElementById(p + 'SbUrl').value);
    fd.append('supabase_key',            document.getElementById(p + 'SbKey').value);
    fd.append('supabase_bucket',         document.getElementById(p + 'SbBucket').value);
    fd.append('supabase_retention_days', document.getElementById(p + 'Retention').value);
    var stat = document.getElementById(p + 'Status');
    stat.style.color = 'var(--text-dim)';
    stat.textContent = 'Saving…';
    fetch('save_line_settings.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            stat.textContent = d.ok ? '✓ Saved' : '✗ ' + (d.error || 'unknown');
            stat.style.color = d.ok ? 'var(--accent)' : 'var(--danger)';
        })
        .catch(function() {
            stat.textContent = '✗ Request failed';
            stat.style.color = 'var(--danger)';
        });
}

function testLine(p) {
    var stat = document.getElementById(p + 'Status');
    stat.style.color = 'var(--text-dim)';
    stat.textContent = 'Sending test…';
    var fd = new FormData();
    fd.append('config_type', ENDPOINTS[p].type);
    fetch('test_line.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            stat.textContent = d.ok ? '✓ ' + (d.message || 'Sent') : '✗ ' + (d.error || 'Failed');
            stat.style.color = d.ok ? 'var(--accent)' : 'var(--danger)';
        })
        .catch(function() {
            stat.textContent = '✗ Request failed';
            stat.style.color = 'var(--danger)';
        });
}
</script>
<script src="assets/monitor.js"></script>
</body>
</html>
