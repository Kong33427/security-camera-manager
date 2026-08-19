<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('car_cam');
$mainTab = 'car'; $subTab = 'rec-health';

$plates = [
    '1ฒท-5994','2ฒง-6109','2ฒน-8625','2ฒฌ-9096','3ฒฆ-8568',
    '81-7892','81-8841','81-9140','81-9298',
    '82-3312','82-3939','82-4625','88-5987','88-8100','89-1116',
    'นข-1723','ฒภ-1735',
];
sort($plates);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Recording History — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
<style>
.rh-toolbar{display:flex;align-items:center;gap:10px;padding:12px 20px;background:var(--bg2);border-bottom:1px solid var(--border);flex-shrink:0;flex-wrap:wrap}
.rh-toolbar label{font-size:12px;color:var(--text-dim);display:flex;align-items:center;gap:6px}
.rh-toolbar select{background:var(--bg);border:1px solid var(--border);color:var(--text);padding:5px 8px;border-radius:4px;font-size:12px;font-family:var(--mono)}

/* ── Calendar grid ── */
.rh-wrap{padding:20px 24px;overflow-x:auto}
.rh-title{font-size:13px;font-weight:600;margin-bottom:14px;color:var(--text)}

.rh-table{border-collapse:collapse;min-width:100%}
.rh-table th{text-align:center;font-size:11px;color:var(--text-muted);font-weight:500;padding:6px 8px;border-bottom:1px solid var(--border);white-space:nowrap}
.rh-table th.ch-head{text-align:left;padding-left:0;width:48px;color:var(--text-dim)}
.rh-table td{text-align:center;padding:5px 6px;border-bottom:1px solid rgba(255,255,255,.04)}
.rh-table td.ch-label{text-align:left;font-family:var(--mono);font-size:12px;color:var(--text-dim);padding-left:0;padding-right:12px;white-space:nowrap}

.rh-cell{display:inline-flex;flex-direction:column;align-items:center;gap:2px;min-width:52px;cursor:default}
.rh-bar-wrap{width:44px;height:10px;background:rgba(255,255,255,.08);border-radius:3px;overflow:hidden}
.rh-bar{height:100%;border-radius:3px}
.rh-bar.ok    {background:#00c96a}
.rh-bar.warn  {background:#e8a020}
.rh-bar.error {background:#e04040}
.rh-bar.none  {background:transparent}
.rh-pct{font-size:10px;font-family:var(--mono);color:var(--text-muted)}
.rh-pct.ok    {color:#00c96a}
.rh-pct.warn  {color:#e8a020}
.rh-pct.error {color:#e04040}

.rh-no-api{font-size:11px;color:var(--text-muted);font-style:italic;padding:4px 0}

.rh-legend{display:flex;gap:16px;font-size:11px;color:var(--text-dim);margin-bottom:14px;flex-wrap:wrap}
.rh-legend span{display:flex;align-items:center;gap:5px}
.leg{width:12px;height:8px;border-radius:2px}

/* ── Day-detail panel ── */
#rhDetail{display:none;margin-top:18px;background:var(--bg2);border:1px solid var(--border);border-radius:8px;overflow:hidden}
.rhd-header{display:flex;align-items:center;justify-content:space-between;padding:10px 16px;border-bottom:1px solid var(--border);background:var(--bg)}
.rhd-title{font-size:13px;font-weight:600;color:var(--text)}
.rhd-close{cursor:pointer;font-size:16px;color:var(--text-muted);line-height:1;padding:2px 6px;border-radius:3px}
.rhd-close:hover{background:rgba(255,255,255,.08)}
.rhd-body{padding:14px 16px}
/* timeline */
.tl-grid{width:100%;border-collapse:collapse}
.tl-grid td,.tl-grid th{padding:3px 0}
.tl-ch-label{font-family:var(--mono);font-size:12px;color:var(--text-dim);white-space:nowrap;padding-right:12px;width:40px}
.tl-bar-wrap{position:relative;height:18px;background:rgba(255,255,255,.06);border-radius:3px;overflow:hidden}
.tl-seg{position:absolute;top:0;height:100%;border-radius:2px}
.tl-seg.ok   {background:#00c96a}
.tl-seg.warn {background:#e8a020}
.tl-seg.gap  {background:#e04040;opacity:.5}   /* explicit gap markers */
.tl-pct{font-family:var(--mono);font-size:11px;color:var(--text-muted);padding-left:10px;white-space:nowrap;width:44px}
.tl-pct.ok  {color:#00c96a}
.tl-pct.warn{color:#e8a020}
.tl-pct.error{color:#e04040}
.tl-axis{display:flex;justify-content:space-between;padding:4px 0 0;font-size:10px;color:var(--text-muted);font-family:var(--mono)}
.tl-axis-inner{margin-left:52px;margin-right:54px;display:flex;justify-content:space-between}
.tl-gap-tip{position:absolute;top:0;height:100%;cursor:default}
/* logged events (exact timing) */
.tl-events-title{font-size:12px;font-weight:600;color:var(--text);margin-top:16px;margin-bottom:8px}
.tl-events-empty{font-size:11px;color:var(--text-muted);font-style:italic;padding:4px 0}
.tl-events-table{width:100%;border-collapse:collapse;font-size:12px}
.tl-events-table td{padding:4px 8px 4px 0;border-bottom:1px solid rgba(255,255,255,.04)}
.tl-ev-time{font-family:var(--mono);color:var(--text-dim);white-space:nowrap;width:60px}
.tl-ev-dur{font-family:var(--mono);color:var(--text-muted);white-space:nowrap;text-align:right}
.event-badge{display:inline-block;padding:2px 8px;border-radius:4px;font-size:11px;font-family:var(--mono)}
/* selected day / cell highlight */
.rh-table th.day-selected,.rh-table td.day-selected{background:rgba(0,201,106,.12)}
.rh-table th.day-clickable{cursor:pointer}
.rh-table th.day-clickable:hover{background:rgba(255,255,255,.06)}
/* all-vehicle grid */
.rh-table.rh-all td{cursor:pointer}
.rh-table.rh-all td:hover{background:rgba(255,255,255,.05)}
.rh-table.rh-all td.ch-label{cursor:default}
.rh-plate-link{color:var(--accent,#4fa3ff);text-decoration:none;cursor:pointer;font-family:var(--mono);font-size:12px}
.rh-plate-link:hover{text-decoration:underline}
.rh-back{font-size:12px;color:var(--text-muted);cursor:pointer;margin-bottom:12px;display:inline-flex;align-items:center;gap:5px;padding:4px 8px;border-radius:4px;border:1px solid var(--border);background:var(--bg2)}
.rh-back:hover{background:var(--bg)}

/* ── Problem-vehicle banner ── */
.rh-alert{background:rgba(224,64,64,.10);border:1px solid rgba(224,64,64,.35);border-radius:8px;padding:12px 16px;margin-bottom:16px}
.rh-alert-title{font-size:13px;font-weight:600;color:#e04040;display:flex;align-items:center;gap:7px;margin-bottom:6px}
.rh-alert ul{margin:0;padding-left:20px}
.rh-alert li{font-size:12px;color:var(--text);line-height:1.8}
.rh-alert li b{font-family:var(--mono);color:#e04040;cursor:pointer;text-decoration:underline}
.rh-flag-badge{display:inline-block;margin-left:8px;font-size:10px;font-weight:600;padding:1px 7px;border-radius:10px;background:rgba(224,64,64,.18);color:#e04040;vertical-align:middle}
.rh-table.rh-all tr.rh-row-flagged td{background:rgba(224,64,64,.05)}

/* ── Fragmented-recording indicator (many short clips instead of one stream) ── */
.frag-badge{display:inline-block;margin-left:5px;font-size:10px;color:#a78bfa;cursor:default;vertical-align:middle}
.frag-alert{background:rgba(167,139,250,.10);border:1px solid rgba(167,139,250,.35);border-radius:6px;padding:8px 12px;margin-top:10px;font-size:11px;color:var(--text);line-height:1.6}

#rhDebug{display:none;margin-top:16px;padding:12px;background:var(--bg2);border:1px solid var(--border);border-radius:6px;font-family:var(--mono);font-size:11px;white-space:pre-wrap;word-break:break-all;max-height:300px;overflow-y:auto;color:var(--text-dim)}
.debug-link{font-size:11px;color:var(--text-muted);text-decoration:underline;cursor:pointer;margin-top:10px;display:inline-block}
</style>
</head>
<body class="dashboard-page">

<?php include __DIR__ . '/includes/app_nav.php'; ?>

<div class="rh-toolbar">
    <label>Vehicle
        <select id="plateSel" onchange="onPlateChange()">
            <option value="">— select —</option>
            <option value="ALL" selected>★ All vehicles</option>
            <?php foreach ($plates as $p): ?>
                <option value="<?= htmlspecialchars($p) ?>"><?= htmlspecialchars($p) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Range
        <select id="daysSel">
            <option value="7">Last 7 days</option>
            <option value="14" selected>Last 14 days</option>
            <option value="30" id="days30opt">Last 30 days</option>
        </select>
    </label>
    <button class="btn btn-primary btn-sm" id="searchBtn" onclick="search()">Search</button>
    <span id="rhStatus" style="font-size:12px;color:var(--text-muted)"></span>
</div>

<main class="dash-main" style="overflow-y:auto">
    <div class="rh-wrap" id="rhContent">
        <div style="color:var(--text-muted);font-size:13px;padding:20px 0">Loading all vehicles…</div>
    </div>
</main>

<script>
var _lastData  = null;
var _drillData = null;

function onPlateChange() {
    var plate = document.getElementById('plateSel').value;
    var opt30 = document.getElementById('days30opt');
    if (plate === 'ALL') {
        if (opt30) opt30.disabled = true;
        if (document.getElementById('daysSel').value === '30')
            document.getElementById('daysSel').value = '14';
    } else {
        if (opt30) opt30.disabled = false;
    }
}

function search() {
    var plate = document.getElementById('plateSel').value;
    var days  = document.getElementById('daysSel').value;
    if (!plate) { alert('Select a vehicle first.'); return; }

    var label = plate === 'ALL' ? 'all vehicles' : escHtml(plate);
    document.getElementById('rhStatus').textContent = 'Loading…';
    document.getElementById('searchBtn').disabled   = true;
    document.getElementById('rhContent').innerHTML  =
        '<div class="car-loading">Querying ' + days + ' days of recordings for ' + label + '…<br>'
        + '<span style="font-size:11px;color:var(--text-muted)">This may take a few seconds.</span></div>';

    _drillData = null;
    fetch('car_rec_proxy.php?plate=' + encodeURIComponent(plate) + '&days=' + days + '&t=' + Date.now())
        .then(function(r){ return r.json(); })
        .then(function(d){
            document.getElementById('searchBtn').disabled = false;
            if (!d.ok) { showError(d.error || 'Unknown error'); return; }
            _lastData = d;
            document.getElementById('rhStatus').textContent = '';
            if (d.mode === 'all') renderAll(d);
            else render(d);
        })
        .catch(function(e){
            document.getElementById('searchBtn').disabled = false;
            showError('Request failed: ' + e.message);
        });
}

// Minimum consecutive bad days (worst channel < 10% coverage, unexplained) before
// a vehicle is called out as a silent failure rather than a one-off blip.
var STREAK_ALERT_THRESHOLD = 2;

// Which channels (plus 'DEVICE' for the whole vehicle) already have a logged
// offline/lost/not_recording event covering this day. A gap on one of these
// has a known cause sitting right there in the Logged Events panel — it's not
// a silent failure, so it should never drive the alert streak.
function explainedChannelsForDay(dayInfo) {
    var explained = {};
    (dayInfo.events || []).forEach(function(e) { explained[e.channel] = true; });
    return explained;
}

// Worst coverage % among channels that have NO explaining event that day, or
// null if the day can't be judged at all (no data, or the whole vehicle was
// logged offline — nothing to evaluate while it's off).
function silentFailurePct(dayInfo) {
    if (!dayInfo || !dayInfo.api_ok) return null;
    var explained = explainedChannelsForDay(dayInfo);
    if (explained['DEVICE']) return null; // vehicle offline that day — known cause, not silent

    var minPct = 100, hasAny = false;
    Object.keys(dayInfo.channels || {}).forEach(function(ch) {
        if (explained[ch]) return; // this channel's gap is already accounted for (lost / not_recording)
        var ci = dayInfo.channels[ch];
        if (ci) { hasAny = true; if (ci.coverage_pct < minPct) minPct = ci.coverage_pct; }
    });
    return hasAny ? minPct : null;
}

// Walks `dates` (oldest→newest) computing, per vehicle: how many of the queried
// days had an unexplained (<10%, no logged event) coverage gap, and the current
// streak of such days running up to the most recent day with data.
function computeVehicleStats(dates, vehicles, plates) {
    var stats = {};
    plates.forEach(function(pl) {
        var streak = 0, badDays = 0, totalDays = 0;
        dates.forEach(function(dt) {
            var pct = silentFailurePct(vehicles[pl] && vehicles[pl][dt]);
            if (pct === null) return; // no data, or fully explained (offline) — doesn't break or extend the streak
            totalDays++;
            if (pct < 10) { badDays++; streak++; } else { streak = 0; }
        });
        stats[pl] = { streak: streak, badDays: badDays, totalDays: totalDays };
    });
    return stats;
}

function buildProblemBanner(stats, plates) {
    var flagged = plates.filter(function(pl) { return stats[pl].streak >= STREAK_ALERT_THRESHOLD; });
    if (!flagged.length) return '';
    flagged.sort(function(a, b) { return stats[b].streak - stats[a].streak; });

    var h = '<div class="rh-alert">'
          + '<div class="rh-alert-title">⚠ ' + flagged.length + ' vehicle' + (flagged.length !== 1 ? 's' : '')
          + ' with a silent recording failure (&lt;10% coverage, no offline/lost/not-recording event to explain it, '
          + STREAK_ALERT_THRESHOLD + '+ days running)</div>'
          + '<ul>';
    flagged.forEach(function(pl) {
        var s = stats[pl];
        h += '<li><b onclick="drillVehicle(\'' + pl.replace(/\\/g,'\\\\').replace(/'/g,"\\'") + '\')">' + escHtml(pl) + '</b>'
           + ' — ' + s.streak + ' day' + (s.streak !== 1 ? 's' : '') + ' in a row (' + s.badDays + '/' + s.totalDays + ' of queried days), still ongoing</li>';
    });
    h += '</ul></div>';
    return h;
}

function pctClass(pct, hasData) {
    if (!hasData) return 'none';
    if (pct >= 80) return 'ok';
    if (pct >= 10) return 'warn';
    return 'error';
}

function chanList(n) {
    var list = [];
    for (var i = 1; i <= (n || 4); i++) list.push('CH' + i);
    return list;
}

function render(d) {
    var dates = d.dates;
    var days  = d.days;

    // Day-of-week + date label
    var DOW = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];

    var stats = computeVehicleStats(dates, { _one: days }, ['_one'])['_one'];

    var html = '';
    if (d._fromAll) {
        html += '<span class="rh-back" onclick="backToAll()">&#8592; All vehicles</span>';
    }
    html += '<div class="rh-title">Recording History — ' + escHtml(d.plate)
          + ' <span style="color:var(--text-muted);font-weight:400">(' + dates.length + ' days)</span>'
          + (stats.streak >= STREAK_ALERT_THRESHOLD
                ? '<span class="rh-flag-badge">⚠ ' + stats.streak + '-day silent failure</span>' : '')
          + '</div>';

    html += '<div class="rh-legend">'
          + '<span><span class="leg" style="background:#00c96a"></span>≥ 80% recorded</span>'
          + '<span><span class="leg" style="background:#e8a020"></span>10–79% (gaps)</span>'
          + '<span><span class="leg" style="background:#e04040"></span>&lt; 10% (missing)</span>'
          + '<span><span class="leg" style="background:rgba(255,255,255,.12)"></span>No data</span>'
          + '</div>';

    html += '<table class="rh-table"><thead><tr>';
    html += '<th class="ch-head"></th>';
    dates.forEach(function(dt) {
        var d2  = new Date(dt + 'T12:00:00');
        var dow = DOW[d2.getDay()];
        var md  = (d2.getMonth()+1) + '/' + d2.getDate();
        var hasData = days[dt] && days[dt].api_ok;
        html += '<th class="day-clickable" data-date="' + dt + '" data-plate="' + escHtml(d.plate) + '"'
             + ' onclick="showDayDetail(this.dataset.plate,this.dataset.date)" title="Click to see recording timeline">'
             + dow + '<br><span style="font-family:var(--mono)">' + md + '</span></th>';
    });
    html += '</tr></thead><tbody>';

    chanList(d.channel_count).forEach(function(ch) {
        html += '<tr><td class="ch-label">' + ch + '</td>';
        dates.forEach(function(dt) {
            var dayInfo = days[dt];
            var chInfo  = dayInfo && dayInfo.channels ? dayInfo.channels[ch] : null;
            var apiOk   = dayInfo && dayInfo.api_ok;
            var pct     = chInfo ? chInfo.coverage_pct : 0;
            var files   = chInfo ? chInfo.files : 0;
            var cls     = pctClass(pct, apiOk && chInfo !== null);

            var tip = apiOk
                ? (files + ' file' + (files!==1?'s':'') + ' · ' + pct + '%')
                : 'No data';

            html += '<td title="' + escHtml(tip) + '">';
            if (!apiOk) {
                html += '<div class="rh-no-api">—</div>';
            } else {
                html += '<div class="rh-cell">'
                      + '<div class="rh-bar-wrap"><div class="rh-bar ' + cls + '" style="width:' + Math.round(pct) + '%"></div></div>'
                      + '<span class="rh-pct ' + cls + '">' + (pct > 0 ? pct + '%' : (files > 0 ? pct + '%' : '0%')) + '</span>'
                      + '</div>';
            }
            html += '</td>';
        });
        html += '</tr>';
    });

    html += '</tbody></table>';
    html += '<div id="rhDetail">'
          + '<div class="rhd-header">'
          + '<span class="rhd-title" id="rhdTitle"></span>'
          + '<span class="rhd-close" onclick="closeDayDetail()">&#215;</span>'
          + '</div>'
          + '<div class="rhd-body" id="rhdBody"></div>'
          + '</div>';
    html += '<span class="debug-link" onclick="toggleDebug()">Show raw response</span>';
    html += '<pre id="rhDebug"></pre>';

    document.getElementById('rhContent').innerHTML = html;
}

function toggleDebug() {
    var el = document.getElementById('rhDebug');
    if (!el) return;
    if (el.style.display === 'none' || !el.style.display) {
        el.style.display = 'block';
        if (!el.textContent && _lastData) el.textContent = JSON.stringify(_lastData, null, 2);
        document.querySelector('.debug-link').textContent = 'Hide raw response';
    } else {
        el.style.display = 'none';
        document.querySelector('.debug-link').textContent = 'Show raw response';
    }
}

var _selectedDay = null;

function fmtTime(s) {
    var h = Math.floor(s / 3600);
    var m = Math.floor((s % 3600) / 60);
    return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
}

function renderTimeline(segs, covPct) {
    var html = '<div class="tl-bar-wrap">';
    if (segs && segs.length > 0) {
        var cls = covPct >= 80 ? 'ok' : 'warn';
        segs.forEach(function(seg) {
            var left  = (seg[0] / 86400 * 100).toFixed(3);
            var width = ((seg[1] - seg[0]) / 86400 * 100).toFixed(3);
            html += '<div class="tl-seg ' + cls + '" style="left:' + left + '%;width:' + width + '%" title="' + fmtTime(seg[0]) + ' – ' + fmtTime(seg[1]) + '"></div>';
        });
    }
    return html + '</div>';
}

var EVENT_META = {
    offline:       { label: 'Vehicle Offline', color: 'var(--danger)', bg: 'rgba(224,64,64,.15)' },
    lost:          { label: 'Camera Lost',     color: '#e8a020',       bg: 'rgba(232,160,32,.15)' },
    not_recording: { label: 'Not Recording',   color: '#f59e0b',       bg: 'rgba(245,158,11,.15)' }
};

function fmtDurSecs(secs) {
    if (secs < 60)   return secs + 's';
    if (secs < 3600) return Math.floor(secs / 60) + 'm ' + (secs % 60) + 's';
    return Math.floor(secs / 3600) + 'h ' + Math.floor((secs % 3600) / 60) + 'm';
}

function buildEventsHtml(dayInfo, date) {
    var events = dayInfo && dayInfo.events ? dayInfo.events : [];
    var h = '<div class="tl-events-title">Logged Events (exact times)</div>';
    if (!events.length) {
        return h + '<div class="tl-events-empty">No offline / camera-lost / not-recording events logged for this day.</div>';
    }
    h += '<table class="tl-events-table"><tbody>';
    events.forEach(function(e) {
        var m       = EVENT_META[e.event] || { label: e.event, color: 'var(--text-dim)', bg: 'rgba(255,255,255,.08)' };
        var evDate  = (e.time || '').split(' ')[0];
        var evTime  = (e.time || '').split(' ')[1] || e.time;
        var carried = evDate && date && evDate !== date;
        var timeCell = carried ? ('since ' + evDate.slice(5) + ' ' + evTime) : evTime;
        var dur  = e.duration === null || e.duration === undefined
            ? '<span style="color:var(--danger)">Ongoing</span>'
            : fmtDurSecs(e.duration);
        h += '<tr>'
           + '<td class="tl-ev-time">' + escHtml(timeCell) + '</td>'
           + '<td><span class="event-badge" style="background:' + m.bg + ';color:' + m.color + '">' + escHtml(m.label) + '</span></td>'
           + '<td class="muted">' + escHtml(e.channel) + '</td>'
           + '<td class="tl-ev-dur">' + dur + '</td>'
           + '</tr>';
    });
    h += '</tbody></table>';
    return h;
}

// A day with many short recording clips packed together (instead of one or two
// long continuous ones) points to the DVR power-cycling or its storage failing
// intermittently — not a clean stop from the vehicle going offline (that
// produces one clean edge, not a strip of stripes).
var FRAG_MIN_SEGMENTS = 4;
var FRAG_MAX_AVG_SECS = 900; // 15 min — several short clips packed together, not a few long ones

function fragmentInfo(chInfo) {
    if (!chInfo || !chInfo.segs || chInfo.segs.length < FRAG_MIN_SEGMENTS) return null;
    var avgSec = chInfo.covered_sec / chInfo.segs.length;
    if (avgSec >= FRAG_MAX_AVG_SECS) return null;
    return { count: chInfo.segs.length, avgSec: avgSec };
}

function buildFragmentBanner(fragmented) {
    if (!fragmented.length) return '';
    var chList     = fragmented.map(function(f) { return f.ch; }).join(', ');
    var totalClips = fragmented.reduce(function(sum, f) { return sum + f.info.count; }, 0);
    return '<div class="frag-alert">⚡ Fragmented recording on ' + escHtml(chList) + ' — '
         + totalClips + ' short clips packed together instead of one continuous stream. '
         + 'Usually means the DVR is power-cycling or its storage is failing intermittently — not a clean stop from the vehicle going offline.</div>';
}

function buildDayDetailHtml(dayInfo, date) {
    var h;
    if (!dayInfo || !dayInfo.api_ok) {
        h = '<div style="color:var(--text-muted);font-size:12px;padding:8px 0">No recording data available for this day.</div>';
    } else {
        var fragmented = [];
        h = '<table class="tl-grid">';
        var chKeys = dayInfo.channels ? Object.keys(dayInfo.channels).sort(function(a, b) {
            return parseInt(a.slice(2), 10) - parseInt(b.slice(2), 10);
        }) : chanList(4);
        chKeys.forEach(function(ch) {
            var chInfo = dayInfo.channels ? dayInfo.channels[ch] : null;
            var segs   = chInfo ? chInfo.segs : [];
            var pct    = chInfo ? chInfo.coverage_pct : 0;
            var cls    = pct >= 80 ? 'ok' : (pct >= 10 ? 'warn' : 'error');
            var frag   = fragmentInfo(chInfo);
            if (frag) fragmented.push({ ch: ch, info: frag });
            h += '<tr>'
               + '<td class="tl-ch-label">' + ch
               + (frag ? '<span class="frag-badge" title="' + frag.count + ' clips, avg ' + fmtDurSecs(Math.round(frag.avgSec)) + ' each">⚡</span>' : '')
               + '</td>'
               + '<td style="width:100%">' + renderTimeline(segs, pct) + '</td>'
               + '<td class="tl-pct ' + cls + '">' + pct + '%</td>'
               + '</tr>';
        });
        h += '</table><div class="tl-axis"><div class="tl-axis-inner">';
        ['0:00','4:00','8:00','12:00','16:00','20:00','24:00'].forEach(function(t){ h += '<span>' + t + '</span>'; });
        h += '</div></div>';
        h += '<div style="font-size:11px;color:var(--text-muted);margin-top:10px">'
           + dayInfo.total_files + ' total file' + (dayInfo.total_files !== 1 ? 's' : '') + ' recorded</div>';
        h += buildFragmentBanner(fragmented);
    }
    h += buildEventsHtml(dayInfo, date);
    return h;
}

function showDayDetail(plate, date) {
    if (!_lastData) return;
    var detail = document.getElementById('rhDetail');
    if (!detail) return;

    var selKey = plate + '|' + date;
    if (_selectedDay === selKey && detail.style.display !== 'none') {
        closeDayDetail();
        return;
    }
    _selectedDay = selKey;

    document.querySelectorAll('[data-date][data-plate]').forEach(function(el) {
        el.classList.toggle('day-selected', el.dataset.plate === plate && el.dataset.date === date);
    });

    var dayInfo = _lastData.mode === 'all'
        ? (_lastData.vehicles[plate] && _lastData.vehicles[plate][date])
        : _lastData.days[date];

    var DOW   = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    var d2    = new Date(date + 'T12:00:00');
    var label = (_lastData.mode === 'all' ? plate + ' — ' : '') + DOW[d2.getDay()] + ' ' + date;

    document.getElementById('rhdTitle').textContent = label;
    document.getElementById('rhdBody').innerHTML    = buildDayDetailHtml(dayInfo, date);
    detail.style.display = 'block';
    detail.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function closeDayDetail() {
    _selectedDay = null;
    var detail = document.getElementById('rhDetail');
    if (detail) detail.style.display = 'none';
    document.querySelectorAll('[data-date][data-plate]').forEach(function(el) {
        el.classList.remove('day-selected');
    });
}

// ── All-vehicles view ─────────────────────────────────────────────────────────
function renderAll(d) {
    var dates = d.dates;
    var DOW   = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];

    var stats = computeVehicleStats(dates, d.vehicles, d.plates);

    var html = '<div class="rh-title">Recording Health — All Vehicles'
             + ' <span style="color:var(--text-muted);font-weight:400">(' + d.plates.length + ' vehicles, ' + dates.length + ' days)</span></div>';

    html += buildProblemBanner(stats, d.plates);

    if (d.excluded_offline && d.excluded_offline.length) {
        html += '<div class="tl-events-empty" style="margin-bottom:10px">'
              + d.excluded_offline.length + ' vehicle' + (d.excluded_offline.length !== 1 ? 's' : '')
              + ' currently turned off, excluded: ' + d.excluded_offline.map(escHtml).join(', ') + '</div>';
    }

    html += '<div class="rh-legend">'
          + '<span><span class="leg" style="background:#00c96a"></span>≥ 80%</span>'
          + '<span><span class="leg" style="background:#e8a020"></span>10–79%</span>'
          + '<span><span class="leg" style="background:#e04040"></span>&lt; 10%</span>'
          + '<span><span class="leg" style="background:rgba(255,255,255,.12)"></span>No data</span>'
          + '<span style="margin-left:8px;color:var(--text-muted)">Cell shows worst channel · click vehicle name to drill in</span>'
          + '</div>';

    html += '<table class="rh-table rh-all"><thead><tr>';
    html += '<th style="text-align:left;min-width:88px;padding-left:0">Vehicle</th>';
    dates.forEach(function(dt) {
        var d2  = new Date(dt + 'T12:00:00');
        html += '<th>' + DOW[d2.getDay()] + '<br><span style="font-family:var(--mono)">'
              + (d2.getMonth()+1) + '/' + d2.getDate() + '</span></th>';
    });
    html += '</tr></thead><tbody>';

    // Sustained-failure vehicles surface at the top (worst streak first) so they
    // can't get lost by eye in a long alphabetical list; everything else keeps
    // its original order below.
    var orderedPlates = d.plates.slice().sort(function(a, b) {
        var flaggedA = stats[a].streak >= STREAK_ALERT_THRESHOLD;
        var flaggedB = stats[b].streak >= STREAK_ALERT_THRESHOLD;
        if (flaggedA !== flaggedB) return flaggedA ? -1 : 1;
        if (flaggedA && flaggedB) return stats[b].streak - stats[a].streak;
        return 0;
    });

    orderedPlates.forEach(function(pl) {
        var flagged = stats[pl].streak >= STREAK_ALERT_THRESHOLD;
        html += '<tr' + (flagged ? ' class="rh-row-flagged"' : '') + '>';
        html += '<td class="ch-label" style="padding-left:0">'
              + '<span class="rh-plate-link" onclick="drillVehicle(\'' + pl.replace(/\\/g,'\\\\').replace(/'/g,"\\'") + '\')">' + escHtml(pl) + '</span>'
              + (flagged ? '<span class="rh-flag-badge">⚠ ' + stats[pl].streak + 'd</span>' : '')
              + '</td>';

        dates.forEach(function(dt) {
            var dayInfo = d.vehicles[pl] && d.vehicles[pl][dt];
            var apiOk   = dayInfo && dayInfo.api_ok;

            var minPct = 100;
            var hasAny = false;
            if (apiOk && dayInfo.channels) {
                Object.keys(dayInfo.channels).forEach(function(ch) {
                    var ci = dayInfo.channels[ch];
                    if (ci) { hasAny = true; if (ci.coverage_pct < minPct) minPct = ci.coverage_pct; }
                });
            }

            var cls = pctClass(minPct, apiOk && hasAny);
            var tip = !apiOk ? 'No data' : buildAllTip(pl, dt, dayInfo);

            html += '<td data-plate="' + escHtml(pl) + '" data-date="' + dt + '"'
                  + ' onclick="showDayDetail(this.dataset.plate,this.dataset.date)" title="' + escHtml(tip) + '">';
            if (!apiOk) {
                html += '<div class="rh-no-api">—</div>';
            } else {
                html += '<div class="rh-cell">'
                      + '<div class="rh-bar-wrap"><div class="rh-bar ' + cls + '" style="width:' + Math.round(minPct) + '%"></div></div>'
                      + '<span class="rh-pct ' + cls + '">' + minPct + '%</span>'
                      + '</div>';
            }
            html += '</td>';
        });
        html += '</tr>';
    });

    html += '</tbody></table>';
    html += '<div id="rhDetail">'
          + '<div class="rhd-header"><span class="rhd-title" id="rhdTitle"></span>'
          + '<span class="rhd-close" onclick="closeDayDetail()">&#215;</span></div>'
          + '<div class="rhd-body" id="rhdBody"></div></div>';
    html += '<span class="debug-link" onclick="toggleDebug()">Show raw response</span>';
    html += '<pre id="rhDebug"></pre>';

    document.getElementById('rhContent').innerHTML = html;
}

function buildAllTip(pl, dt, dayInfo) {
    var parts = [pl + '  ' + dt];
    Object.keys(dayInfo.channels || {}).sort().forEach(function(ch) {
        var ci = dayInfo.channels[ch];
        parts.push(ch + ': ' + (ci ? ci.coverage_pct + '%' : '0%'));
    });
    return parts.join('\n');
}

function drillVehicle(plate) {
    if (!_lastData || !_lastData.vehicles) return;
    _drillData = _lastData;
    var vehicleDays = _lastData.vehicles[plate] || {};
    var synthetic = {
        ok: true, mode: 'single', _fromAll: true,
        plate: plate, devIdno: '',
        dates: _lastData.dates,
        days:  vehicleDays,
        channel_count: (_lastData.channel_counts && _lastData.channel_counts[plate]) || 4,
    };
    _lastData = synthetic;
    render(synthetic);
}

function backToAll() {
    if (_drillData) {
        _lastData = _drillData;
        _drillData = null;
        renderAll(_lastData);
    }
}

function showError(msg) {
    document.getElementById('rhContent').innerHTML =
        '<div style="color:#e04040;padding:20px">' + escHtml(msg) + '</div>';
    document.getElementById('rhStatus').textContent = '';
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

// Load straight into the all-vehicles overview so a sustained failure (like a
// dead SD card silently reporting "online") is visible the moment this page is
// opened, instead of requiring someone to think to check a specific plate.
search();
</script>
</body>
</html>
