<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('car_cam');
$mainTab = 'car'; $subTab = 'overview';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Car Camera — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
</head>
<body class="dashboard-page">

<?php include __DIR__ . '/includes/app_nav.php'; ?>
<script src="assets/monitor.js"></script>

<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 20px;background:var(--bg2);border-bottom:1px solid var(--border);flex-shrink:0;gap:12px;flex-wrap:wrap">
    <span id="carSummary" style="font-size:12px;color:var(--text-dim)">Loading…</span>
    <div style="display:flex;align-items:center;gap:8px">
        <span id="carLastUpdate" style="font-size:11px;font-family:var(--mono);color:var(--text-muted)"></span>
        <button class="btn btn-outline btn-sm" onclick="boot()">↺ Refresh</button>
    </div>
</div>

<main class="dash-main" style="overflow-y:auto">
    <div id="carContent" style="padding:20px 24px">
        <div class="car-loading">Connecting…</div>
    </div>
</main>

<script>
var _timer = null;
var _cars  = [];

function boot() {
    fetch('car_cam_proxy.php?t=' + Date.now())
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (!d.ok) { showError(d.error || 'Failed'); return; }
            var prev = _cars;
            _cars = d.cars || [];

            if (prev.length) {
                _cars.forEach(function(car) {
                    var prevCar = prev.find(function(c){ return c.plate === car.plate; });
                    if (!prevCar) return;
                    car.channels.forEach(function(ch) {
                        var prevCh = prevCar.channels.find(function(c){ return c.ch === ch.ch; });
                        if (prevCh && ch.status === 'lost' && prevCh.status !== 'lost') {
                            if (typeof pushNotif === 'function') pushNotif('Camera Lost', 'ทะเบียน ' + car.plate + ' ' + ch.name + ' — No Signal');
                        }
                    });
                });
            }

            _cars.forEach(function(car) {
                if (!car.repair || !car.online) return;
                if (car.channels.some(function(ch){ return ch.status === 'lost'; })) return;
                car.repair = false;
                var fd = new FormData();
                fd.append('plate', car.plate);
                fd.append('action', 'clear');
                fetch('car_flag.php', { method: 'POST', body: fd });
                if (typeof pushNotif === 'function') pushNotif('GPS Restored', 'ทะเบียน ' + car.plate + ' กลับมาใช้งานได้ปกติแล้ว');
            });

            var online = _cars.filter(function(c){ return c.online; }).length;
            var faults = _cars.filter(function(c){
                return c.online && c.channels.some(function(ch){ return ch.status === 'lost'; });
            }).length;
            var summary = online + ' / ' + _cars.length + ' vehicles online';
            if (faults > 0) summary += ' · ' + faults + ' camera fault' + (faults > 1 ? 's' : '');
            document.getElementById('carSummary').textContent = summary;
            document.getElementById('carLastUpdate').textContent = 'updated ' + new Date().toLocaleTimeString();
            render(_cars);
        })
        .catch(function() { showError('Cannot reach car DVR proxy'); });
}

function render(cars) {
    if (!cars.length) { showError('No vehicles found'); return; }

    var html = '<div class="status-grid">';
    cars.forEach(function(car) {
        var hasLost      = car.online && car.channels.some(function(c){ return c.status === 'lost'; });
        var devLabel     = car.online
            ? (hasLost ? '<span style="color:var(--danger)">⚠ Cam Fault</span>'
                       : '<span style="color:var(--accent)">● Online</span>')
            : '<span style="color:var(--text-muted)">— Vehicle Off</span>';
        var repairColor  = car.repair ? '#f59e0b' : 'var(--text-muted)';
        var repairTitle  = car.repair ? 'Clear repair flag' : 'Mark as waiting GPS repair';
        html += '<div class="rec-header"' + (car.repair ? ' style="border-left:3px solid #f59e0b"' : '') + '>';
        html += '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0"><rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 5v3h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>';
        html += escHtml(car.plate);
        if (car.repair) html += ' <span style="font-size:10px;padding:2px 6px;background:rgba(245,158,11,.15);color:#f59e0b;border-radius:4px;font-family:var(--mono);flex-shrink:0">⚙ GPS Repair</span>';
        html += '<span class="rec-cam-count">' + car.channels.length + ' cam' + (car.channels.length !== 1 ? 's' : '') + '</span>';
        html += '<span style="margin-left:auto;font-size:11px;font-family:var(--mono)">' + devLabel + '</span>';
        html += '<button onclick="toggleRepair(this)" data-plate="' + escHtml(car.plate) + '" title="' + repairTitle + '" style="background:none;border:none;cursor:pointer;padding:2px 6px;font-size:13px;color:' + repairColor + ';flex-shrink:0;line-height:1">⚙</button>';
        html += '</div>';
        html += '<div class="status-cards-row">';
        car.channels.forEach(function(ch) {
            html += '<div class="status-card">';
            html += '  <div class="status-card-top">';
            html += '    <span class="cam-status ' + statusDot(ch.status) + '"></span>';
            html += '    <span class="status-card-name">' + escHtml(ch.name) + '</span>';
            html += '  </div>';
            html += '  <div class="status-card-since" style="font-size:11px">' + statusLabel(ch.status) + '</div>';
            html += '</div>';
        });
        html += '</div>';
    });
    html += '</div>';
    document.getElementById('carContent').innerHTML = html;
}

// ── Helpers ───────────────────────────────────────────────────────────────────

function statusDot(s) {
    if (s === 'recording') return 'online recording-dot';
    if (s === 'online')    return 'online';
    if (s === 'lost')      return 'offline';
    return 'parked-dot';
}

function statusLabel(s) {
    if (s === 'recording') return '<span style="color:var(--accent);font-weight:600">● REC</span>';
    if (s === 'online')    return '<span style="color:var(--accent)">● Online</span>';
    if (s === 'lost')      return '<span style="color:var(--danger)">⚠ No Signal</span>';
    return '<span style="color:var(--text-muted)">— Vehicle Off</span>';
}

function showError(msg) {
    document.getElementById('carContent').innerHTML =
        '<div class="car-error">'
        + '<svg width="48" height="48" viewBox="0 0 48 48" fill="none"><circle cx="24" cy="24" r="24" fill="#1a1a2e"/><path d="M12 18l6-4h12l6 4v12l-6 4H18l-6-4V18z" stroke="#333" stroke-width="2" fill="none"/><circle cx="24" cy="24" r="5" fill="#333"/></svg>'
        + '<h3>Cannot reach car DVR</h3>'
        + '<p>' + escHtml(msg) + '</p>'
        + '<button class="btn btn-outline btn-sm" onclick="boot()" style="margin-top:12px">Retry</button>'
        + '</div>';
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function toggleRepair(btn) {
    var plate = btn.getAttribute('data-plate');
    var car   = _cars.find(function(c){ return c.plate === plate; });
    if (!car) return;
    car.repair = !car.repair;
    render(_cars);
    var fd = new FormData();
    fd.append('plate', plate);
    fd.append('action', car.repair ? 'set' : 'clear');
    fetch('car_flag.php', { method: 'POST', body: fd });
}

// Auto-refresh every 30 seconds
function startRefresh() {
    if (_timer) clearInterval(_timer);
    _timer = setInterval(boot, 30000);
}

boot();
startRefresh();
</script>
</body>
</html>
