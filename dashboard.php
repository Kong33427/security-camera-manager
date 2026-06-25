<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$showSec = hasPermission('security_cam');
$showCar = hasPermission('car_cam');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
<style>
.dash-grid  { display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:20px; }

.dash-card  { background:var(--bg2); border:1px solid var(--border); border-left:4px solid var(--border2);
              border-radius:var(--radius-lg); padding:24px; cursor:pointer; overflow:hidden; position:relative;
              transition:border-color .2s, transform .15s, box-shadow .15s; display:block; text-decoration:none; color:inherit; }
.dash-card:hover  { transform:translateY(-2px); box-shadow:0 4px 24px rgba(0,0,0,.35); }
.dash-card.ok     { border-left-color:var(--accent); }
.dash-card.warn   { border-left-color:#f59e0b; }
.dash-card.fault  { border-left-color:var(--danger); }

.dash-card-bg  { position:absolute; right:-8px; bottom:-8px; opacity:.04; pointer-events:none; }
.dash-label    { font-size:11px; text-transform:uppercase; letter-spacing:.07em; color:var(--text-dim); margin-bottom:12px; }
.dash-count    { font-size:46px; font-weight:700; font-family:var(--mono); line-height:1; color:var(--text); }
.dash-detail   { font-size:13px; color:var(--text-dim); margin-top:6px; min-height:18px; }
.dash-footer   { display:flex; justify-content:space-between; align-items:center; margin-top:22px; padding-top:14px; border-top:1px solid var(--border); }
.dash-time     { font-size:11px; color:var(--text-muted); font-family:var(--mono); }
.dash-open     { font-size:12px; color:var(--accent); font-weight:500; }

.dash-dot      { display:inline-block; width:8px; height:8px; border-radius:50%; background:var(--text-muted); margin-right:6px; }
.dash-dot.live { background:var(--accent); box-shadow:0 0 6px var(--accent); animation:livepulse 2s infinite; }
@keyframes livepulse { 0%,100%{opacity:1} 50%{opacity:.4} }
</style>
</head>
<body class="dashboard-page">
<?php $mainTab = ''; $subTab = ''; include __DIR__ . '/includes/app_nav.php'; ?>
<script src="assets/monitor.js"></script>

<main class="dash-main" style="overflow-y:auto">
<div style="max-width:960px;margin:0 auto;padding:32px 24px">

    <div style="display:flex;align-items:center;gap:8px;margin-bottom:28px">
        <span class="dash-dot" id="runDot"></span>
        <div>
            <div style="font-size:20px;font-weight:600;color:var(--text)">System Overview</div>
            <div style="font-size:13px;color:var(--text-dim);margin-top:2px">Live status — updates every 30 seconds</div>
        </div>
    </div>

    <div class="dash-grid">

        <?php if ($showSec): ?>
        <a class="dash-card" id="secCard" href="liveview.php">
            <svg class="dash-card-bg" width="120" height="120" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            </svg>
            <div class="dash-label">Security Cameras</div>
            <div class="dash-count" id="secCount">—</div>
            <div class="dash-detail" id="secDetail">Connecting…</div>
            <div class="dash-footer">
                <span class="dash-time" id="secTime"></span>
                <span class="dash-open">Open Live View →</span>
            </div>
        </a>
        <?php endif; ?>

        <?php if ($showCar): ?>
        <a class="dash-card" id="carCard" href="car_camera.php">
            <svg class="dash-card-bg" width="120" height="120" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round">
                <rect x="1" y="3" width="15" height="13" rx="2"/>
                <path d="M16 8h4l3 5v3h-7V8z"/>
                <circle cx="5.5" cy="18.5" r="2.5"/>
                <circle cx="18.5" cy="18.5" r="2.5"/>
            </svg>
            <div class="dash-label">Car Cameras</div>
            <div class="dash-count" id="carCount">—</div>
            <div class="dash-detail" id="carDetail">Connecting…</div>
            <div class="dash-footer">
                <span class="dash-time" id="carTime"></span>
                <span class="dash-open">Open Overview →</span>
            </div>
        </a>
        <?php endif; ?>

    </div>
</div>
</main>

<script>
<?php if ($showSec): ?>
function pollSecurity() {
    fetch('check_status.php?t=' + Date.now())
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (!d.ok) return;
            var statuses = d.statuses || {};
            var total   = Object.keys(statuses).length;
            var offline = Object.values(statuses).filter(function(v){ return !v; }).length;
            document.getElementById('secCount').textContent  = (total - offline) + ' / ' + total;
            document.getElementById('secDetail').textContent = offline > 0
                ? offline + ' camera' + (offline > 1 ? 's' : '') + ' offline'
                : 'All cameras online';
            document.getElementById('secTime').textContent   = new Date().toLocaleTimeString();
            document.getElementById('secCard').className     = 'dash-card ' + (offline > 0 ? 'fault' : 'ok');
        })
        .catch(function() {
            document.getElementById('secDetail').textContent = 'Check failed';
            document.getElementById('secTime').textContent   = new Date().toLocaleTimeString();
        });
}
pollSecurity();
setInterval(pollSecurity, 30000);
<?php endif; ?>

<?php if ($showCar): ?>
var _prevCars = [];
function pollCar() {
    fetch('car_cam_proxy.php?t=' + Date.now())
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (!d.ok) return;
            var prev  = _prevCars;
            _prevCars = d.cars || [];

            if (prev.length && typeof pushNotif === 'function') {
                _prevCars.forEach(function(car) {
                    var prevCar = prev.find(function(c){ return c.plate === car.plate; });
                    if (!prevCar) return;
                    car.channels.forEach(function(ch) {
                        var prevCh = prevCar.channels.find(function(c){ return c.ch === ch.ch; });
                        if (!prevCh) return;
                        if (ch.status === 'lost' && prevCh.status !== 'lost')
                            pushNotif('Camera Lost', 'ทะเบียน ' + car.plate + ' ' + ch.name + ' — No Signal');
                        if (ch.status !== 'lost' && prevCh.status === 'lost' && car.online)
                            pushNotif('GPS Restored', 'ทะเบียน ' + car.plate + ' กลับมาใช้งานได้ปกติแล้ว');
                    });
                });
            }

            var total  = _prevCars.length;
            var online = _prevCars.filter(function(c){ return c.online; }).length;
            var faults = _prevCars.filter(function(c){
                return c.online && c.channels.some(function(ch){ return ch.status === 'lost'; });
            }).length;
            document.getElementById('carCount').textContent  = online + ' / ' + total;
            document.getElementById('carDetail').textContent = faults > 0
                ? faults + ' camera fault' + (faults > 1 ? 's' : '')
                : (online < total ? (total - online) + ' vehicle' + (total - online > 1 ? 's' : '') + ' off' : 'All vehicles online');
            document.getElementById('carTime').textContent   = new Date().toLocaleTimeString();
            document.getElementById('carCard').className     = 'dash-card ' + (faults > 0 ? 'fault' : (online < total ? 'warn' : 'ok'));
        })
        .catch(function() {
            document.getElementById('carDetail').textContent = 'Check failed';
            document.getElementById('carTime').textContent   = new Date().toLocaleTimeString();
        });
}
pollCar();
setInterval(pollCar, 30000);
<?php endif; ?>

document.getElementById('runDot').className = 'dash-dot live';
</script>
</body>
</html>
