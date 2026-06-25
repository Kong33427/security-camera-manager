<?php
/*
 * Snapshot Gallery — Security Cam (daily_capture.php)
 * Saved 2026-05-28 for future reuse.
 *
 * To restore:
 *  1. Add the PHP block below to the top of daily_capture.php (before <!DOCTYPE html>)
 *  2. Add the CSS into the <style> block
 *  3. Add the HTML after the LINE settings panel
 *  4. Add the Lightbox HTML just before </body>
 *  5. Add the JS functions inside <script>
 *  6. In runCaptures(): add  updateGallery(_allSavedFiles);  before showLinePreview()
 *  7. In sendToLineNow() success branch: add the "Refresh gallery" link
 */

// ── PHP (top of file, after LINE settings vars) ────────────────────────────

/*
// Load saved snapshots (most recent 30 days)
$snapshotBase = __DIR__ . '/snapshots';
$gallery = [];
if (is_dir($snapshotBase)) {
    $dateDirs = glob($snapshotBase . '/*', GLOB_ONLYDIR) ?: [];
    rsort($dateDirs);
    foreach (array_slice($dateDirs, 0, 30) as $dd) {
        $date = basename($dd);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
        $files = glob($dd . '/*.jpg') ?: [];
        if (!$files) continue;
        $items = [];
        foreach ($files as $f) {
            $items[] = [
                'name'  => basename($f),
                'path'  => 'snapshots/' . $date . '/' . basename($f),
                'mtime' => filemtime($f),
                'size'  => round(filesize($f) / 1024),
            ];
        }
        usort($items, function($a, $b) { return $b['mtime'] - $a['mtime']; });
        $gallery[$date] = $items;
    }
}
*/

// ── CSS (add to <style> block) ─────────────────────────────────────────────

/*
.gallery-section   { margin-top: 8px; }
.date-group        { margin-bottom: 28px; }
.date-label        {
    font-size: 11px; font-weight: 600; color: var(--text-dim);
    text-transform: uppercase; letter-spacing: .08em;
    margin-bottom: 10px; padding: 5px 0 5px 10px;
    border-left: 3px solid var(--accent); border-bottom: 1px solid var(--border);
    display: flex; align-items: center; gap: 8px;
}
.date-label-count  { font-weight: 400; color: var(--text-muted); font-size: 10px; letter-spacing: 0; }
.snap-grid         { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 8px; }
.snap-card         { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
.snap-thumb        { width: 100%; height: 105px; display: block; cursor: zoom-in; background: #0a0a18; object-fit: cover; }
.snap-info         { padding: 5px 8px 2px; display: flex; justify-content: space-between; align-items: baseline; }
.snap-name         { font-size: 10px; font-family: var(--mono); color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.snap-size         { font-size: 10px; color: var(--text-muted); flex-shrink: 0; margin-left: 6px; }
.snap-actions      { padding: 3px 6px 6px; display: flex; gap: 4px; }
.empty-gallery     { text-align: center; padding: 48px 0; color: var(--text-dim); font-size: 13px; }
.gallery-header    { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }

/* Lightbox */
#lb { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.9); z-index: 9999; align-items: center; justify-content: center; cursor: zoom-out; }
#lb.open { display: flex; }
#lb-img  { max-width: 95vw; max-height: 92vh; border-radius: 4px; box-shadow: 0 8px 48px #000; cursor: default; }
#lb-close { position: fixed; top: 18px; right: 22px; color: #ccc; font-size: 28px; cursor: pointer; line-height: 1; }
#lb-close:hover { color: #fff; }
*/

// ── HTML (after LINE settings panel) ──────────────────────────────────────

/*
<!-- Gallery -->
<div class="gallery-section">
    <div class="gallery-header">
        <span style="font-size:13px;color:var(--text-dim)">Snapshot Gallery</span>
        <?php if (isAdmin()): ?>
        <button class="btn btn-ghost btn-xs" style="color:var(--danger)<?= empty($gallery) ? ';display:none' : '' ?>" id="deleteAllBtn" onclick="deleteAllSnaps()">Delete All Snapshots</button>
        <?php endif; ?>
    </div>
    <?php if (empty($gallery)): ?>
    <div class="empty-gallery">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom:12px;opacity:.3"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
        <br>No snapshots yet — capture one to get started.
    </div>
    <?php else: ?>
    <?php foreach ($gallery as $date => $items): ?>
    <div class="date-group">
        <div class="date-label"><?= htmlspecialchars($date) ?> <span class="date-label-count"><?= count($items) ?> snapshot<?= count($items) !== 1 ? 's' : '' ?></span></div>
        <div class="snap-grid">
        <?php foreach ($items as $item): ?>
        <div class="snap-card" id="card-<?= md5($item['path']) ?>">
            <img class="snap-thumb" loading="lazy"
                 src="<?= htmlspecialchars($item['path']) ?>"
                 alt="<?= htmlspecialchars($item['name']) ?>"
                 onclick="openLb(this.src)">
            <div class="snap-info">
                <span class="snap-name" title="<?= htmlspecialchars($item['name']) ?>"><?= htmlspecialchars(pathinfo($item['name'], PATHINFO_FILENAME)) ?></span>
                <span class="snap-size"><?= $item['size'] ?> KB</span>
            </div>
            <div class="snap-actions">
                <a href="<?= htmlspecialchars($item['path']) ?>" download class="btn btn-ghost btn-xs">Download</a>
                <?php if (isAdmin()): ?>
                <button class="btn btn-ghost btn-xs" style="color:var(--danger)"
                        onclick="deleteSnap('<?= htmlspecialchars($item['path']) ?>', '<?= md5($item['path']) ?>')">Delete</button>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
*/

// ── Lightbox HTML (before </body>) ────────────────────────────────────────

/*
<!-- Lightbox -->
<div id="lb" onclick="closeLb()">
    <span id="lb-close" onclick="closeLb()">✕</span>
    <img id="lb-img" onclick="event.stopPropagation()" alt="">
</div>
*/

// ── JS (inside <script>) ──────────────────────────────────────────────────

/*
function deleteSnap(path, cardId) {
    if (!confirm('Delete this snapshot?')) return;
    var fd = new FormData();
    fd.append('path', path);
    fetch('delete_snap.php', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.ok) {
                var card = document.getElementById('card-' + cardId);
                if (card) card.remove();
            } else {
                alert('Delete failed: ' + (d.error || 'unknown error'));
            }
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

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeLb();
});

// In showLinePreview(): img.onclick = function() { openLb(this.src); };

function updateGallery(files) {
    if (!files.length) return;
    var section = document.querySelector('.gallery-section');
    if (!section) return;

    var empty = section.querySelector('.empty-gallery');
    if (empty) empty.remove();

    var delAllBtn = document.getElementById('deleteAllBtn');
    if (delAllBtn) delAllBtn.style.display = '';

    var byDate = {};
    files.forEach(function(file) {
        var m = file.match(/snapshots\/(\d{4}-\d{2}-\d{2})\//);
        if (!m) return;
        var date = m[1];
        if (!byDate[date]) byDate[date] = [];
        byDate[date].push(file);
    });

    Object.keys(byDate).sort().reverse().forEach(function(date) {
        var dateFiles = byDate[date];
        var groupId = 'dg-' + date;
        var group = document.getElementById(groupId);

        if (!group) {
            group = document.createElement('div');
            group.id = groupId;
            group.className = 'date-group';
            var lbl = document.createElement('div');
            lbl.className = 'date-label';
            lbl.innerHTML = date + ' <span class="date-label-count">' + dateFiles.length + ' snapshot' + (dateFiles.length !== 1 ? 's' : '') + '</span>';
            var grid = document.createElement('div');
            grid.className = 'snap-grid';
            group.appendChild(lbl);
            group.appendChild(grid);
            var firstGroup = section.querySelector('.date-group');
            if (firstGroup) {
                section.insertBefore(group, firstGroup);
            } else {
                section.appendChild(group);
            }
        }

        var grid = group.querySelector('.snap-grid');
        dateFiles.forEach(function(file, idx) {
            var filename = file.split('/').pop();
            var name = filename.replace(/\.jpg$/i, '');
            var uid = 'dyn-' + date + '-' + idx;

            var card = document.createElement('div');
            card.className = 'snap-card';
            card.id = 'card-' + uid;

            var img = document.createElement('img');
            img.className = 'snap-thumb';
            img.loading = 'lazy';
            img.src = file;
            img.alt = filename;
            img.onclick = function() { openLb(this.src); };

            var info = document.createElement('div');
            info.className = 'snap-info';
            info.innerHTML = '<span class="snap-name" title="' + escHtml(filename) + '">' + escHtml(name) + '</span>';

            var actions = document.createElement('div');
            actions.className = 'snap-actions';

            var dlLink = document.createElement('a');
            dlLink.href = file;
            dlLink.download = '';
            dlLink.className = 'btn btn-ghost btn-xs';
            dlLink.textContent = 'Download';
            actions.appendChild(dlLink);

            var delBtn = document.createElement('button');
            delBtn.className = 'btn btn-ghost btn-xs';
            delBtn.style.color = 'var(--danger)';
            delBtn.textContent = 'Delete';
            delBtn.onclick = (function(f, u) { return function() { deleteSnap(f, u); }; })(file, uid);
            actions.appendChild(delBtn);

            card.appendChild(img);
            card.appendChild(info);
            card.appendChild(actions);
            grid.insertBefore(card, grid.firstChild);
        });
    });
}

function deleteAllSnaps() {
    if (!confirm('Delete ALL snapshots? This cannot be undone.')) return;
    fetch('delete_all_snaps.php', { method: 'POST' })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.ok) {
                location.reload();
            } else {
                alert('Delete failed: ' + (d.error || 'unknown error'));
            }
        })
        .catch(function() { alert('Request failed'); });
}
*/

// ── runCaptures() patch ───────────────────────────────────────────────────
// Inside the chain.then() success block, before showLinePreview():
//   updateGallery(_allSavedFiles);
//
// The else-if for single recorder reload:
//   } else if (hadSuccess) {
//       setTimeout(function() { location.reload(); }, 1200);
//   }

// ── sendToLineNow() patch ─────────────────────────────────────────────────
// Replace:
//   status.textContent = '✓ ' + (d.message || 'Sent');
// With:
//   status.innerHTML = '✓ ' + escHtml(d.message || 'Sent') + ' &nbsp;<a href="" style="color:#00d878;font-size:11px" onclick="location.reload();return false;">Refresh gallery</a>';
