<?php
require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('solar_cell');
$mainTab = 'solar'; $subTab = 'access-check';

require_once __DIR__ . '/includes/solar_devices.php';
require_once __DIR__ . '/includes/solar_client.php';

// ── Live check: PKCE login + power pull ─────────────────────────────────────
// This performs a real login against SMA's auth server (login.sma.energy),
// using the same PKCE OAuth2 flow the ennexOS web app uses. It only runs
// when explicitly requested (the "Check Access" button) — not on every page
// load — to avoid hammering SMA's production login with repeat traffic.
// The event/issue log lives on its own page (solar_events.php); this one
// covers login, live power, the multi-plant status list, and the monthly
// generation comparison. Every Plant's data (status + monthly-vs-average) is
// fetched up front in this one page load, so the device checkboxes in the
// Monthly Generation section can sum whichever plants are checked into one
// combined chart client-side (see solarUpdateMonthlyChart() below) — no
// fresh server round-trip / re-login per selection change.
$login          = null;
$loginError     = null;
$navTree        = [];
$navError       = null;
$statusList     = [];
$monthlyByPlant = [];
$curYear        = (int)date('Y');
$baseYears      = [$curYear - 1, $curYear - 2];

if (isset($_GET['check'])) {
    // Fetching every plant's status AND monthly comparison up front means
    // roughly (3 plants x 6 calls each) + login(3) + nav(1) ~= 22 sequential
    // API calls, well over PHP's default 30s script limit -- this page is
    // admin-only, explicitly button-triggered, so a longer allowance is safe.
    set_time_limit(180);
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

        foreach ($navTree as $n) {
            if ($n['type'] !== 'Plant') continue;
            $pid = (string)$n['id'];

            // ── Status List fields ──────────────────────────────────────────
            $detResp = solarGetPlantDetails($login['access_token'], $pid);
            $details = ($detResp['code'] === 200 && is_array($detResp['json'])) ? $detResp['json'] : [];
            // City/location field name isn't documented — check a few likely spots.
            $city = solarField($details, ['city']);
            if ($city === null && isset($details['location']) && is_array($details['location'])) {
                $city = solarField($details['location'], ['city']);
            }
            if ($city === null && isset($details['address']) && is_array($details['address'])) {
                $city = solarField($details['address'], ['city']);
            }

            $pResp = solarGetCurrentPower($login['access_token'], $pid);
            $pJson = ($pResp['code'] === 200 && is_array($pResp['json'])) ? $pResp['json'] : null;
            // Only trust a reading with a real timestamp — a null timestamp
            // alongside a numeric value is this endpoint's way of saying "not
            // applicable at this component level" rather than a genuine zero
            // (confirmed by comparing an org-level query, which came back
            // value:0/timestamp:null, against the real portal showing
            // non-zero generation for that same org at that same time).
            $pOk      = $pJson && ($pJson['timestamp'] ?? null) !== null;
            $nominalW = $pJson['max'] ?? null; // confirmed against the real portal: matches nameplate kWp

            $yResp = solarGetDailyYield($login['access_token'], $pid);

            $statusList[] = [
                'id'       => $pid,
                'name'     => $n['name'],
                'city'     => $city,
                'nominalW' => $nominalW,
                'powerW'   => $pOk ? ($pJson['value'] ?? null) : null,
                'powerRaw' => $pResp,
                'yieldWh'  => $yResp['wh'] ?? null,
                'yieldRaw' => $yResp,
                'detRaw'   => $detResp,
            ];

            // ── Monthly generation vs. historical average ───────────────────
            // Average is built only from the 1-2 prior calendar years, never
            // the current year, per how this was asked for.
            $thisYearResp = solarGetMonthlyEnergy($login['access_token'], $pid, $curYear);
            $mError   = null;
            $thisYear = null;
            if ($thisYearResp['code'] === 200) {
                $thisYear = $thisYearResp['byMonth'];
            } else {
                $mError = 'HTTP ' . $thisYearResp['code'] . ': ' . substr($thisYearResp['body'], 0, 300);
            }

            $baselinePerMonth = array_fill(1, 12, []);
            $baselineRaw = [];
            foreach ($baseYears as $by) {
                $r = solarGetMonthlyEnergy($login['access_token'], $pid, $by);
                $baselineRaw[$by] = $r;
                if ($r['code'] === 200) {
                    foreach ($r['byMonth'] as $m => $v) {
                        if ($v !== null) $baselinePerMonth[$m][] = (float)$v;
                    }
                } elseif (!$mError) {
                    $mError = "HTTP {$r['code']} (baseline year $by): " . substr($r['body'], 0, 300);
                }
            }
            $baselineAvg = [];
            foreach ($baselinePerMonth as $m => $vals) {
                $baselineAvg[$m] = $vals ? array_sum($vals) / count($vals) : null;
            }

            $monthlyByPlant[$pid] = [
                'name'        => $n['name'],
                'thisYear'    => $thisYear,
                'baselineAvg' => $baselineAvg,
                'thisYearRaw' => $thisYearResp,
                'baselineRaw' => $baselineRaw,
                'error'       => $mError,
            ];
        }
    }
}

/**
 * Turns the raw /api/v1/navigation response into a flat, depth-ordered list
 * (org > plant > device) — used to find every Plant-type node so status and
 * monthly data can be pulled for all of them. The response's exact nesting
 * isn't documented, so this handles the two shapes such tree APIs commonly
 * use — nested "children" arrays, or a flat list linked by parentId/parents
 * — and falls back to an unindented flat list if neither is recognized,
 * rather than failing.
 * Each returned row: ['id', 'name', 'type', 'depth', 'hasChildren'].
 */
function solarBuildNavTree($json): array {
    if (!is_array($json)) return [];
    $isList = ($json === array_values($json));
    $nodes  = $isList ? $json : [$json];
    if (!$nodes) return [];

    $hasNestedChildren = false;
    foreach ($nodes as $n) {
        if (is_array($n) && (isset($n['children']) || isset($n['subComponents']))) { $hasNestedChildren = true; break; }
    }

    $flat = [];

    if ($hasNestedChildren) {
        $walk = function ($list, $depth) use (&$walk, &$flat) {
            foreach ($list as $n) {
                if (!is_array($n)) continue;
                $children = $n['children'] ?? $n['subComponents'] ?? [];
                $flat[] = [
                    'id' => $n['componentId'] ?? null,
                    'name' => $n['name'] ?? ($n['componentId'] ?? '(unnamed)'),
                    'type' => $n['componentType'] ?? null,
                    'depth' => $depth,
                    'hasChildren' => !empty($children),
                ];
                if (!empty($children) && is_array($children)) $walk($children, $depth + 1);
            }
        };
        $walk($nodes, 0);
        return $flat;
    }

    // Flat list linked by parentId / parents[] (last entry = direct parent).
    $byId = [];
    foreach ($nodes as $n) {
        if (is_array($n) && isset($n['componentId'])) $byId[(string)$n['componentId']] = $n;
    }
    if ($byId && count($byId) === count($nodes)) {
        $parentOf = [];
        foreach ($nodes as $n) {
            $pid = null;
            if (isset($n['parentId'])) {
                $pid = (string)$n['parentId'];
            } elseif (isset($n['parents']) && is_array($n['parents']) && $n['parents']) {
                $last = end($n['parents']);
                $pid  = is_array($last) ? ($last['componentId'] ?? null) : null;
            }
            $parentOf[(string)$n['componentId']] = $pid;
        }
        $childrenOf = [];
        $roots = [];
        foreach ($parentOf as $id => $pid) {
            if ($pid !== null && isset($byId[$pid])) $childrenOf[$pid][] = $id;
            else $roots[] = $id;
        }
        if ($roots) {
            $walk2 = function ($ids, $depth) use (&$walk2, &$flat, $byId, $childrenOf) {
                foreach ($ids as $id) {
                    $n    = $byId[$id];
                    $kids = $childrenOf[$id] ?? [];
                    $flat[] = [
                        'id' => $id,
                        'name' => $n['name'] ?? $id,
                        'type' => $n['componentType'] ?? null,
                        'depth' => $depth,
                        'hasChildren' => !empty($kids),
                    ];
                    if ($kids) $walk2($kids, $depth + 1);
                }
            };
            $walk2($roots, 0);
            return $flat;
        }
    }

    // Unknown shape — best-effort flat, unindented list.
    foreach ($nodes as $n) {
        if (!is_array($n)) continue;
        $flat[] = [
            'id' => $n['componentId'] ?? null,
            'name' => $n['name'] ?? ($n['componentId'] ?? '(unnamed)'),
            'type' => $n['componentType'] ?? null,
            'depth' => 0,
            'hasChildren' => false,
        ];
    }
    return $flat;
}

function solarField(array $row, array $keys) {
    foreach ($keys as $k) {
        if (isset($row[$k]) && $row[$k] !== '') return $row[$k];
    }
    return null;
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
<title>Solar Portal — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
<style>
.dbg-section-title { font-size:13px; font-weight:600; color:var(--text); margin:22px 0 10px; }
.dbg-kv { display:grid; grid-template-columns:repeat(auto-fill,minmax(220px,1fr)); gap:10px 20px; padding:16px 20px; }
.dbg-kv div span.k { display:block; font-size:11px; color:var(--text-muted); }
.dbg-kv div span.v { display:block; font-size:13px; font-family:var(--mono); color:var(--text); margin-top:2px; word-break:break-all; }
.dbg-raw { background:var(--bg); border:1px solid var(--border2); border-radius:var(--radius); padding:12px; font-family:var(--mono); font-size:11px; color:var(--text-dim); overflow-x:auto; white-space:pre-wrap; word-break:break-all; }
.dbg-notice { padding:12px 20px; font-size:12px; color:var(--text-dim); border-left:3px solid var(--accent); background:rgba(0,201,106,.06); }
.dbg-notice.warn { border-left-color:#f59e0b; background:rgba(245,158,11,.08); }
</style>
</head>
<body class="admin-page">
<?php include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <div class="admin-card" style="padding:14px 20px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
        <span class="muted" style="font-family:var(--mono);font-size:12px"><?= htmlspecialchars(SOLAR_URL) ?> — <?= htmlspecialchars(maskUser(SOLAR_USER)) ?></span>
        <a href="<?= htmlspecialchars(SOLAR_URL) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="margin-left:auto">Open Sunny Portal ↗</a>
        <a href="solar.php?check=1" class="btn btn-primary btn-sm">↺ Check Access &amp; Refresh</a>
    </div>

    <div class="dbg-notice">
        Logs in via the same PKCE OAuth2 flow the ennexOS web app uses (SMA account login — not SMA's official public API),
        only when you click "Check Access &amp; Refresh". The live power endpoint is documented; the monthly-comparison
        and status-list yield/city calls below aren't, so their raw responses are always shown so nothing false is
        presented as fact. Ongoing issues / event log moved to its own tab.
    </div>

    <?php if (!isset($_GET['check'])): ?>
        <div class="empty-state small" style="margin-top:16px"><p>Click "Check Access &amp; Refresh" to log in and pull live power output and event data.</p></div>

    <?php elseif ($loginError): ?>
        <div class="dbg-section-title">Login</div>
        <div class="admin-card" style="padding:0;overflow:hidden">
            <div class="empty-state small"><p style="color:var(--danger)"><?= htmlspecialchars($loginError) ?></p></div>
        </div>

    <?php else: ?>

        <?php if (!$statusList): ?>
            <div class="admin-card" style="padding:0;overflow:hidden">
                <div class="empty-state small"><p style="color:var(--danger)"><?= htmlspecialchars($navError ?? 'No plants found on this account.') ?></p></div>
            </div>
        <?php else: ?>
        <?php
            $totalNominal = 0; $totalPower = 0; $totalYield = 0;
            $hasNominal = false; $hasPower = false; $hasYield = false;
            foreach ($statusList as $s) {
                if ($s['nominalW'] !== null) { $totalNominal += (float)$s['nominalW']; $hasNominal = true; }
                if ($s['powerW']   !== null) { $totalPower   += (float)$s['powerW'];   $hasPower   = true; }
                if ($s['yieldWh']  !== null) { $totalYield   += (float)$s['yieldWh'];  $hasYield   = true; }
            }
        ?>
        <div class="dbg-section-title" style="display:flex;align-items:baseline;gap:18px;flex-wrap:wrap">
            <span>Status List</span>
            <span class="muted" style="font-weight:400;font-size:12px">
                <?= count($statusList) ?> system<?= count($statusList) !== 1 ? 's' : '' ?>
                &nbsp;·&nbsp; <?= $hasNominal ? htmlspecialchars(number_format($totalNominal / 1000, 2)) . ' kWp nominal' : 'nominal n/a' ?>
                &nbsp;·&nbsp; <?= $hasPower ? htmlspecialchars(number_format($totalPower / 1000, 2)) . ' kW now' : 'current n/a' ?>
                &nbsp;·&nbsp; <?= $hasYield ? htmlspecialchars(number_format($totalYield / 1000, 2)) . ' kWh today' : 'yield n/a' ?>
            </span>
        </div>
        <div class="admin-card" style="padding:0;overflow:hidden">
            <div style="overflow-x:auto">
            <table class="log-table">
                <thead><tr>
                    <th style="text-align:center">Status</th>
                    <th>System name</th>
                    <th>City</th>
                    <th style="text-align:right">Nominal PV power</th>
                    <th style="text-align:right">PV Power (now)</th>
                    <th style="text-align:right">Yield (today)</th>
                </tr></thead>
                <tbody>
                <?php foreach ($statusList as $s): ?>
                    <tr>
                        <td style="text-align:center">
                            <span title="<?= $s['powerRaw']['code'] === 200 && ($s['powerRaw']['json']['timestamp'] ?? null) !== null ? 'Live reading available' : 'No live reading' ?>"
                                  style="display:inline-block;width:9px;height:9px;border-radius:50%;background:<?= ($s['powerRaw']['code'] === 200 && ($s['powerRaw']['json']['timestamp'] ?? null) !== null) ? 'var(--accent)' : 'var(--text-muted)' ?>"></span>
                        </td>
                        <td><?= htmlspecialchars($s['name']) ?></td>
                        <td class="muted"><?= $s['city'] ? htmlspecialchars((string)$s['city']) : '—' ?></td>
                        <td style="text-align:right" class="log-duration"><?= $s['nominalW'] !== null ? htmlspecialchars(number_format((float)$s['nominalW'] / 1000, 2)) . ' kWp' : '—' ?></td>
                        <td style="text-align:right" class="log-duration"><?= $s['powerW'] !== null ? htmlspecialchars(number_format((float)$s['powerW'] / 1000, 2)) . ' kW' : '—' ?></td>
                        <td style="text-align:right" class="log-duration"><?= $s['yieldWh'] !== null ? htmlspecialchars(number_format((float)$s['yieldWh'] / 1000, 2)) . ' kWh' : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div style="padding:14px 20px">
                <div class="dbg-notice" style="border-radius:var(--radius)">
                    "Nominal PV power" is read from the live-power endpoint's <code>max</code> field, which matched the
                    real portal's nameplate capacity exactly when checked (136.15 kWp). "Yield (today)" comes from an
                    undocumented measurements endpoint — expand a row's raw response below if a number here looks off.
                </div>
                <details style="margin-top:10px">
                    <summary class="muted" style="cursor:pointer;font-size:12px">Raw per-system responses (for verification)</summary>
                    <?php foreach ($statusList as $s): ?>
                        <div class="dbg-section-title" style="margin:14px 0 6px;font-size:12px"><?= htmlspecialchars($s['name']) ?> — componentId <?= htmlspecialchars($s['id']) ?></div>
                        <div class="dbg-raw">plant details: <?= htmlspecialchars(json_encode($s['detRaw']['json'] ?? $s['detRaw']['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?>

power: <?= htmlspecialchars(json_encode($s['powerRaw']['json'] ?? $s['powerRaw']['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?>

yield: <?= htmlspecialchars(json_encode($s['yieldRaw']['json'] ?? $s['yieldRaw']['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></div>
                    <?php endforeach; ?>
                </details>
            </div>
        </div>

        <?php if ($monthlyByPlant): ?>
        <?php
            // Normalize every plant's data to a plain 12-slot array (null for
            // months with no reading, or for a plant whose fetch failed
            // entirely) so the client-side combiner below never has to guess.
            $monthlyJsForJs = [];
            foreach ($monthlyByPlant as $pid => $md) {
                $ty = [];
                $ba = [];
                for ($m = 1; $m <= 12; $m++) {
                    $ty[] = $md['thisYear']    !== null ? ($md['thisYear'][$m]    ?? null) : null;
                    $ba[] = $md['baselineAvg'] !== null ? ($md['baselineAvg'][$m] ?? null) : null;
                }
                $monthlyJsForJs[$pid] = ['name' => $md['name'], 'thisYear' => $ty, 'baselineAvg' => $ba];
            }
        ?>
        <div class="dbg-section-title" style="display:block">
            <div style="margin-bottom:8px">Monthly Generation vs. Historical Average</div>
            <div class="muted" style="font-weight:400;font-size:12px;display:flex;align-items:center;gap:14px;flex-wrap:wrap">
                <span>Devices:</span>
                <?php foreach ($monthlyByPlant as $pid => $md): ?>
                    <label style="display:flex;align-items:center;gap:5px;cursor:pointer;font-weight:400">
                        <input type="checkbox" class="monthly-plant-checkbox" value="<?= htmlspecialchars($pid) ?>" onchange="solarUpdateMonthlyChart()" checked>
                        <?= htmlspecialchars($md['name']) ?>
                    </label>
                <?php endforeach; ?>
                <span>— checked devices are summed into one combined chart below; all <?= count($monthlyByPlant) ?> plants' data is already loaded, so this never reloads the page or logs in again.</span>
            </div>
        </div>

        <div class="admin-card" style="padding:0;overflow:hidden">
            <div style="padding:16px 20px">
                <div style="display:flex;gap:16px;font-size:11px;color:var(--text-dim);margin-bottom:10px">
                    <span><span style="display:inline-block;width:10px;height:10px;background:var(--accent);border-radius:2px;margin-right:5px;vertical-align:middle"></span><?= $curYear ?> (this year)</span>
                    <span><span style="display:inline-block;width:10px;height:10px;background:var(--text-muted);border-radius:2px;margin-right:5px;vertical-align:middle"></span>Avg of <?= implode(' &amp; ', $baseYears) ?></span>
                </div>
                <div id="monthlyBars"></div>
            </div>
            <table class="log-table">
                <thead><tr><th>Month</th><th style="text-align:right">This Year (kWh)</th><th style="text-align:right">Avg <?= implode('–', $baseYears) ?> (kWh)</th><th style="text-align:right">Δ</th></tr></thead>
                <tbody id="monthlyTableBody"></tbody>
            </table>
            <div style="padding:14px 20px">
                <div class="dbg-notice" style="border-radius:var(--radius)">
                    Uses an undocumented endpoint (<code>resolution: "OneMonth"</code>, guessed by analogy with the
                    confirmed-working daily-yield call — SMA APIs commonly use this OneX naming, but it hasn't been
                    directly confirmed). Each checked device's monthly total is summed month-by-month before
                    comparing to the average — a month is only blank ("—") if <em>none</em> of the checked devices
                    have a reading for it. The average is built only from <?= implode(' and ', $baseYears) ?> —
                    <?= $curYear ?> itself is never included in the average, as asked.
                </div>
                <details style="margin-top:10px">
                    <summary class="muted" style="cursor:pointer;font-size:12px">Raw per-device responses (for verification)</summary>
                    <?php foreach ($monthlyByPlant as $pid => $md): ?>
                        <div class="dbg-section-title" style="margin:14px 0 6px;font-size:12px"><?= htmlspecialchars($md['name']) ?> — componentId <?= htmlspecialchars($pid) ?></div>
                        <div class="dbg-raw"><?= htmlspecialchars($curYear) ?>: <?= htmlspecialchars(json_encode($md['thisYearRaw']['json'] ?? $md['thisYearRaw']['body'] ?? null, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?>

                        <?php foreach ($md['baselineRaw'] as $by => $r): ?>
<?= htmlspecialchars((string)$by) ?>: <?= htmlspecialchars(json_encode($r['json'] ?? $r['body'] ?? null, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?>

                        <?php endforeach; ?></div>
                    <?php endforeach; ?>
                </details>
            </div>
        </div>

        <script>
        var solarMonthlyData = <?= json_encode($monthlyJsForJs, JSON_UNESCAPED_SLASHES) ?>;
        var solarMonthNames = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

        function solarUpdateMonthlyChart() {
            var checked = [];
            document.querySelectorAll('.monthly-plant-checkbox:checked').forEach(function (cb) {
                if (solarMonthlyData[cb.value]) checked.push(solarMonthlyData[cb.value]);
            });

            var cur = [], avg = [];
            for (var m = 0; m < 12; m++) {
                var curSum = null, avgSum = null;
                checked.forEach(function (plant) {
                    if (plant.thisYear[m] !== null) { curSum = (curSum === null ? 0 : curSum) + plant.thisYear[m]; }
                    if (plant.baselineAvg[m] !== null) { avgSum = (avgSum === null ? 0 : avgSum) + plant.baselineAvg[m]; }
                });
                cur.push(curSum);
                avg.push(avgSum);
            }

            var maxVal = 0.001;
            cur.concat(avg).forEach(function (v) { if (v !== null && v > maxVal) maxVal = v; });

            var barsHtml = '';
            var rowsHtml = '';
            for (var i = 0; i < 12; i++) {
                var c = cur[i], a = avg[i];
                var curPct = c !== null ? Math.max(2, Math.round((c / maxVal) * 100)) : 0;
                var avgPct = a !== null ? Math.max(2, Math.round((a / maxVal) * 100)) : 0;
                var delta = (c !== null && a !== null && a > 0) ? ((c - a) / a) * 100 : null;
                var deltaHtml = delta !== null
                    ? '<span style="color:' + (delta >= 0 ? 'var(--accent)' : 'var(--danger)') + '">' + (delta >= 0 ? '+' : '') + Math.round(delta) + '%</span>'
                    : '';
                var deltaHtmlTable = delta !== null
                    ? '<span style="color:' + (delta >= 0 ? 'var(--accent)' : 'var(--danger)') + '">' + (delta >= 0 ? '+' : '') + delta.toFixed(1) + '%</span>'
                    : '—';

                barsHtml += '<div style="display:grid;grid-template-columns:40px 1fr 90px;align-items:center;gap:10px;margin-bottom:8px">'
                    + '<div class="muted" style="font-size:12px">' + solarMonthNames[i] + '</div>'
                    + '<div>'
                    + '<div style="background:var(--bg);border-radius:3px;overflow:hidden;height:8px;margin-bottom:3px"><div style="width:' + curPct + '%;background:var(--accent);height:100%"></div></div>'
                    + '<div style="background:var(--bg);border-radius:3px;overflow:hidden;height:8px"><div style="width:' + avgPct + '%;background:var(--text-muted);height:100%"></div></div>'
                    + '</div>'
                    + '<div style="font-size:11px;font-family:var(--mono);text-align:right;color:var(--text-dim)">' + (c !== null ? (c / 1000).toFixed(1) + 'k' : '—') + ' ' + deltaHtml + '</div>'
                    + '</div>';

                rowsHtml += '<tr>'
                    + '<td>' + solarMonthNames[i] + '</td>'
                    + '<td style="text-align:right" class="log-duration">' + (c !== null ? (c / 1000).toFixed(2) : '—') + '</td>'
                    + '<td style="text-align:right" class="log-duration muted">' + (a !== null ? (a / 1000).toFixed(2) : '—') + '</td>'
                    + '<td style="text-align:right" class="log-duration">' + deltaHtmlTable + '</td>'
                    + '</tr>';
            }

            var barsEl = document.getElementById('monthlyBars');
            var bodyEl = document.getElementById('monthlyTableBody');
            if (checked.length === 0) {
                barsEl.innerHTML = '<p class="muted" style="font-size:12px">No devices checked.</p>';
                bodyEl.innerHTML = '';
            } else {
                barsEl.innerHTML = barsHtml;
                bodyEl.innerHTML = rowsHtml;
            }
        }
        solarUpdateMonthlyChart();
        </script>

        <?php else: ?>
        <div class="dbg-section-title">Monthly Generation vs. Historical Average</div>
        <div class="admin-card" style="padding:0;overflow:hidden">
            <div class="empty-state small"><p>No plant data available.</p></div>
        </div>
        <?php endif; ?>


        <?php endif; ?>


    <?php endif; ?>

</div>
<script src="assets/monitor.js"></script>
</body>
</html>
