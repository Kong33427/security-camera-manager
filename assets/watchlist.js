'use strict';

(function () {
    var watchIds    = [];   // camera IDs currently on watchlist
    var intervalMs  = 15000;
    var pollTimer   = null;
    var changeFlags = {};   // id → true while change alert is active
    var lastCheck   = null;

    // ── Bootstrap ────────────────────────────────────────────────────────────
    function init() {
        fetch('watchlist.php?t=' + Date.now())
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) return;
                watchIds   = d.watchlist.cameras   || [];
                intervalMs = Math.max(10000, (d.watchlist.interval || 60) * 1000);
                applyWatchedState();
                scheduleNext();
                updateSummary();
            })
            .catch(function () {});
    }

    // ── Toggle a single camera on/off the watchlist ───────────────────────────
    window.toggleWatchlist = function (id) {
        var isWatched = watchIds.indexOf(id) !== -1;
        var action    = isWatched ? 'remove' : 'add';

        fetch('watchlist.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: action, camera_id: id }),
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) return;
                watchIds = d.cameras || [];
                applyWatchedState();
                updateSummary();
                scheduleNext();
                if (action === 'remove') clearChangeFlag(id);
            })
            .catch(function () {});
    };

    // ── Monitor All / Clear All ───────────────────────────────────────────────
    window.monitorAll = function () {
        var allIds = window._allCameraIds || [];
        if (!allIds.length) return;
        fetch('watchlist.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'add_all', camera_ids: allIds }),
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) return;
                watchIds = d.cameras || [];
                applyWatchedState();
                updateSummary();
                scheduleNext();
            })
            .catch(function () {});
    };

    window.clearAllWatchlist = function () {
        fetch('watchlist.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'remove_all' }),
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) return;
                watchIds = d.cameras || [];
                // Dismiss all active change flags
                Object.keys(changeFlags).forEach(function (id) { clearChangeFlag(id); });
                applyWatchedState();
                updateSummary();
                if (pollTimer) { clearTimeout(pollTimer); pollTimer = null; }
            })
            .catch(function () {});
    };

    // ── Apply .watched class + button state to all cards ─────────────────────
    function applyWatchedState() {
        document.querySelectorAll('.status-card').forEach(function (card) {
            var id = card.id.replace('card-', '');
            var watched = watchIds.indexOf(id) !== -1;
            card.classList.toggle('watched', watched);

            var btn = card.querySelector('.watch-btn');
            if (btn) {
                btn.classList.toggle('active', watched);
                btn.title = watched ? 'Remove from watchlist' : 'Add to watchlist';
            }
        });
    }

    // ── Polling loop ─────────────────────────────────────────────────────────
    function scheduleNext() {
        if (pollTimer) clearTimeout(pollTimer);
        if (watchIds.length > 0) {
            pollTimer = setTimeout(poll, intervalMs);
        }
    }

    function poll() {
        if (watchIds.length === 0) { scheduleNext(); return; }

        fetch('watchlist_check.php?t=' + Date.now())
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d.ok) { scheduleNext(); return; }
                lastCheck = new Date();
                updateSummary();
                applyResults(d.results || {});
                scheduleNext();
            })
            .catch(function () { scheduleNext(); });
    }

    // ── Apply change results to cards ─────────────────────────────────────────
    function applyResults(results) {
        Object.keys(results).forEach(function (id) {
            var r    = results[id];
            var card = document.getElementById('card-' + id);
            if (!card) return;

            if (r.ok && r.is_change) {
                if (!changeFlags[id]) {
                    changeFlags[id] = true;
                    showChangeAlert(id, card, r.change_pct);
                }
            }
            // Update change % badge if already flagged
            if (changeFlags[id]) {
                var pctEl = card.querySelector('.watch-change-pct');
                if (pctEl && r.ok) pctEl.textContent = r.change_pct.toFixed(1) + '%';
            }
        });
    }

    function showChangeAlert(id, card, pct) {
        card.classList.add('change-detected');

        // Insert or update the change badge inside the card
        var badge = card.querySelector('.watch-change-badge');
        if (!badge) {
            badge = document.createElement('div');
            badge.className = 'watch-change-badge';
            badge.innerHTML = '<span class="watch-change-label">CHANGE</span>'
                            + ' <span class="watch-change-pct">' + pct.toFixed(1) + '%</span>'
                            + ' <button class="watch-change-dismiss" title="Dismiss" onclick="dismissChange(\'' + id + '\',event)">✕</button>';
            card.appendChild(badge);
        }

        // Browser notification
        if (typeof window.pushNotif === 'function') {
            var nameEl = card.querySelector('.status-card-name');
            var name   = nameEl ? nameEl.textContent.trim() : id;
            window.pushNotif('Scene Change Detected', name + ' — ' + pct.toFixed(1) + '% change');
        }

        // Bump the nav badge
        bumpLogBadge(1);
    }

    function bumpLogBadge(n) {
        var el = document.getElementById('wlLogBadge');
        if (!el) return;
        var cur  = parseInt(el.textContent, 10) || 0;
        var next = Math.min(cur + n, 99);
        el.textContent   = next;
        el.style.display = next > 0 ? '' : 'none';
    }

    window.dismissChange = function (id, ev) {
        if (ev) ev.stopPropagation();
        clearChangeFlag(id);
    };

    function clearChangeFlag(id) {
        delete changeFlags[id];
        var card = document.getElementById('card-' + id);
        if (!card) return;
        card.classList.remove('change-detected');
        var badge = card.querySelector('.watch-change-badge');
        if (badge) badge.remove();
    }

    // ── Summary bar ──────────────────────────────────────────────────────────
    function updateSummary() {
        var bar = document.getElementById('watchlistSummary');
        if (!bar) return;
        var n      = watchIds.length;
        var allIds = window._allCameraIds || [];
        var allOn  = n > 0 && n >= allIds.length;

        // Count label
        var countEl = bar.querySelector('.wl-count');
        if (countEl) {
            countEl.textContent = n === 0 ? '0 cameras watched' : n + ' camera' + (n !== 1 ? 's' : '') + ' watched';
            countEl.style.color = n > 0 ? '#ffcc44' : 'var(--text-muted)';
        }

        // Monitor All button: hide when all are already watched
        var monBtn = document.getElementById('wlMonitorAllBtn');
        if (monBtn) monBtn.style.display = allOn ? 'none' : '';

        // Clear All button: only show when at least one is watched
        var clrBtn = document.getElementById('wlClearAllBtn');
        if (clrBtn) clrBtn.style.display = n > 0 ? '' : 'none';

        // Active info (last check / next) — only when watching something
        bar.querySelectorAll('.wl-active-sep, .wl-active-info').forEach(function (el) {
            el.style.display = n > 0 ? '' : 'none';
        });

        if (n > 0) {
            var timeStr = lastCheck
                ? lastCheck.getHours().toString().padStart(2, '0') + ':' + lastCheck.getMinutes().toString().padStart(2, '0')
                : '—';
            var nextSec = Math.round(intervalMs / 1000);
            bar.querySelector('.wl-last').textContent = 'Last check: ' + timeStr;
            bar.querySelector('.wl-next').textContent = 'Next in ' + nextSec + 's';
        }
    }

    init();
}());
