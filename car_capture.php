<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('car_cam');

$mainTab = 'car'; $subTab = 'car-snapshots';

$_lsCfg         = __DIR__ . '/config/car_line_settings.json';
$_ls            = file_exists($_lsCfg) ? (json_decode(file_get_contents($_lsCfg), true) ?: []) : [];
$lineConfigured = !empty($_ls['enabled']) && !empty($_ls['channel_access_token']) && !empty($_ls['group_ids']);
$useTestGroup   = !empty($_ls['use_test_group']);

$carPlates = ['1ฒท-5994','2ฒง-6109','2ฒน-8625','2ฒฌ-9096',
              '3ฒฆ-8568','81-7892','81-8841','81-9140',
              '81-9298','82-3312','82-3939','82-4625','88-5987',
              '88-8100','89-1116','นข-1723','ฒภ-1735'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Car Camera Snapshots — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
<script src="https://cdn.jsdelivr.net/npm/hls.js@1"></script>
<style>
.page-inner        { max-width: 1200px; margin: 0 auto; padding: 24px 28px; }
.page-title        { font-size: 20px; font-weight: 600; margin: 0 0 4px; color: var(--text); }
.page-sub          { color: var(--text-dim); font-size: 13px; margin: 0 0 24px; }

.cap-controls      { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 14px; }
.cap-log           {
    background: var(--bg2); border: 1px solid var(--border);
    border-radius: var(--radius); padding: 10px 14px;
    font-family: var(--mono); font-size: 12px; line-height: 1.7;
    min-height: 44px; max-height: 120px; overflow-y: auto;
    color: var(--text-dim); margin-bottom: 28px;
}
.log-ok   { color: #00d878; }
.log-err  { color: var(--danger); }
.log-info { color: var(--text-dim); }

/* LINE preview panel */
.line-preview        { background: var(--bg2); border: 1px solid #06C755; border-radius: var(--radius-lg); padding: 16px 18px; margin-bottom: 24px; display: none; position: sticky; top: 8px; z-index: 50; box-shadow: 0 4px 24px rgba(0,0,0,.5); }
.line-preview.open   { display: block; }
.line-preview-label  { font-size: 11px; color: #06C755; text-transform: uppercase; letter-spacing: .07em; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
.line-preview-text   { width: 100%; background: var(--bg); border: 1px solid var(--border2); border-radius: var(--radius); padding: 10px 12px; color: var(--text); font-size: 14px; font-family: var(--font); resize: vertical; min-height: 80px; outline: none; line-height: 1.6; }
.line-preview-text:focus { border-color: #06C755; }
.line-preview-actions { display: flex; gap: 8px; align-items: center; margin-top: 10px; flex-wrap: wrap; }
.line-send-status     { font-size: 12px; color: var(--text-dim); }
.preview-img-label    { font-size: 11px; color: var(--text-dim); margin-top: 10px; margin-bottom: 4px; }
.preview-img-grid     { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; max-height: 240px; overflow-y: auto; padding: 2px; }
.preview-img-wrap     { position: relative; flex-shrink: 0; }
.preview-img-wrap img { height: 110px; width: auto; border-radius: 4px; border: 1px solid var(--border); cursor: zoom-in; object-fit: cover; display: block; transition: opacity .15s; }
.preview-img-wrap.loading img { opacity: .35; }
.preview-redo         { position: absolute; top: 4px; right: 4px; background: rgba(0,0,0,.68); color: #fff; border: none; border-radius: 3px; padding: 2px 7px; font-size: 11px; cursor: pointer; opacity: 0; transition: opacity .15s; white-space: nowrap; }
.preview-img-wrap:hover .preview-redo { opacity: 1; }
.preview-redo:disabled { cursor: default; }
.preview-img-wrap.loading .preview-redo { display: none; }
.preview-img-wrap.cap-failed img       { border-color: var(--danger); cursor: default; }
.preview-img-wrap.cap-failed .preview-redo { opacity: 1; background: var(--danger); color: #fff; }
.preview-ignore       { position: absolute; top: 4px; left: 4px; background: rgba(0,0,0,.68); color: #fff; border: none; border-radius: 3px; padding: 2px 7px; font-size: 11px; cursor: pointer; opacity: 0; transition: opacity .15s; white-space: nowrap; }
.preview-img-wrap:hover .preview-ignore { opacity: 1; }
.preview-img-wrap.cap-failed .preview-ignore { opacity: 1; background: rgba(0,140,80,.85); }
.preview-img-wrap.loading .preview-ignore { display: none; }
.preview-img-caption  { position: absolute; left: 0; right: 0; bottom: 0; background: linear-gradient(transparent, rgba(0,0,0,.8)); color: #fff; font-size: 10px; font-family: var(--mono); padding: 10px 5px 3px; border-radius: 0 0 4px 4px; text-align: center; pointer-events: none; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* Channel was already flagged "signal lost" by the DVR before capture was even
   attempted — amber, not red, so it reads as a different, known category rather
   than a fresh capture failure. Comes after .cap-failed so it wins when both apply. */
.preview-img-wrap.cap-lost img              { border-color: #e8a020; }
.preview-img-wrap.cap-lost .preview-redo    { opacity: 1; background: #e8a020; color: #000; }
.preview-img-wrap.cap-lost .preview-img-caption { color: #e8a020; }


/* Car selection panel */
.car-sel-panel    { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: 12px 14px; margin-bottom: 14px; }
.car-sel-head     { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; }
.car-sel-title    { font-size: 12px; font-weight: 600; color: var(--text-dim); flex: 1; }
.car-sel-grid     { display: flex; flex-wrap: wrap; gap: 4px 10px; }
.car-sel-item     { display: flex; align-items: center; gap: 5px; cursor: pointer; padding: 3px 6px; border-radius: var(--radius); border: 1px solid transparent; transition: background .1s; white-space: nowrap; }
.car-sel-item:hover     { background: var(--bg3); border-color: var(--border); }
.car-sel-item input     { width: 13px; height: 13px; cursor: pointer; accent-color: var(--accent); flex-shrink: 0; }
.car-sel-item span      { font-size: 12px; color: var(--text); font-family: var(--mono); }
.car-sel-item.offline span { color: var(--text-muted); }

/* Lightbox */
#lb { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.9); z-index: 9999; align-items: center; justify-content: center; cursor: zoom-out; }
#lb.open { display: flex; }
#lb-img  { max-width: 95vw; max-height: 92vh; border-radius: 4px; box-shadow: 0 8px 48px #000; cursor: default; }
#lb-close { position: fixed; top: 18px; right: 22px; color: #ccc; font-size: 28px; cursor: pointer; line-height: 1; }
#lb-close:hover { color: #fff; }
</style>
</head>
<body class="dashboard-page">
<?php include __DIR__ . '/includes/app_nav.php'; ?>

<main class="dash-main" style="overflow-y: auto">
<div class="page-inner">

    <h1 class="page-title">Car Camera Snapshots</h1>
    <p class="page-sub">ถ่ายภาพกล้องจากรถที่ออนไลน์ทั้งหมด ไม่รวมรถที่ปิดเครื่อง</p>

    <!-- Car selection panel -->
    <div class="car-sel-panel">
        <div class="car-sel-head">
            <span class="car-sel-title">เลือกรถที่ต้องการถ่ายภาพ</span>
            <button class="btn btn-ghost btn-xs" onclick="selAll(true)">All</button>
            <button class="btn btn-ghost btn-xs" onclick="selAll(false)">None</button>
            <span id="selCount" style="font-size:11px;color:var(--text-dim)"></span>
        </div>
        <div class="car-sel-grid">
            <?php foreach ($carPlates as $p): ?>
            <label class="car-sel-item">
                <input type="checkbox" class="car-chk" value="<?= htmlspecialchars($p) ?>" checked onchange="updateSelCount()">
                <span><?= htmlspecialchars($p) ?></span>
            </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="cap-controls">
        <button class="btn btn-primary" id="captureBtn" onclick="capture()">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="3"/></svg>
            <span id="capBtnLabel">ถ่ายภาพทุกคัน</span>
        </button>
    </div>

    <div class="cap-log" id="capLog"><span class="log-info">กดปุ่มเพื่อถ่ายภาพกล้องติดรถทั้งหมด</span></div>

    <!-- LINE preview panel (shown after capture) -->
    <div class="line-preview" id="linePreview">
        <div class="line-preview-label">
            <svg width="14" height="14" viewBox="0 0 48 48" fill="none"><rect x="4" y="8" width="40" height="32" rx="6" fill="#06C755" fill-opacity=".2" stroke="#06C755" stroke-width="2"/><path d="M24 14c-8 0-14 4.5-14 10 0 4.5 3.5 8.4 8.6 9.8l-1.2 4.2 5-3.2C23.6 35 23.8 35 24 35c8 0 14-4.5 14-10S32 14 24 14z" fill="#06C755"/></svg>
            LINE Message Preview — แก้ไขข้อความได้ก่อนส่ง
            <?php if ($useTestGroup): ?><span class="test-badge" style="margin-left:6px">TEST GROUP</span><?php endif; ?>
        </div>
        <textarea class="line-preview-text" id="linePreviewText" rows="4"></textarea>
        <div class="preview-img-label" id="previewImgLabel" style="display:none"></div>
        <div class="preview-img-grid" id="previewImages"></div>
        <div class="line-preview-actions">
            <?php if ($lineConfigured): ?>
            <button class="btn btn-primary btn-sm" id="lineSendBtn" onclick="sendToLineNow()">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                Send to LINE
            </button>
            <?php else: ?>
            <span style="font-size:12px;color:var(--text-muted)">Configure LINE settings in Admin → LINE.</span>
            <?php endif; ?>
            <span class="line-send-status" id="lineSendStatus"></span>
        </div>
    </div>

    <!-- LINE settings panel -->

</div>
</main>

<!-- Lightbox -->
<div id="lb" onclick="closeLb()">
    <span id="lb-close" onclick="closeLb()">✕</span>
    <img id="lb-img" onclick="event.stopPropagation()" alt="">
    <div id="lb-caption" style="position:fixed;bottom:22px;left:0;right:0;text-align:center;color:#fff;font-size:13px;font-family:var(--mono)"></div>
</div>

<script>
var _reportFiles    = [];
var _captureFiles   = [];
var _captureTargets = [];
var _jsession       = null;
var _lastCars       = [];
var _textDirty      = false;
var _ignoredSet     = {}; // idx -> true — failed shots marked "camera genuinely unreachable", excluded from report + grid
var BLACK_PLACEHOLDER = "data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='640' height='480'%3E%3Crect width='100%25' height='100%25' fill='%23000'/%3E%3C/svg%3E";

// ── Capture ───────────────────────────────────────────────────────────────────

function capture() {
    var selectedPlates = getSelectedPlates();
    if (!selectedPlates.size) {
        setLog('<span class="log-err">✗ ไม่ได้เลือกรถ — เลือกอย่างน้อย 1 คัน</span>');
        return;
    }

    setBusy(true);
    _captureFiles   = [];
    _captureTargets = [];
    _jsession       = null;
    _ignoredSet     = {};
    setLog('<span class="log-info">กำลังตรวจสถานะกล้อง…</span>');
    hidePreview();

    var cars = [];

    fetch('car_cam_proxy.php?t=' + Date.now())
        .then(safeJson.bind(null, 'car_cam_proxy'))
        .then(function(d) {
            if (!d.ok) {
                setLog('<span class="log-err">✗ ไม่สามารถเชื่อมต่อ DVR: ' + escHtml(d.error || '') + '</span>');
                setBusy(false);
                return Promise.reject('done');
            }
            cars = (d.cars || []).filter(function(c) { return selectedPlates.has(c.plate); });
            var onlineCars = cars.filter(function(c) { return c.online; });
            if (!onlineCars.length) {
                setLog('<span class="log-info">ไม่มีรถที่เลือกออนไลน์ขณะนี้</span>');
                _lastCars = cars;
                showPreview(buildReport(cars, []), []);
                setBusy(false);
                return Promise.reject('done');
            }
            var devIds = onlineCars.map(function(c) { return c.devIdno; }).join(',');
            setLog('<span class="log-info">ออนไลน์ ' + onlineCars.length + ' / ' + cars.length + ' คัน (เลือก ' + selectedPlates.size + ') — กำลัง init HLS session…</span>');
            return fetch('car_hls_proxy.php?type=init&devIds=' + encodeURIComponent(devIds) + '&t=' + Date.now());
        })
        .then(safeJson.bind(null, 'car_hls_proxy'))
        .then(function(init) {
            if (!init.ok) {
                setLog('<span class="log-err">✗ HLS init ล้มเหลว</span>');
                setBusy(false);
                return Promise.reject('done');
            }
            _jsession = init.jsession;
            var targets = [];
            cars.filter(function(c) { return c.online; }).forEach(function(car) {
                car.channels.forEach(function(ch) {
                    // Channels the DVR already reports as signal-lost are still attempted
                    // (the bit can be stale, or the DVR may recover mid-capture) — the
                    // resulting tile just gets tagged visually so it isn't confused with
                    // a plain capture failure.
                    targets.push({ car: car, ch: ch });
                });
            });
            setLog('<span class="log-info">กำลังถ่ายภาพ 0 / ' + targets.length + ' ช่อง…</span>');
            return captureParallel(targets, init.jsession);
        })
        .then(function(stillFailed) {
            (stillFailed || []).forEach(function(t) {
                _captureFiles.push(null);
                _captureTargets.push({ car: t.car, ch: t.ch });
            });
            var files = _captureFiles;
            var okCount = files.filter(function(f) { return f; }).length;
            setLog(okCount > 0
                ? '<span class="log-ok">✓ ถ่ายภาพได้ ' + okCount + ' / ' + files.length + ' รูป</span>' + (stillFailed.length ? ' <span class="log-err">(' + stillFailed.length + ' ล้มเหลว — กด Retry ที่รูปสีดำ)</span>' : '')
                : '<span class="log-info">ไม่สามารถถ่ายภาพได้ — ส่งรายงานข้อความอย่างเดียวได้</span>');
            _lastCars = cars;
            showPreview(buildReport(cars, stillFailed), files);
            setBusy(false);
        })
        .catch(function(e) {
            if (e !== 'done') {
                var msg = (e && e.message) ? e.message : String(e);
                setLog('<span class="log-err">✗ เกิดข้อผิดพลาด: ' + escHtml(msg) + '</span>');
                setBusy(false);
            }
        });
}

function captureParallel(targets, jsession) {
    if (!targets.length) return Promise.resolve([]);
    var grandTotal = targets.length;

    return captureRound(targets, jsession, grandTotal, 0).then(function(failed) {
        if (!failed.length) return [];
        setLog('<span class="log-info">Retry ' + failed.length + ' ช่องที่ไม่สำเร็จ…</span>');
        return new Promise(function(r) { setTimeout(r, 3000); }).then(function() {
            return captureRound(failed, jsession, grandTotal, grandTotal - failed.length);
        });
    });
}

function captureRound(targets, jsession, grandTotal, doneOffset) {
    var total     = targets.length;
    var completed = 0;
    var idx       = 0;
    var CONCURRENT = 8;
    var failed    = [];

    return new Promise(function(resolve) {
        if (!total) { resolve([]); return; }

        function next() {
            while (idx < total) {
                (function(t) {
                    captureChannel(t.car, t.ch, jsession).then(function(file) {
                        if (file) { _captureFiles.push(file); _captureTargets.push({car: t.car, ch: t.ch}); }
                        else failed.push(t);
                        completed++;
                        setLog('<span class="log-info">ถ่ายภาพแล้ว ' + (doneOffset + completed) + ' / ' + grandTotal + ' ช่อง…</span>');
                        if (completed === total) resolve(failed);
                        else next();
                    });
                })(targets[idx++]);
                if (idx - completed >= CONCURRENT) return;
            }
        }
        next();
    });
}

function captureChannel(car, ch, jsession) {
    return new Promise(function(resolve) {
        var chIdx   = ch.ch - 1;
        var m3u8Url = 'car_hls_proxy.php?type=m3u8'
            + '&devIdno=' + encodeURIComponent(car.devIdno)
            + '&ch='      + chIdx
            + '&stream=1'
            + '&jsession=' + encodeURIComponent(jsession);

        var video = document.createElement('video');
        video.muted      = true;
        video.playsInline = true;
        video.style.cssText = 'position:absolute;left:-9999px;top:-9999px;width:320px;height:240px;';
        document.body.appendChild(video);

        var done  = false;
        var hls   = null;
        var timer = null;

        function cleanup(file) {
            if (done) return;
            done = true;
            clearTimeout(timer);
            try { if (hls) hls.destroy(); } catch(e) {}
            try { video.pause(); video.remove(); } catch(e) {}
            resolve(file);
        }

        timer = setTimeout(function() { cleanup(null); }, 60000);

        if (typeof Hls !== 'undefined' && Hls.isSupported()) {
            hls = new Hls({ enableWorker: false });
            hls.loadSource(m3u8Url);
            hls.attachMedia(video);
            hls.on(Hls.Events.ERROR, function(ev, data) { if (data.fatal) cleanup(null); });
        } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = m3u8Url;
        } else {
            cleanup(null);
            return;
        }

        video.addEventListener('playing', function onPlaying() {
            video.removeEventListener('playing', onPlaying);
            var attempts = 0;
            function tryCapture() {
                if (done) return;
                attempts++;
                try {
                    var canvas = document.createElement('canvas');
                    var maxW = 640, vw = video.videoWidth || maxW, vh = video.videoHeight || 480;
                    var scale = vw > maxW ? maxW / vw : 1;
                    canvas.width  = Math.round(vw * scale);
                    canvas.height = Math.round(vh * scale);
                    var ctx = canvas.getContext('2d');
                    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                    if (attempts < 8 && isGreenOrBlank(ctx, canvas.width, canvas.height)) {
                        setTimeout(tryCapture, 1500);
                        return;
                    }

                    var dataUrl = canvas.toDataURL('image/jpeg', 0.70);
                    var fd = new FormData();
                    fd.append('plate', car.plate);
                    fd.append('ch',    ch.ch);
                    fd.append('data',  dataUrl);
                    fetch('car_cam_upload.php', { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(res) { cleanup(res.ok ? res.file : null); })
                        .catch(function()   { cleanup(null); });
                } catch(e) { cleanup(null); }
            }
            setTimeout(tryCapture, 2500);
        });

        video.play().catch(function() {});
    });
}

function setBusy(busy) {
    var btn   = document.getElementById('captureBtn');
    var label = document.getElementById('capBtnLabel');
    btn.disabled  = busy;
    label.textContent = busy ? 'กำลังถ่ายภาพ…' : capBtnText();
}

function capBtnText() {
    var total = document.querySelectorAll('.car-chk').length;
    var sel   = document.querySelectorAll('.car-chk:checked').length;
    return sel === total ? 'ถ่ายภาพทุกคัน' : 'ถ่ายภาพ ' + sel + ' คัน';
}

function getSelectedPlates() {
    var set = new Set();
    document.querySelectorAll('.car-chk:checked').forEach(function(el) { set.add(el.value); });
    return set;
}

function selAll(checked) {
    document.querySelectorAll('.car-chk').forEach(function(el) { el.checked = checked; });
    updateSelCount();
}

function updateSelCount() {
    var total = document.querySelectorAll('.car-chk').length;
    var sel   = document.querySelectorAll('.car-chk:checked').length;
    document.getElementById('selCount').textContent = sel + ' / ' + total + ' คัน';
    document.getElementById('capBtnLabel').textContent = capBtnText();
}

function setLog(html) { document.getElementById('capLog').innerHTML = html; }

// ── Report text ───────────────────────────────────────────────────────────────

function buildReport(cars, failedTargets) {
    var now   = new Date();
    var stamp = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate())
              + ' ' + pad(now.getHours()) + ':' + pad(now.getMinutes());
    var lines = ['รายงานเช็คกล้องติดรถ', stamp, ''];

    var failMap = {};
    (failedTargets || []).forEach(function(t) {
        if (t.ch.status === 'lost') return; // already counted under เสียรอตรวจเช็ค below — don't double-report
        if (!failMap[t.car.plate]) failMap[t.car.plate] = [];
        failMap[t.car.plate].push(t.ch.name);
    });

    var n = 1;
    cars.forEach(function(car) {
        var lostChs = car.online
            ? car.channels.filter(function(ch) { return ch.status === 'lost'; }).map(function(ch) { return ch.name; })
            : [];
        var failChs = failMap[car.plate] || [];

        var parts = [];
        if (lostChs.length) parts.push('เสียรอตรวจเช็ค (' + lostChs.join(', ') + ')');
        if (failChs.length) parts.push('ถ่ายภาพไม่ได้ (' + failChs.join(', ') + ')');

        var statusTh = parts.length ? parts.join(' / ') : 'ปกติ';
        lines.push(n + '. ทะเบียน ' + car.plate + ': ' + statusTh);
        n++;
    });
    return lines.join('\n');
}

// ── LINE preview ──────────────────────────────────────────────────────────────

function showPreview(text, files) {
    document.getElementById('linePreviewText').value = text;
    _textDirty    = false;
    _captureFiles = files;
    _reportFiles  = files;

    var imgGrid = document.getElementById('previewImages');
    imgGrid.innerHTML = '';
    files.forEach(function(f, idx) {
        var wrap = document.createElement('div');
        wrap.className = 'preview-img-wrap';
        wrap.dataset.idx = idx;

        var t      = _captureTargets[idx];
        var isLost = !!(t && t.ch && t.ch.status === 'lost');
        var caption = t ? (t.car.plate + ' · ' + t.ch.name + (isLost ? ' · สัญญาณขาด' : '')) : '';

        if (isLost) wrap.classList.add('cap-lost');

        var img = document.createElement('img');
        if (f) {
            img.src = f + '?t=' + Date.now();
            img.onclick = function() { openLb(this.src, caption); };
        } else {
            img.src = BLACK_PLACEHOLDER;
            wrap.classList.add('cap-failed');
        }

        var redo = document.createElement('button');
        redo.className = 'preview-redo';
        redo.title = t ? t.car.plate + ' ' + t.ch.name : 'Re-capture';
        redo.textContent = f ? '↺ Redo' : '↺ Retry';
        redo.onclick = function(e) { e.stopPropagation(); redoImage(idx); };

        wrap.appendChild(img);
        if (!f) wrap.appendChild(makeIgnoreBtn(idx));
        if (t) {
            var captionEl = document.createElement('div');
            captionEl.className = 'preview-img-caption';
            captionEl.textContent = caption;
            wrap.appendChild(captionEl);
        }
        wrap.appendChild(redo);
        imgGrid.appendChild(wrap);
    });

    updateImgLabel();

    document.getElementById('linePreview').classList.add('open');
    document.getElementById('lineSendStatus').textContent = '';
}

function hidePreview() {
    document.getElementById('linePreview').classList.remove('open');
}

// Failed-shot-only button: marks the channel a false positive (camera genuinely
// unreachable, not a real recording problem) — drops it from the grid and stops
// it counting toward the report text's "ถ่ายภาพไม่ได้" list.
function makeIgnoreBtn(idx) {
    var btn = document.createElement('button');
    btn.className = 'preview-ignore';
    btn.title = 'กล้องนี้เข้าถึงไม่ได้จริง — ไม่นับเป็นปัญหาและไม่แสดงในรายการ';
    btn.textContent = '🚫 Ignore';
    btn.onclick = function(e) { e.stopPropagation(); ignoreImage(idx); };
    return btn;
}

function ignoreImage(idx) {
    _ignoredSet[idx] = true;
    var wrap = document.querySelector('.preview-img-wrap[data-idx="' + idx + '"]');
    if (wrap) wrap.remove();
    updateImgLabel();
    refreshReportText();
}

function updateImgLabel() {
    var imgLabel = document.getElementById('previewImgLabel');
    var remaining = 0, failCount = 0;
    for (var i = 0; i < _captureFiles.length; i++) {
        if (_ignoredSet[i]) continue;
        remaining++;
        if (!_captureFiles[i]) failCount++;
    }
    if (remaining > 0) {
        imgLabel.style.display = '';
        imgLabel.textContent   = remaining + ' รูปภาพ' + (failCount ? ' (' + failCount + ' ล้มเหลว)' : '');
    } else {
        imgLabel.style.display = 'none';
    }
}

function redoImage(idx) {
    var target = _captureTargets[idx];
    if (!target || !_jsession) return;

    var wrap = document.querySelector('.preview-img-wrap[data-idx="' + idx + '"]');
    if (!wrap) return;
    var img     = wrap.querySelector('img');
    var redo    = wrap.querySelector('.preview-redo');
    var caption = target.car.plate + ' · ' + target.ch.name + (target.ch.status === 'lost' ? ' · สัญญาณขาด' : '');

    wrap.classList.add('loading');
    redo.disabled    = true;
    redo.textContent = '…';

    captureChannel(target.car, target.ch, _jsession).then(function(file) {
        wrap.classList.remove('loading');
        redo.disabled    = false;
        var ignoreBtn = wrap.querySelector('.preview-ignore');
        if (file) {
            _captureFiles[idx] = file;
            _reportFiles[idx]  = file;
            img.src = file + '?t=' + Date.now();
            img.onclick = function() { openLb(this.src, caption); };
            wrap.classList.remove('cap-failed');
            redo.textContent = '↺ Redo';
            if (ignoreBtn) ignoreBtn.remove();
        } else {
            _captureFiles[idx] = null;
            _reportFiles[idx]  = null;
            img.src = BLACK_PLACEHOLDER;
            img.onclick = null;
            wrap.classList.add('cap-failed');
            redo.textContent = '↺ Retry';
            if (!ignoreBtn) wrap.appendChild(makeIgnoreBtn(idx));
        }
        updateImgLabel();
        refreshReportText();
    });
}

function refreshReportText() {
    if (_textDirty) return;
    var stillFailing = [];
    for (var i = 0; i < _captureFiles.length; i++) {
        if (!_captureFiles[i] && _captureTargets[i] && !_ignoredSet[i]) stillFailing.push(_captureTargets[i]);
    }
    document.getElementById('linePreviewText').value = buildReport(_lastCars, stillFailing);
    _textDirty = false;
}

function sendToLineNow() {
    var text = document.getElementById('linePreviewText').value.trim();
    var btn  = document.getElementById('lineSendBtn');
    var stat = document.getElementById('lineSendStatus');
    btn.disabled    = true;
    btn.textContent = 'Sending…';
    stat.textContent = '';

    var fd = new FormData();
    fd.append('config_type', 'car');
    fd.append('summary', text);
    _reportFiles.forEach(function(f) { if (f) fd.append('files[]', f); });

    fetch('send_line_message.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            stat.textContent = d.ok ? '✓ ' + (d.message || 'Sent') : '✗ ' + (d.error || 'Failed');
            stat.style.color = d.ok ? 'var(--accent)' : 'var(--danger)';
        })
        .catch(function() {
            stat.textContent = '✗ Request failed';
            stat.style.color = 'var(--danger)';
        })
        .finally(function() {
            btn.disabled    = false;
            btn.textContent = 'Send to LINE';
        });
}


// ── Lightbox ──────────────────────────────────────────────────────────────────

function openLb(src, caption) {
    document.getElementById('lb-img').src = src;
    document.getElementById('lb-caption').textContent = caption || '';
    document.getElementById('lb').classList.add('open');
}
function closeLb() { document.getElementById('lb').classList.remove('open'); }
document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeLb(); });

// ── Helpers ───────────────────────────────────────────────────────────────────

function isGreenOrBlank(ctx, w, h) {
    var pts = [.25, .5, .75];
    var greenCount = 0, darkCount = 0;
    for (var yi = 0; yi < pts.length; yi++) {
        for (var xi = 0; xi < pts.length; xi++) {
            var d = ctx.getImageData(Math.floor(pts[xi] * w), Math.floor(pts[yi] * h), 1, 1).data;
            var r = d[0], g = d[1], b = d[2];
            if (g > 80 && g > r * 1.8 && g > b * 1.8) greenCount++;
            if (r < 15 && g < 15 && b < 15) darkCount++;
        }
    }
    return greenCount >= 5 || darkCount >= 8;
}

function safeJson(label, r) {
    return r.text().then(function(text) {
        try {
            return JSON.parse(text);
        } catch(e) {
            var preview = text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().substring(0, 200);
            throw new Error((label || 'fetch') + ': ' + preview);
        }
    });
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function pad(n) { return n < 10 ? '0' + n : '' + n; }

// Init selection count on load
updateSelCount();
document.getElementById('linePreviewText').addEventListener('input', function() { _textDirty = true; });
</script>
</body>
</html>
