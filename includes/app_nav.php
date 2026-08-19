<?php
// Unified app navigation.
// Set $mainTab ('security'|'car'|'admin') and $subTab before including.
?>
<header class="app-header">
    <a href="dashboard.php" class="app-logo" style="text-decoration:none;color:inherit">
        <svg width="24" height="24" viewBox="0 0 48 48" fill="none">
            <circle cx="24" cy="24" r="24" fill="#00ff88" fill-opacity=".15"/>
            <path d="M12 18l6-4h12l6 4v12l-6 4H18l-6-4V18z" stroke="#00ff88" stroke-width="2" fill="none"/>
            <circle cx="24" cy="24" r="5" fill="#00ff88"/>
        </svg>
        SecureCam
    </a>

    <div class="app-main-tabs">
        <?php if (hasPermission('security_cam')): ?>
        <a href="liveview.php" class="main-tab <?= ($mainTab ?? '') === 'security' ? 'active' : '' ?>">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            Security
        </a>
        <?php endif; ?>
        <?php if (hasPermission('car_cam')): ?>
        <a href="car_camera.php" class="main-tab car-tab <?= ($mainTab ?? '') === 'car' ? 'active' : '' ?>">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 5v3h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
            Car Camera
        </a>
        <?php endif; ?>
        <?php if (hasPermission('solar_cell')): ?>
        <a href="solar.php" class="main-tab <?= ($mainTab ?? '') === 'solar' ? 'active' : '' ?>">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
            Solar
        </a>
        <?php endif; ?>
        <?php if (isAdmin()): ?>
        <a href="admin.php" class="main-tab <?= ($mainTab ?? '') === 'admin' ? 'active' : '' ?>">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
            Admin
        </a>
        <?php endif; ?>
    </div>

    <div class="app-header-right">
        <button class="btn btn-ghost btn-sm notif-btn" id="notifBtn"
            onclick="if(typeof requestNotifPermission==='function')requestNotifPermission()"
            title="Enable camera notifications" style="opacity:.5;padding:5px 8px;line-height:1">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        </button>
        <span id="globalOfflineBadge" class="global-badge"></span>
        <a href="logout.php" class="btn btn-ghost btn-sm">Sign Out</a>
    </div>
</header>

<nav class="app-sub-nav">
    <?php $mt = $mainTab ?? ''; $st = $subTab ?? ''; ?>
    <?php if ($mt === 'security'):
        // Count watchlist events since the user last viewed the log
        $_wlBadge = 0;
        if (file_exists(CONFIG_DIR . 'watchlist_log.json')) {
            $_lastViewed = $_SESSION['watchlist_last_viewed'] ?? null;
            if ($_lastViewed) {
                $_wlLog = json_decode(file_get_contents(CONFIG_DIR . 'watchlist_log.json'), true) ?: [];
                foreach ($_wlLog as $_e) {
                    if (isset($_e['time']) && $_e['time'] > $_lastViewed) $_wlBadge++;
                }
            }
        }
    ?>
        <a href="liveview.php"      class="sub-tab <?= $st === 'liveview'      ? 'active' : '' ?>">Live View</a>
        <a href="daily_capture.php" class="sub-tab <?= $st === 'snapshots'     ? 'active' : '' ?>">Snapshots</a>
        <a href="log.php"           class="sub-tab <?= $st === 'log'           ? 'active' : '' ?>">Offline Log</a>
        <a href="watchlist_log.php" class="sub-tab <?= $st === 'watchlist-log' ? 'active' : '' ?>">Watchlist Log<span class="nav-badge" id="wlLogBadge"<?= $_wlBadge < 1 ? ' style="display:none"' : '' ?>><?= min($_wlBadge, 99) ?></span></a>
        <a href="sec_report.php"    class="sub-tab <?= $st === 'sec-report'    ? 'active' : '' ?>">Report</a>
    <?php elseif ($mt === 'car'): ?>
        <a href="car_camera.php"     class="sub-tab <?= $st === 'overview'      ? 'active' : '' ?>">Overview</a>
        <a href="car_capture.php"    class="sub-tab <?= $st === 'car-snapshots' ? 'active' : '' ?>">Snapshots</a>
        <a href="car_log.php"        class="sub-tab <?= $st === 'car-log'       ? 'active' : '' ?>">Offline Log</a>
        <a href="car_rec_health.php" class="sub-tab <?= $st === 'rec-health'    ? 'active' : '' ?>">Rec. Health</a>
        <a href="car_report.php"     class="sub-tab <?= $st === 'car-report'    ? 'active' : '' ?>">Report</a>
        <a href="car_debug.php"      class="sub-tab <?= $st === 'debug'         ? 'active' : '' ?>">Debug</a>
    <?php elseif ($mt === 'solar'): ?>
        <a href="solar.php" class="sub-tab <?= $st === 'access-check' ? 'active' : '' ?>">Access Check</a>
        <a href="solar_events.php" class="sub-tab <?= $st === 'events' ? 'active' : '' ?>">Ongoing Issues</a>
    <?php elseif ($mt === 'admin'): ?>
        <a href="admin.php"         class="sub-tab <?= $st === 'cameras'   ? 'active' : '' ?>">Cameras</a>
        <a href="car_admin.php"     class="sub-tab <?= $st === 'car-cameras' ? 'active' : '' ?>">Car Cameras</a>
        <a href="users.php"         class="sub-tab <?= $st === 'users'     ? 'active' : '' ?>">Users</a>
        <a href="line_admin.php"    class="sub-tab <?= $st === 'line'      ? 'active' : '' ?>">LINE</a>
        <a href="login_log.php"     class="sub-tab <?= $st === 'login-log' ? 'active' : '' ?>">Login Log</a>
        <a href="storage.php"       class="sub-tab <?= $st === 'storage'   ? 'active' : '' ?>">Storage</a>
        <a href="server_monitor.php" class="sub-tab <?= $st === 'cli-setup' ? 'active' : '' ?>">CLI Setup</a>
    <?php endif; ?>
</nav>
