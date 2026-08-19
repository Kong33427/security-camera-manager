<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
if (!hasPermission('security_cam')) {
    header('Location: dashboard.php');
    exit;
}
session_write_close(); // release session lock before making outbound HTTP requests

$config    = loadCameras();
$recorders = $config['recorders'];

$cameras = [];
$groups  = [];
foreach ($recorders as $rec) {
    $enabled = [];
    foreach ($rec['cameras'] ?? [] as $cam) {
        if (!empty($cam['enabled'])) {
            $cam['recorder_name'] = $rec['name'];
            $cameras[] = $cam;
            $enabled[] = $cam;
        }
    }
    if ($enabled) $groups[] = ['recorder_id' => $rec['id'], 'recorder_name' => $rec['name'], 'recorder_url' => $rec['url'], 'cameras' => $enabled];
}

// ── Fetch NVR times in parallel ───────────────────────────────────────────────
function fetchNvrTimes(array $recs): array {
    if (empty($recs)) return [];
    $mh   = curl_multi_init();
    $hdls = [];
    foreach ($recs as $i => $rec) {
        $ch = curl_init(rtrim($rec['url'], '/') . '/ISAPI/System/time');
        curl_setopt_array($ch, hikCurlOpts($rec['username'] . ':' . $rec['password'], 4, 3));
        curl_multi_add_handle($mh, $ch);
        $hdls[$i] = ['ch' => $ch, 'id' => $rec['id']];
    }
    do {
        $mrc = curl_multi_exec($mh, $active);
        if ($active) curl_multi_select($mh);
    } while ($active > 0 && $mrc === CURLM_OK);

    $serverTs = (new DateTime('now', new DateTimeZone('Asia/Bangkok')))->getTimestamp();
    $out = [];
    foreach ($hdls as $item) {
        $body = curl_multi_getcontent($item['ch']);
        $code = curl_getinfo($item['ch'], CURLINFO_HTTP_CODE);
        curl_multi_remove_handle($mh, $item['ch']);
        curl_close($item['ch']);
        if ($code !== 200 || !$body) continue;
        $xml = hikParseXml($body);
        if (!$xml) continue;
        $lt = trim((string)$xml->localTime);
        if (!$lt) continue;
        try {
            $dt  = new DateTime($lt);
            $off = $serverTs - $dt->getTimestamp();
            $out[$item['id']] = ['time' => $dt->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('H:i:s'), 'offset_sec' => $off];
        } catch (Exception $e) {}
    }
    curl_multi_close($mh);
    return $out;
}

function nvrTimeHtml(array $t): string {
    $abs   = abs($t['offset_sec']);
    $color = $abs <= 30 ? 'var(--accent)' : ($abs <= 300 ? '#ffaa00' : 'var(--danger)');
    if ($abs <= 2)             $diff = '<span style="color:var(--accent);font-weight:600">on time</span>';
    elseif ($t['offset_sec'] > 0) $diff = '<span style="color:' . $color . ';font-weight:600">-' . $abs . 's</span>';
    else                       $diff = '<span style="color:' . $color . ';font-weight:600">+' . $abs . 's</span>';
    return '<span style="color:var(--text-muted)">' . htmlspecialchars($t['time']) . '</span> ' . $diff;
}

// Only query recorders that have enabled cameras (i.e. appear in $groups)
$groupRecIds = array_fill_keys(array_column($groups, 'recorder_id'), true);
$activeRecs  = array_values(array_filter($recorders, function($r) use ($groupRecIds) { return isset($groupRecIds[$r['id']]); }));
$nvrTimes    = fetchNvrTimes($activeRecs);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Live View — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
</head>
<body class="dashboard-page">
<?php $mainTab = 'security'; $subTab = 'liveview'; include __DIR__ . '/includes/app_nav.php'; ?>

<main class="dash-main" style="overflow-y:auto">
    <?php if (empty($cameras)): ?>
        <div class="empty-state">
            <svg width="64" height="64" viewBox="0 0 48 48" fill="none"><circle cx="24" cy="24" r="24" fill="#1a1a2e"/><path d="M12 18l6-4h12l6 4v12l-6 4H18l-6-4V18z" stroke="#333" stroke-width="2" fill="none"/><circle cx="24" cy="24" r="5" fill="#333"/></svg>
            <h2>No cameras configured</h2>
            <p>Go to <a href="admin.php">Manage</a> to add your first recorder and cameras.</p>
        </div>
    <?php else: ?>

        <!-- Watchlist summary bar -->
        <div id="watchlistSummary" class="watchlist-summary">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;color:#ffcc44"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            <span class="wl-count" style="color:var(--text-muted)">0 cameras watched</span>
            <button class="wl-btn" id="wlMonitorAllBtn" onclick="monitorAll()" title="Add all cameras to watchlist">Monitor All</button>
            <button class="wl-btn wl-btn-danger" id="wlClearAllBtn" onclick="clearAllWatchlist()" title="Remove all cameras from watchlist" style="display:none">Clear All</button>
            <span class="wl-sep wl-active-sep" style="display:none">·</span>
            <span class="wl-last wl-active-info" style="display:none">Last check: —</span>
            <span class="wl-sep wl-active-sep" style="display:none">·</span>
            <span class="wl-next wl-active-info" style="display:none"></span>
            <a href="watchlist_log.php" class="wl-log-link">View log</a>
        </div>
        <script>var _allCameraIds = <?= json_encode(array_column($cameras, 'id')) ?>;</script>

        <div class="status-grid">
            <?php foreach ($groups as $group):
                $_p = parse_url($group['recorder_url']);
                $recHostPort = $_p['host'] . (isset($_p['port']) ? ':' . $_p['port'] : '');
            ?>
            <div class="rec-header" onclick="openPingRec(<?= htmlspecialchars(json_encode($group['recorder_id'])) ?>, <?= htmlspecialchars(json_encode($group['recorder_name'])) ?>, <?= htmlspecialchars(json_encode($recHostPort)) ?>, <?= htmlspecialchars(json_encode($group['recorder_url'])) ?>)" title="Click to ping recorder" style="cursor:pointer">
                <svg width="14" height="14" viewBox="0 0 48 48" fill="none" style="flex-shrink:0"><path d="M12 18l6-4h12l6 4v12l-6 4H18l-6-4V18z" stroke="currentColor" stroke-width="3" fill="none"/><circle cx="24" cy="24" r="4" fill="currentColor"/></svg>
                <?= htmlspecialchars($group['recorder_name']) ?>
                <span class="rec-cam-count"><?= count($group['cameras']) ?> cam<?= count($group['cameras']) !== 1 ? 's' : '' ?></span>
                <span class="rec-time" id="rectime-<?= htmlspecialchars($group['recorder_id']) ?>"><?php if (isset($nvrTimes[$group['recorder_id']])): ?><?= nvrTimeHtml($nvrTimes[$group['recorder_id']]) ?><?php endif; ?></span>
            </div>
            <div class="status-cards-row">
            <?php foreach ($group['cameras'] as $cam): ?>
            <div class="status-card" id="card-<?= htmlspecialchars($cam['id']) ?>" onclick="openPing(<?= htmlspecialchars(json_encode($cam['id'])) ?>, <?= htmlspecialchars(json_encode($cam['name'])) ?>, <?= htmlspecialchars(json_encode($cam['ip'] ?? '')) ?>)" title="Click to ping">
                <div class="status-card-top">
                    <span class="cam-status loading" id="status-<?= htmlspecialchars($cam['id']) ?>"></span>
                    <span class="status-card-name"><?= htmlspecialchars($cam['name']) ?></span>
                    <button class="watch-btn" title="View saved preview image"
                        onclick="event.stopPropagation(); openPreviewImg(<?= htmlspecialchars(json_encode($cam['id'])) ?>, <?= htmlspecialchars(json_encode($cam['name'])) ?>)">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                    </button>
                    <button class="watch-btn" title="Add to watchlist"
                        onclick="event.stopPropagation(); toggleWatchlist(<?= htmlspecialchars(json_encode($cam['id'])) ?>)">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    </button>
                </div>
                <?php if (!empty($cam['ip'])): ?>
                <div class="status-card-ip"><?= htmlspecialchars($cam['ip']) ?></div>
                <?php endif; ?>
                <div class="status-card-since" id="since-<?= htmlspecialchars($cam['id']) ?>"></div>
            </div>
            <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<!-- Ping Modal -->
<div id="pingModal" class="modal" onclick="closePing()">
    <div class="modal-box modal-sm" onclick="event.stopPropagation()">
        <div class="modal-head">
            <span id="pingTitle">Ping</span>
            <button class="modal-close" onclick="closePing()">✕</button>
        </div>
        <div class="modal-body" id="pingBody" style="padding:20px">
            <p style="color:var(--text-dim);text-align:center">Running ping…</p>
        </div>
        <div class="modal-foot">
            <a id="pingIpLabel" href="#" target="_blank" rel="noopener" style="font-family:var(--mono);font-size:12px;color:var(--text-dim)"></a>
            <button class="btn btn-outline btn-sm" id="pingAgainBtn" onclick="runPing()" style="display:none">Ping again</button>
        </div>
    </div>
</div>

<!-- Preview Image Modal -->
<div id="previewImgModal" class="modal" onclick="closePreviewImg()">
    <div class="modal-box" onclick="event.stopPropagation()" style="max-width:720px">
        <div class="modal-head">
            <span id="previewImgTitle">Preview Image</span>
            <button class="modal-close" onclick="closePreviewImg()">✕</button>
        </div>
        <div class="modal-body" id="previewImgBody" style="padding:20px;text-align:center">
        </div>
    </div>
</div>

<script>
var _recorderIds = <?= json_encode(array_column($groups, 'recorder_id')) ?>;
</script>
<script>
var _pingId = '', _pingRecId = '', _pingName = '', _pingIp = '';

function openPing(id, name, ip) {
    _pingId = id; _pingRecId = ''; _pingName = name; _pingIp = ip;
    document.getElementById('pingTitle').textContent = name;
    setIpLabel(ip, ip ? 'http://' + ip : '');
    document.getElementById('pingAgainBtn').style.display = 'none';
    document.getElementById('pingBody').innerHTML = '<p style="color:var(--text-dim);text-align:center;padding:10px">Running ping…</p>';
    document.getElementById('pingModal').classList.add('active');
    if (ip) runPing();
    else document.getElementById('pingBody').innerHTML = '<p style="color:var(--danger);text-align:center;padding:10px">No IP address stored for this camera.</p>';
}

function openPingRec(recId, name, host, url) {
    _pingId = ''; _pingRecId = recId; _pingName = name; _pingIp = host;
    document.getElementById('pingTitle').textContent = name;
    setIpLabel(host, url || '');
    document.getElementById('pingAgainBtn').style.display = 'none';
    document.getElementById('pingBody').innerHTML = '<p style="color:var(--text-dim);text-align:center;padding:10px">Running ping…</p>';
    document.getElementById('pingModal').classList.add('active');
    runPing();
}

function setIpLabel(text, url) {
    var el = document.getElementById('pingIpLabel');
    el.textContent = text || '(no IP)';
    el.href = url || '#';
    el.style.pointerEvents = url ? '' : 'none';
}

function closePing() {
    document.getElementById('pingModal').classList.remove('active');
}

function openPreviewImg(camId, name) {
    document.getElementById('previewImgTitle').textContent = name;
    var body = document.getElementById('previewImgBody');
    body.innerHTML = '<p class="muted" style="padding:20px">Loading…</p>';
    document.getElementById('previewImgModal').classList.add('active');

    var img = new Image();
    img.onload = function() {
        img.style.maxWidth  = '100%';
        img.style.maxHeight = '70vh';
        img.style.borderRadius = 'var(--radius)';
        body.innerHTML = '';
        body.appendChild(img);
    };
    img.onerror = function() {
        body.innerHTML = '<p style="color:var(--text-dim);padding:20px">No preview image saved yet for this camera.<br><small>Set one from Admin → Cameras → Preview.</small></p>';
    };
    img.src = 'snapshots/previews/' + encodeURIComponent(camId) + '.jpg?t=' + Date.now();
}

function closePreviewImg() {
    document.getElementById('previewImgModal').classList.remove('active');
}

function runPing() {
    document.getElementById('pingAgainBtn').style.display = 'none';
    document.getElementById('pingBody').innerHTML = '<p style="color:var(--text-dim);text-align:center;padding:10px">Running ping…</p>';
    var qs = _pingRecId ? 'rec_id=' + encodeURIComponent(_pingRecId) : 'id=' + encodeURIComponent(_pingId);
    fetch('ping.php?' + qs + '&t=' + Date.now())
        .then(function(r) { return r.json(); })
        .then(function(d) {
            var body = '';
            if (!d.ok) {
                body = '<p style="color:var(--danger);text-align:center;padding:10px">✗ ' + d.message + '</p>';
            } else {
                var isTcp    = d.type === 'tcp';
                var lossClass = d.loss === 0 ? 'ok' : (d.loss < 50 ? 'warn' : 'bad');
                var avgClass  = d.avg === null ? '' : (d.avg < 10 ? 'ok' : (d.avg < 50 ? 'warn' : 'bad'));
                body += '<div class="ping-stats">';
                body += stat(d.recv + ' / ' + d.sent, isTcp ? 'TCP connect' : 'Packets received', d.recv === d.sent ? 'ok' : (d.recv > 0 ? 'warn' : 'bad'));
                body += stat(d.loss + '%', isTcp ? 'Port failure' : 'Packet loss', lossClass);
                body += stat(d.avg !== null ? d.avg + 'ms' : '—', isTcp ? 'Connect time' : 'Avg RTT', avgClass);
                body += stat((d.min !== null ? d.min : '—') + ' / ' + (d.max !== null ? d.max : '—') + 'ms', 'Min / Max', '');
                body += '</div>';
                if (!d.reachable) body += '<p style="color:var(--danger);text-align:center;margin-top:12px;font-size:13px">' + (isTcp ? 'Port unreachable' : 'Host unreachable') + '</p>';
            }
            document.getElementById('pingBody').innerHTML = body;
            document.getElementById('pingAgainBtn').style.display = '';
        })
        .catch(function() {
            document.getElementById('pingBody').innerHTML = '<p style="color:var(--danger);text-align:center;padding:10px">Request failed.</p>';
            document.getElementById('pingAgainBtn').style.display = '';
        });
}

function stat(value, label, cls) {
    return '<div class="ping-stat ' + cls + '"><div class="ping-stat-value">' + value + '</div><div class="ping-stat-label">' + label + '</div></div>';
}
</script>
<script src="assets/monitor.js"></script>
<script src="assets/watchlist.js"></script>
</body>
</html>
