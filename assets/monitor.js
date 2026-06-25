'use strict';

(function () {
    var POLL_MS      = 30000; // normal interval (all cameras online)
    var RETRY_MS     = 10000; // faster retry when any camera is offline
    var offlineSince = {};    // id → JS timestamp (ms) when first detected offline
    var prevStatuses = {};    // id → bool|null (null = not yet known)
    var notifReady   = false; // true once permission is granted

    // ── Notifications ────────────────────────────────────────────────────────
    function initNotif() {
        if (!('Notification' in window)) return;
        if (Notification.permission === 'granted') notifReady = true;
        updateBellBtn();
    }

    window.requestNotifPermission = function () {
        if (!('Notification' in window)) return;
        if (Notification.permission === 'granted') { notifReady = true; updateBellBtn(); return; }
        Notification.requestPermission().then(function (p) {
            notifReady = (p === 'granted');
            updateBellBtn();
        });
    };

    function updateBellBtn() {
        var btn = document.getElementById('notifBtn');
        if (!btn) return;
        var granted = ('Notification' in window) && Notification.permission === 'granted';
        btn.title       = granted ? 'Notifications enabled' : 'Click to enable camera notifications';
        btn.style.color = granted ? 'var(--accent)' : '';
        btn.style.opacity = granted ? '1' : '0.5';
    }

    function notify(title, body) {
        if (!notifReady || Notification.permission !== 'granted') return;
        try { new Notification(title, { body: body }); } catch (e) {}
    }
    window.pushNotif = notify;

    // ── Polling ──────────────────────────────────────────────────────────────
    function scheduleNext(hasOffline) {
        setTimeout(poll, hasOffline ? RETRY_MS : POLL_MS);
    }

    function poll() {
        fetch('check_status.php?t=' + Date.now())
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) { scheduleNext(false); return; }
                var hasOffline = apply(data.statuses, data.offline_since || {});
                scheduleNext(hasOffline);
            })
            .catch(function () { scheduleNext(false); });
    }

    // Returns true if any camera is offline (drives retry interval)
    function apply(statuses, serverSince) {
        var offline = 0, total = 0;

        Object.keys(statuses).forEach(function (id) {
            total++;
            var online = statuses[id];
            if (!online) offline++;

            // Resolve camera name from DOM for notifications
            var card    = document.getElementById('card-' + id);
            var nameEl  = card ? card.querySelector('.status-card-name') : null;
            var camName = nameEl ? nameEl.textContent.trim() : id;

            // Status transitions → notify
            if (id in prevStatuses && prevStatuses[id] !== null) {
                if (prevStatuses[id] && !online) {
                    notify('Camera Offline', camName + ' is no longer reachable');
                } else if (!prevStatuses[id] && online) {
                    notify('Camera Recovered', camName + ' is back online');
                }
            }
            prevStatuses[id] = online;

            // Status dot
            var dot = document.getElementById('status-' + id);
            if (dot) dot.className = 'cam-status ' + (online ? 'online' : 'offline');

            // Status card border
            if (card) card.classList.toggle('offline', !online);

            // "Offline since" label
            var sinceEl = document.getElementById('since-' + id);
            if (sinceEl) {
                if (!online) {
                    if (!offlineSince[id]) {
                        offlineSince[id] = serverSince[id]
                            ? new Date(serverSince[id].replace(' ', 'T')).getTime()
                            : Date.now();
                    }
                    sinceEl.textContent = 'Offline since ' + hhmm(offlineSince[id]);
                } else {
                    sinceEl.textContent = '';
                    delete offlineSince[id];
                }
            }
        });

        badge(offline, total);
        return offline > 0;
    }

    function badge(offline, total) {
        var el = document.getElementById('globalOfflineBadge');
        if (!el) return;
        if (total === 0) { el.textContent = ''; el.className = 'global-badge'; return; }
        if (offline === 0) {
            el.textContent = 'All ' + total + ' online';
            el.className = 'global-badge online';
        } else {
            el.textContent = offline + ' / ' + total + ' offline';
            el.className = 'global-badge offline';
        }
    }

    function hhmm(ts) {
        var d = new Date(ts);
        return d.getHours().toString().padStart(2, '0') + ':' + d.getMinutes().toString().padStart(2, '0');
    }

    // ── NVR time display on recorder headers ─────────────────────────────────
    // Individual camera IPs are not accessible on port 80 from this server,
    // so we show the NVR clock on each recorder group header instead.
    function pollTimes() {
        var ids = window._recorderIds;
        if (!ids || !ids.length) return;
        ids.forEach(function (recId) {
            fetch('check_time.php?rec_id=' + encodeURIComponent(recId) + '&t=' + Date.now())
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d.ok) applyNvrTime(recId, d.nvr); })
                .catch(function () {});
        });
        setTimeout(pollTimes, 5 * 60 * 1000);
    }

    function applyNvrTime(recId, nvr) {
        var el = document.getElementById('rectime-' + recId);
        if (!el || !nvr || !nvr.ok) return;
        var abs   = Math.abs(nvr.offset_sec);
        var color = abs <= 30 ? 'var(--accent)' : (abs <= 300 ? '#ffaa00' : 'var(--danger)');
        var time  = nvr.time.split(' ')[1];
        var diffText, diffColor;
        if (abs <= 2) {
            diffText  = 'on time';
            diffColor = 'var(--accent)';
        } else if (nvr.offset_sec > 0) {
            diffText  = '−' + abs + 's';   // device is behind
            diffColor = color;
        } else {
            diffText  = '+' + abs + 's';        // device is ahead
            diffColor = color;
        }
        el.innerHTML = '<span style="color:var(--text-muted)">' + time + '</span>'
                     + ' <span style="color:' + diffColor + ';font-weight:600">' + diffText + '</span>';
    }

    initNotif();
    poll();       // immediate first status check
    pollTimes();  // immediate first time check, self-schedules every 5 min
}());
