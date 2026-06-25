<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

$phpBin  = PHP_BINARY;
$script  = __DIR__ . DIRECTORY_SEPARATOR . 'task_monitor.php';
$secArg  = '"' . $script . '" security';
$carArg  = '"' . $script . '" car';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>CLI Setup — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
<style>
.setup-step     { display:flex; gap:14px; margin-bottom:20px; align-items:flex-start; }
.step-num       { width:24px; height:24px; border-radius:50%; background:var(--bg3); border:1px solid var(--border2);
                  display:flex; align-items:center; justify-content:center; font-size:12px;
                  font-weight:700; color:var(--text-dim); flex-shrink:0; margin-top:1px; }
.setup-label    { font-size:13px; color:var(--text); margin-bottom:6px; }
.setup-sub      { font-size:12px; color:var(--text-dim); margin-bottom:8px; }
.cmd-block      { display:flex; align-items:center; gap:8px; background:var(--bg); border:1px solid var(--border2);
                  border-radius:var(--radius); padding:8px 12px; font-family:var(--mono); font-size:12px;
                  color:var(--text); word-break:break-all; }
.cmd-block code { flex:1; }
.cmd-copy       { flex-shrink:0; cursor:pointer; color:var(--text-muted); font-size:11px;
                  background:none; border:1px solid var(--border2); border-radius:4px;
                  padding:3px 8px; transition:color .15s; }
.cmd-copy:hover { color:var(--accent); border-color:var(--accent); }
.setup-note     { font-size:12px; color:var(--text-muted); margin-top:6px; }
hr.setup-sep    { border:none; border-top:1px solid var(--border); margin:24px 0; }
</style>
</head>
<body class="admin-page">
<?php $mainTab = 'admin'; $subTab = 'cli-setup'; include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="admin-card">
        <h2 style="margin-bottom:4px">Task Scheduler Setup <span style="font-size:12px;font-weight:400;color:var(--text-dim)">(runs without browser)</span></h2>
        <p style="font-size:13px;color:var(--text-dim);margin:0 0 20px">When ready to upgrade to always-on monitoring, follow these steps once in Windows Task Scheduler.</p>

        <div class="setup-step">
            <div class="step-num">1</div>
            <div>
                <div class="setup-label">Open Task Scheduler</div>
                <div class="setup-sub">Press <strong>Win + S</strong>, search <strong>Task Scheduler</strong>, open it.</div>
            </div>
        </div>

        <div class="setup-step">
            <div class="step-num">2</div>
            <div>
                <div class="setup-label">Create task for Security Camera monitor</div>
                <div class="setup-sub">Action → Create Basic Task → name it anything → Trigger: Daily, repeat every <strong>1 minute</strong> → Action: Start a program.</div>
                <div class="setup-sub">Program/script:</div>
                <div class="cmd-block"><code id="secCmd"><?= htmlspecialchars($phpBin) ?></code><button class="cmd-copy" onclick="copy('secCmd')">Copy</button></div>
                <div class="setup-sub" style="margin-top:8px">Add arguments:</div>
                <div class="cmd-block"><code id="secArg"><?= htmlspecialchars($secArg) ?></code><button class="cmd-copy" onclick="copy('secArg')">Copy</button></div>
            </div>
        </div>

        <hr class="setup-sep">

        <div class="setup-step">
            <div class="step-num">3</div>
            <div>
                <div class="setup-label">Create task for Car Camera monitor</div>
                <div class="setup-sub">Repeat step 2 with a different task name. Add arguments:</div>
                <div class="cmd-block"><code id="carArg"><?= htmlspecialchars($carArg) ?></code><button class="cmd-copy" onclick="copy('carArg')">Copy</button></div>
                <div class="setup-note">Both tasks write to the same log files the web pages already use. No other config needed.</div>
            </div>
        </div>

        <div class="setup-step">
            <div class="step-num">4</div>
            <div>
                <div class="setup-label">Test it</div>
                <div class="setup-sub">Right-click each task → <strong>Run</strong>. Check the Offline Log pages to confirm entries appear. If it works, you no longer need this browser tab open.</div>
            </div>
        </div>
    </div>

</div>

<script>
function copy(id) {
    var text = document.getElementById(id).textContent;
    navigator.clipboard.writeText(text).then(function() {
        var btn = document.querySelector('[onclick="copy(\'' + id + '\')"]');
        var orig = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(function() { btn.textContent = orig; }, 1500);
    });
}
</script>
</body>
</html>
