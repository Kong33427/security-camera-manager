<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('solar_cell');
$mainTab = 'solar'; $subTab = 'events';

require_once __DIR__ . '/includes/solar_devices.php';
require_once __DIR__ . '/includes/solar_client.php';

// ── Live check: PKCE login + event log pull ─────────────────────────────────
// Same PKCE OAuth2 login as solar.php (the power/status/monthly tab) — only
// runs when "Check Access & Refresh" is clicked, not on every page load, to
// avoid hammering SMA's production login with repeat traffic. This is the
// "Ongoing Issues / Event Log" section split out to its own tab. It calls
// POST /customermessages/search, which isn't part of SMA's public
// documentation, so its raw response is always shown alongside any parsed
// view so nothing false is presented as fact.
$login       = null;
$loginError  = null;
$plantName   = null;
$navTree     = [];
$navError    = null;
$componentId = null;
$events      = null;
$eventsRows  = null;
$eventsError = null;

if (isset($_GET['check'])) {
    try {
        $login = solarLogin(SOLAR_USER, SOLAR_PASS);
    } catch (SolarApiException $e) {
        $loginError = $e->getMessage();
    }

    if ($login) {
        $navResp = solarGetNavigation($login['access_token']);
        if ($navResp['code'] === 200 && is_array($navResp['json'])) {
            $navTree = solarBuildNavTree($navResp['json']);
        } else {
            $navError = 'HTTP ' . $navResp['code'] . ': ' . substr($navResp['body'], 0, 300);
        }

        // Selected device/plant: whatever's in ?component= (no picker UI on
        // this page — the filter sidebar was removed — but the param still
        // works if linked to directly), else the first Plant-type node in
        // the tree, else just the first node at all.
        $requested  = $_GET['component'] ?? null;
        $navTreeIds = array_map('strval', array_column($navTree, 'id'));
        if ($requested !== null && in_array((string)$requested, $navTreeIds, true)) {
            $componentId = (string)$requested;
        } else {
            foreach ($navTree as $n) {
                if ($n['type'] === 'Plant') { $componentId = (string)$n['id']; break; }
            }
            if ($componentId === null && $navTree) $componentId = (string)$navTree[0]['id'];
            if ($componentId === null) $componentId = solarDiscoverPlant($login['access_token']);
        }

        if ($componentId) {
            $plantName = solarGetPlantName($login['access_token'], $componentId);

            $events = solarGetEventLog($login['access_token'], $componentId, 30);
            if ($events['code'] === 200 && is_array($events['json'])) {
                $list = $events['json'];
                // Unwrap common envelope shapes defensively — shape is unconfirmed.
                if (isset($list['items']) && is_array($list['items']))       $list = $list['items'];
                elseif (isset($list['logs']) && is_array($list['logs']))     $list = $list['logs'];
                elseif (isset($list['messages']) && is_array($list['messages'])) $list = $list['messages'];
                if (is_array($list) && $list && isset($list[0]) && is_array($list[0])) {
                    $eventsRows = $list;
                }
            } else {
                $eventsError = 'HTTP ' . $events['code'] . ': ' . substr($events['body'], 0, 300);
            }
        } else {
            $eventsError = 'Logged in, but could not discover a plant (no accessible plant on this account?).';
        }
    }
}

function solarField(array $row, array $keys) {
    foreach ($keys as $k) {
        if (isset($row[$k]) && $row[$k] !== '') return $row[$k];
    }
    return null;
}

// Maps a raw traceLevel value to the same three-tier severity ennexOS's own
// "Event monitor" page uses (blue info / amber warning / red error). The
// exact raw values traceLevel takes aren't documented, so this matches
// broadly (numeric or string) and falls back to a neutral dot rather than
// guessing wrong.
function solarLevelIcon($level): array {
    $v = strtolower(trim((string)$level));
    $errorVals   = ['error', 'disturbance', 'fault', 'critical', '3', '4'];
    $warningVals = ['warning', 'warn', '2'];
    $infoVals    = ['info', 'information', '0', '1'];
    if (in_array($v, $errorVals, true))   return ['bg' => '#e04040', 'glyph' => '!', 'label' => 'Error',   'shape' => 'circle'];
    if (in_array($v, $warningVals, true)) return ['bg' => '#e8a020', 'glyph' => '!', 'label' => 'Warning', 'shape' => 'triangle'];
    if (in_array($v, $infoVals, true))    return ['bg' => '#2f7fe0', 'glyph' => 'i', 'label' => 'Info',    'shape' => 'circle'];
    return ['bg' => 'var(--text-muted)', 'glyph' => '?', 'label' => (string)$level, 'shape' => 'circle'];
}

// Formats a raw timestamp (epoch seconds/ms, or an ISO 8601 string like
// "2026-07-19T09:43:08.085Z") into a readable local date/time, converted
// from UTC to the plant's local timezone (Asia/Bangkok — BCF Group is
// Thailand-based) rather than showing the raw UTC string verbatim.
function solarFormatTimestamp($raw): string {
    if ($raw === null || $raw === '') return '—';
    try {
        if (is_numeric($raw)) {
            $sec = (float)$raw > 1e12 ? ((float)$raw / 1000) : (float)$raw;
            $dt = new DateTime('@' . (int)$sec);
        } else {
            $dt = new DateTime((string)$raw);
        }
        $dt->setTimezone(new DateTimeZone('Asia/Bangkok'));
        return $dt->format('d/m/Y h:i:s A');
    } catch (Exception $e) {
        return (string)$raw;
    }
}

function maskUser(string $u): string {
    $at = strpos($u, '@');
    if ($at === false) return substr($u, 0, 2) . str_repeat('•', max(strlen($u) - 2, 0));
    $name = substr($u, 0, $at);
    $domain = substr($u, $at);
    $visible = substr($name, 0, 2);
    return $visible . str_repeat('•', max(strlen($name) - 2, 0)) . $domain;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Solar Ongoing Issues — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
<style>
.dbg-section-title { font-size:13px; font-weight:600; color:var(--text); margin:22px 0 10px; }
.dbg-raw { background:var(--bg); border:1px solid var(--border2); border-radius:var(--radius); padding:12px; font-family:var(--mono); font-size:11px; color:var(--text-dim); overflow-x:auto; white-space:pre-wrap; word-break:break-all; }
.dbg-notice { padding:12px 20px; font-size:12px; color:var(--text-dim); border-left:3px solid var(--accent); background:rgba(0,201,106,.06); }
.event-type-icon {
    display:inline-flex; align-items:center; justify-content:center;
    width:22px; height:22px; color:#fff;
    font-size:12px; font-weight:700; font-style:italic; font-family:Georgia,serif; line-height:1;
    cursor:default;
}
.event-type-circle   { border-radius:50%; }
.event-type-triangle { clip-path:polygon(50% 6%, 96% 94%, 4% 94%); padding-top:5px; box-sizing:border-box; }
.event-monitor-table th, .event-monitor-table td { white-space:nowrap; }
.event-monitor-table td:nth-child(7) { white-space:normal; min-width:200px; }
</style>
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="admin-card" style="padding:14px 20px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <span class="muted" style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars(SOLAR_URL) ?> — <?= htmlspecialchars(maskUser(SOLAR_USER)) ?></span>
        <a href="<?= htmlspecialchars(SOLAR_URL) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="margin-left:auto">Open Sunny Portal ↗</a>
        <a href="solar_events.php?check=1" class="btn btn-primary btn-sm">↺ Check Access &amp; Refresh</a>
    </div>

    <div class="dbg-notice">
        Logs in via the same PKCE OAuth2 flow the ennexOS web app uses (SMA account login — not SMA's official public API),
        only when you click "Check Access &amp; Refresh". This endpoint (<code>customermessages/search</code>) isn't part
        of SMA's public documentation, so its raw response is always shown so nothing false is presented as fact.
    </div>

    <?php if (!isset($_GET['check'])): ?>
        <div class="empty-state small" style="margin-top:16px"><p>Click "Check Access &amp; Refresh" to log in and pull the event log.</p></div>

    <?php elseif ($loginError): ?>
        <div class="dbg-section-title">Login</div>
        <div class="admin-card" style="padding:0;overflow:hidden">
            <div class="empty-state small"><p style="color:var(--danger)"><?= htmlspecialchars($loginError) ?></p></div>
        </div>

    <?php else: ?>

        <div class="muted" style="font-size:12px;margin-bottom:10px;font-family:var(--mono)">
            Selected: <?= htmlspecialchars($plantName ?? '(unnamed)') ?> — componentId <?= htmlspecialchars((string)($componentId ?? '—')) ?>
        </div>

        <div class="dbg-section-title">Ongoing Issues / Event Log (last 30 days)</div>
        <div class="admin-card" style="padding:0;overflow:hidden">
            <?php if ($eventsError): ?>
                <div class="empty-state small"><p style="color:var(--danger)"><?= htmlspecialchars($eventsError) ?></p></div>
            <?php elseif ($eventsRows): ?>
                <div style="overflow-x:auto">
                <table class="log-table event-monitor-table">
                    <thead><tr><th>System</th><th>Time</th><th>Device</th><th style="text-align:center">Event type</th><th>Category</th><th>Event ID</th><th>Event</th></tr></thead>
                    <tbody>
                    <?php foreach ($eventsRows as $row):
                        // Field names read from the ennexOS app's own compiled source — see
                        // solarGetEventLog() — with generic fallbacks in case of drift.
                        $system   = solarField($row, ['plantName', 'deviceOrPlantName']);
                        $device   = solarField($row, ['deviceName', 'plantName', 'deviceOrPlantName']);
                        $category = solarField($row, ['translatedCategory', 'messageGroupTag', 'category']);
                        $eventId  = solarField($row, ['messageId', 'code', 'eventCode', 'messageCode', 'errorCode']);
                        $time     = solarField($row, ['timestamp', 'time', 'date', 'dateTime']);
                        $icon     = solarLevelIcon(solarField($row, ['traceLevel', 'level', 'severity']));
                        // No raw "message text" field exists — the real UI composes it
                        // client-side from translation keys. Assemble what we have instead.
                        $msgParts = array_filter([
                            solarField($row, ['eventType']),
                            solarField($row, ['eventTypeExtension']),
                        ], function ($v) { return $v !== null && $v !== '' && $v !== 'None'; });
                        $event = $msgParts ? implode(' — ', $msgParts) : solarField($row, ['message', 'text', 'description', 'name']);

                        $timeDisplay = solarFormatTimestamp($time);
                    ?>
                        <tr>
                            <td class="muted"><?= htmlspecialchars((string)($system ?? '—')) ?></td>
                            <td class="log-time"><?= htmlspecialchars($timeDisplay) ?></td>
                            <td class="muted"><?= htmlspecialchars((string)($device ?? '—')) ?></td>
                            <td style="text-align:center">
                                <span class="event-type-icon event-type-<?= $icon['shape'] ?>" style="background:<?= $icon['bg'] ?>" title="<?= htmlspecialchars($icon['label']) ?>"><?= htmlspecialchars($icon['glyph']) ?></span>
                            </td>
                            <td><?= htmlspecialchars((string)($category ?? '—')) ?></td>
                            <td class="log-duration"><?= htmlspecialchars((string)($eventId ?? '—')) ?></td>
                            <td><?= htmlspecialchars((string)($event ?? '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php else: ?>
                <div class="empty-state small"><p>No events parsed (either none in range, or the response shape didn't match what this integration expects — see raw response below).</p></div>
            <?php endif; ?>
            <?php if ($events): ?>
            <div style="padding:0 20px 16px">
                <details>
                    <summary class="muted" style="cursor:pointer;font-size:12px">Raw Response (unverified endpoint — for manual confirmation)</summary>
                    <div class="dbg-raw" style="margin-top:8px"><?= htmlspecialchars($events['body'] ?: '(empty body)') ?></div>
                </details>
            </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>

</div>
<script src="assets/monitor.js"></script>
</body>
</html>
