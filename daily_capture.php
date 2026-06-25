<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('security_cam');

$config = loadCameras();
$recorders = $config['recorders'];

$_lsCfg         = __DIR__ . '/config/line_settings.json';
$_ls            = file_exists($_lsCfg) ? (json_decode(file_get_contents($_lsCfg), true) ?: []) : [];
$lineConfigured = !empty($_ls['enabled']) && !empty($_ls['channel_access_token']) && !empty($_ls['group_ids']);
$useTestGroup   = !empty($_ls['use_test_group']);

$activeRecs = [];
foreach ($recorders as $rec) {
    $enabled = array_filter($rec['cameras'] ?? [], function($c) { return !empty($c['enabled']); });
    if ($enabled) {
        $activeRecs[] = [
            'id'    => $rec['id'],
            'name'  => $rec['name'],
            'count' => count($enabled),
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Daily Snapshots — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
<style>
.page-inner        { max-width: 1200px; margin: 0 auto; padding: 24px 28px; }
.page-title        { font-size: 20px; font-weight: 600; margin: 0 0 4px; color: var(--text); }
.page-sub          { color: var(--text-dim); font-size: 13px; margin: 0 0 24px; }

.cap-controls      { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 14px; }

/* Recorder selection panel */
.car-sel-panel    { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: 12px 14px; margin-bottom: 14px; }
.car-sel-head     { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; }
.car-sel-title    { font-size: 12px; font-weight: 600; color: var(--text-dim); flex: 1; }
.car-sel-grid     { display: flex; flex-wrap: wrap; gap: 4px 10px; }
.car-sel-item     { display: flex; align-items: center; gap: 5px; cursor: pointer; padding: 3px 6px; border-radius: var(--radius); border: 1px solid transparent; transition: background .1s; white-space: nowrap; }
.car-sel-item:hover     { background: var(--bg3); border-color: var(--border); }
.car-sel-item input     { width: 13px; height: 13px; cursor: pointer; accent-color: var(--accent); flex-shrink: 0; }
.car-sel-item span      { font-size: 12px; color: var(--text); }

.cap-log           {
    background: var(--bg2); border: 1px solid var(--border);
    border-radius: var(--radius); padding: 10px 14px;
    font-family: var(--mono); font-size: 12px; line-height: 1.7;
    min-height: 44px; max-height: 160px; overflow-y: auto;
    color: var(--text-dim); margin-bottom: 28px;
}
.log-ok   { color: #00d878; }
.log-err  { color: var(--danger); }
.log-info { color: var(--text-dim); }


/* LINE preview panel */
.line-preview        { background: var(--bg2); border: 1px solid #06C755; border-radius: var(--radius-lg); padding: 16px 18px; margin-bottom: 24px; display: none; position: sticky; top: 8px; z-index: 50; box-shadow: 0 4px 24px rgba(0,0,0,.5); }
.line-preview.open   { display: block; }
.line-preview-label  { font-size: 11px; color: #06C755; text-transform: uppercase; letter-spacing: .07em; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
.line-preview-text   { width: 100%; background: var(--bg); border: 1px solid var(--border2); border-radius: var(--radius); padding: 10px 12px; color: var(--text); font-size: 14px; font-family: var(--font); resize: vertical; min-height: 64px; outline: none; line-height: 1.6; }
.line-preview-text:focus { border-color: #06C755; }
.line-preview-actions { display: flex; gap: 8px; align-items: center; margin-top: 10px; flex-wrap: wrap; }
.line-send-status     { font-size: 12px; color: var(--text-dim); }
.preview-img-grid     { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; max-height: 240px; overflow-y: auto; padding: 2px; }
.preview-img-grid img { height: 110px; width: auto; border-radius: 4px; border: 1px solid var(--border); cursor: zoom-in; object-fit: cover; flex-shrink: 0; }
.preview-img-label    { font-size: 11px; color: var(--text-dim); margin-top: 10px; margin-bottom: 4px; }
/* Lightbox */
#lb { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.9); z-index: 9999; align-items: center; justify-content: center; cursor: zoom-out; }
#lb.open { display: flex; }
#lb-img  { max-width: 95vw; max-height: 92vh; border-radius: 4px; box-shadow: 0 8px 48px #000; cursor: default; }
#lb-close { position: fixed; top: 18px; right: 22px; color: #ccc; font-size: 28px; cursor: pointer; line-height: 1; }
#lb-close:hover { color: #fff; }
</style>
</head>
<body class="dashboard-page">
<?php $mainTab = 'security'; $subTab = 'snapshots'; include __DIR__ . '/includes/app_nav.php'; ?>

<main class="dash-main" style="overflow-y: auto">
<div class="page-inner">

    <h1 class="page-title">Daily Snapshots</h1>
    <p class="page-sub">Capture all cameras in a recorder into one composite image stamped with the current date and time.</p>

    <!-- Recorder selection panel -->
    <div class="car-sel-panel">
        <div class="car-sel-head">
            <span class="car-sel-title">Select Recorders to Capture</span>
            <button class="btn btn-ghost btn-xs" onclick="selAll(true)">All</button>
            <button class="btn btn-ghost btn-xs" onclick="selAll(false)">None</button>
            <span id="selCount" style="font-size:11px;color:var(--text-dim)"></span>
        </div>
        <div class="car-sel-grid">
            <?php foreach ($activeRecs as $r): ?>
            <label class="car-sel-item">
                <input type="checkbox" class="rec-chk" value="<?= htmlspecialchars($r['id']) ?>" checked onchange="updateSelCount()">
                <span><?= htmlspecialchars($r['name']) ?> <span style="color:var(--text-muted);font-size:11px"><?= $r['count'] ?> cams</span></span>
            </label>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Action buttons -->
    <div class="cap-controls">
        <button class="btn btn-primary" id="captureBtn" onclick="captureSelected()">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="3"/></svg>
            <span id="capBtnLabel">Capture All Recorders</span>
        </button>
        <span id="progressLabel" style="font-size:12px;color:var(--text-dim);display:none"></span>
    </div>

    <!-- Log -->
    <div class="cap-log" id="capLog"><span class="log-info">Select a recorder and click Capture, or use Capture All.</span></div>

    <!-- LINE preview panel (shown after Capture All) -->
    <div class="line-preview" id="linePreview">
        <div class="line-preview-label">
            <svg width="14" height="14" viewBox="0 0 48 48" fill="none"><rect x="4" y="8" width="40" height="32" rx="6" fill="#06C755" fill-opacity=".2" stroke="#06C755" stroke-width="2"/><path d="M24 14c-8 0-14 4.5-14 10 0 4.5 3.5 8.4 8.6 9.8l-1.2 4.2 5-3.2C23.6 35 23.8 35 24 35c8 0 14-4.5 14-10S32 14 24 14z" fill="#06C755"/></svg>
            LINE Message Preview — edit if needed, then send
            <?php if ($useTestGroup): ?><span class="test-badge" style="margin-left:6px">TEST GROUP</span><?php endif; ?>
        </div>
        <textarea class="line-preview-text" id="linePreviewText" rows="3"></textarea>
        <div class="preview-img-label" id="previewImgLabel" style="display:none"></div>
        <div class="preview-img-grid"  id="previewImages"></div>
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



</div>
</main>

<!-- Lightbox -->
<div id="lb" onclick="closeLb()">
    <span id="lb-close" onclick="closeLb()">✕</span>
    <img id="lb-img" onclick="event.stopPropagation()" alt="">
</div>

<script>
function setLog(html) {
    document.getElementById('capLog').innerHTML = html;
}

function setBusy(busy, progress) {
    var btn   = document.getElementById('captureBtn');
    var label = document.getElementById('capBtnLabel');
    btn.disabled = busy;
    label.textContent = busy ? 'Capturing…' : capBtnText();
    var lbl = document.getElementById('progressLabel');
    lbl.style.display = (busy && progress) ? '' : 'none';
    lbl.textContent = progress || '';
}

function capBtnText() {
    var total = document.querySelectorAll('.rec-chk').length;
    var sel   = document.querySelectorAll('.rec-chk:checked').length;
    return sel === total ? 'Capture All Recorders' : 'Capture ' + sel + ' Recorder' + (sel !== 1 ? 's' : '');
}

function getSelectedRecs() {
    return Array.from(document.querySelectorAll('.rec-chk:checked')).map(function(el) { return el.value; });
}

function selAll(checked) {
    document.querySelectorAll('.rec-chk').forEach(function(el) { el.checked = checked; });
    updateSelCount();
}

function updateSelCount() {
    var total = document.querySelectorAll('.rec-chk').length;
    var sel   = document.querySelectorAll('.rec-chk:checked').length;
    document.getElementById('selCount').textContent = sel + ' / ' + total;
    document.getElementById('capBtnLabel').textContent = capBtnText();
}

function captureSelected() {
    var ids = getSelectedRecs();
    if (!ids.length) {
        setLog('<span class="log-err">✗ No recorders selected — check at least one.</span>');
        return;
    }
    runCaptures(ids);
}

var _allCaptureResults = [];
var _allSavedFiles     = [];

function runCaptures(ids) {
    setBusy(true, 'Starting…');
    setLog('<span class="log-info">Connecting to cameras…</span>');
    hideLinePreview();

    var lines = [];
    var done  = 0;
    _allCaptureResults = [];
    _allSavedFiles     = [];

    var chain = Promise.resolve();
    ids.forEach(function(id) {
        chain = chain.then(function() {
            setBusy(true, (done + 1) + ' / ' + ids.length + ' recorders');
            var fd = new FormData();
            fd.append('recorder_id', id);
            return fetch('capture.php', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    done++;
                    if (!d.ok) {
                        lines.push('<span class="log-err">✗ Error: ' + escHtml(d.error || 'Unknown') + '</span>');
                        return;
                    }
                    d.results.forEach(function(r) {
                        _allCaptureResults.push(r);
                        if (r.ok) {
                            _allSavedFiles.push(r.file);
                            var failNote = r.failed > 0 ? ' <span style="color:#ffaa44">(' + r.failed + ' offline)</span>' : '';
                            lines.push('<span class="log-ok">✓ ' + escHtml(r.recorder) + ': ' + r.captured + '/' + r.total + ' cameras captured</span>' + failNote + ' → <span style="color:var(--text-dim)">' + escHtml(r.file) + '</span>');
                        } else {
                            lines.push('<span class="log-err">✗ ' + escHtml(r.recorder) + ': ' + escHtml(r.error || 'failed') + '</span>');
                        }
                    });
                    setLog(lines.join('<br>'));
                })
                .catch(function() {
                    done++;
                    lines.push('<span class="log-err">✗ Request failed</span>');
                    setLog(lines.join('<br>'));
                });
        });
    });

    chain.then(function() {
        setBusy(false);
        var hadSuccess = lines.some(function(l) { return l.includes('log-ok'); });

        if (hadSuccess) {
            var summary = buildThaiSummary(_allCaptureResults);
            showLinePreview(summary);
            lines.push('<span class="log-info">Preview ready — edit if needed, then send to LINE.</span>');
            setLog(lines.join('<br>'));
        }
    });
}

// ── Thai summary builder ─────────────────────────────────────────────────────

function buildThaiSummary(results) {
    var now     = new Date();
    var beYY    = (now.getFullYear() + 543) % 100;
    var dateStr = now.getDate() + '-' + (now.getMonth() + 1) + '-' + beYY;

    var gwFailed  = [];
    var indFailed = [];

    results.forEach(function(r) {
        if (!r.ok) return;
        var name    = r.recorder;
        var recM    = name.match(/(\d+)$/);
        var recNum  = recM ? parseInt(recM[1], 10) : null;
        var cams    = r.failed_cameras || [];
        cams.forEach(function(camName) {
            var m = camName.match(/(\d+)\s*$/);
            if (!m || recNum === null) return;
            var camNum = parseInt(m[1], 10);
            var tag    = recNum + '/' + camNum;
            if (name.indexOf('GW') === 0) {
                if (gwFailed.indexOf(tag) < 0) gwFailed.push({ rec: recNum, cam: camNum, tag: tag });
            } else if (name.indexOf('IND') === 0) {
                if (indFailed.indexOf(tag) < 0) indFailed.push({ rec: recNum, cam: camNum, tag: tag });
            }
        });
    });

    gwFailed.sort(function(a, b) { return a.rec !== b.rec ? a.rec - b.rec : a.cam - b.cam; });
    indFailed.sort(function(a, b) { return a.rec !== b.rec ? a.rec - b.rec : a.cam - b.cam; });

    var gwTags  = gwFailed.map(function(x) { return x.tag; });
    var indTags = indFailed.map(function(x) { return x.tag; });

    var hasGW  = gwTags.length > 0;
    var hasIND = indTags.length > 0;

    // No issues anywhere
    if (!hasGW && !hasIND) {
        return dateStr + ' ที่แกรนวู้ดและอุตสาหกรรมติดครบครับ';
    }

    // Only GW has issues — IND is fine
    if (hasGW && !hasIND) {
        return dateStr + ' ที่อุตสาหกรรมติดครบครับ แกรนวู้ด ' + gwTags.join(' ') + ' มีปัญหารอดำเนินการซ่อมครับ';
    }

    // Only IND has issues — GW is fine
    if (!hasGW && hasIND) {
        return dateStr + ' ที่แกรนวู้ดติดครบครับ อุตสาหกรรม ' + indTags.join(' ') + ' มีปัญหารอดำเนินการซ่อมครับ';
    }

    // Both have issues
    return dateStr + ' ที่แกรนวู้ด ' + gwTags.join(' ') + ' อุตสาหกรรม ' + indTags.join(' ') + ' มีปัญหารอดำเนินการซ่อมครับ';
}

// ── LINE preview ─────────────────────────────────────────────────────────────

function showLinePreview(summary) {
    var panel = document.getElementById('linePreview');
    var ta    = document.getElementById('linePreviewText');
    if (!panel || !ta) return;
    ta.value = summary;
    document.getElementById('lineSendStatus').textContent = '';

    // Populate thumbnail strip
    var imgGrid  = document.getElementById('previewImages');
    var imgLabel = document.getElementById('previewImgLabel');
    imgGrid.innerHTML = '';
    if (_allSavedFiles.length > 0) {
        imgLabel.textContent = _allSavedFiles.length + ' snapshot' + (_allSavedFiles.length !== 1 ? 's' : '') + ' will be attached:';
        imgLabel.style.display = '';
        _allSavedFiles.forEach(function(file) {
            var img    = document.createElement('img');
            img.src    = file;
            img.title  = file.split('/').pop().replace('.jpg', '');
            img.onclick = function() { openLb(this.src); };
            imgGrid.appendChild(img);
        });
    } else {
        imgLabel.style.display = 'none';
    }

    panel.classList.add('open');
    var main = document.querySelector('.dash-main');
    if (main) main.scrollTop = 0;
}

function hideLinePreview() {
    var panel = document.getElementById('linePreview');
    if (panel) panel.classList.remove('open');
}

function sendToLineNow() {
    var summary = document.getElementById('linePreviewText').value.trim();
    if (!summary) return;

    var btn    = document.getElementById('lineSendBtn');
    var status = document.getElementById('lineSendStatus');
    btn.disabled       = true;
    status.textContent = 'Uploading images & sending…';
    status.style.color = 'var(--text-dim)';

    var fd = new FormData();
    fd.append('summary', summary);
    _allSavedFiles.forEach(function(f) { fd.append('files[]', f); });

    fetch('send_line_message.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            btn.disabled = false;
            if (d.ok) {
                status.textContent = '✓ ' + (d.message || 'Sent');
                status.style.color = '#00d878';
            } else {
                status.textContent = '✗ ' + (d.error || 'Failed');
                status.style.color = 'var(--danger)';
            }
        })
        .catch(function() {
            btn.disabled = false;
            status.textContent = '✗ Request failed';
            status.style.color = 'var(--danger)';
        });
}

function openLb(src) {
    document.getElementById('lb-img').src = src;
    document.getElementById('lb').classList.add('open');
}

function closeLb() {
    document.getElementById('lb').classList.remove('open');
    document.getElementById('lb-img').src = '';
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeLb();
});


// Init on load
updateSelCount();
</script>
</body>
</html>
