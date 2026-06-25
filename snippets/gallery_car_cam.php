<?php
/*
 * Snapshot Gallery — Car Cam (car_capture.php)
 * Saved 2026-05-28 for future reuse.
 *
 * To restore:
 *  1. Add the PHP block below to the top of car_capture.php (after $carPlates array)
 *  2. Add the CSS into the <style> block
 *  3. Add the HTML after the LINE settings panel
 *  4. Add the Lightbox HTML just before </body>
 *  5. Add the JS functions inside <script>
 */

// ── PHP (after $carPlates, before ?>) ─────────────────────────────────────

/*
// Reverse-lookup: safe plate filename key → original plate label
$safeToPlate = [];
foreach ($carPlates as $p) {
    $safeToPlate[preg_replace('/[^a-zA-Z0-9\-]/', '-', $p)] = $p;
}

// Car snapshot gallery grouped by plate (car-* files only)
$snapshotBase = __DIR__ . '/snapshots';
$gallery = []; // plateSafe => [{name, path, mtime, size, date, ch}]
if (is_dir($snapshotBase)) {
    $dateDirs = glob($snapshotBase . '/*', GLOB_ONLYDIR) ?: [];
    rsort($dateDirs);
    foreach (array_slice($dateDirs, 0, 30) as $dd) {
        $date = basename($dd);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) continue;
        foreach (glob($dd . '/car-*.jpg') ?: [] as $f) {
            $name      = basename($f);
            $plateSafe = preg_replace('/-ch\d+\.jpg$/', '', substr($name, 4));
            $ch        = (int) preg_replace('/.*-ch(\d+)\.jpg$/', '$1', $name);
            if (!$plateSafe) continue;
            $gallery[$plateSafe][] = [
                'name'  => $name,
                'path'  => 'snapshots/' . $date . '/' . $name,
                'mtime' => filemtime($f),
                'size'  => round(filesize($f) / 1024),
                'date'  => $date,
                'ch'    => $ch,
            ];
        }
    }
    foreach ($gallery as &$items) {
        usort($items, function($a, $b) {
            return $a['date'] !== $b['date'] ? strcmp($b['date'], $a['date']) : $a['ch'] - $b['ch'];
        });
    }
    unset($items);
    uksort($gallery, function($a, $b) use ($safeToPlate) {
        return strcmp($safeToPlate[$a] ?? $a, $safeToPlate[$b] ?? $b);
    });
}
*/

// ── CSS (add to <style> block) ─────────────────────────────────────────────

/*
/* Gallery */
.gallery-section   { margin-top: 8px; }
.gallery-header    { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
.date-group        { margin-bottom: 28px; }
.date-label        { font-size: 11px; font-weight: 600; color: var(--text-dim); text-transform: uppercase; letter-spacing: .08em; margin-bottom: 10px; padding: 5px 0 5px 10px; border-left: 3px solid var(--accent); border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 8px; }
.date-label-count  { font-weight: 400; color: var(--text-muted); font-size: 10px; letter-spacing: 0; }
.snap-grid         { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 8px; }
.snap-card         { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; }
.snap-thumb        { width: 100%; height: 105px; display: block; cursor: zoom-in; background: #0a0a18; object-fit: cover; }
.snap-info         { padding: 5px 8px 2px; display: flex; justify-content: space-between; align-items: baseline; }
.snap-name         { font-size: 10px; font-family: var(--mono); color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.snap-size         { font-size: 10px; color: var(--text-muted); flex-shrink: 0; margin-left: 6px; }
.snap-actions      { padding: 3px 6px 6px; display: flex; gap: 4px; }
.empty-gallery     { text-align: center; padding: 48px 0; color: var(--text-dim); font-size: 13px; }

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
        <?php if (isAdmin() && !empty($gallery)): ?>
        <button class="btn btn-ghost btn-xs" style="color:var(--danger)" id="deleteAllBtn" onclick="deleteAllCarSnaps()">Delete All Car Snapshots</button>
        <?php endif; ?>
    </div>
    <?php if (empty($gallery)): ?>
    <div class="empty-gallery">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin-bottom:12px;opacity:.3"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
        <br>ยังไม่มีภาพถ่าย — กดปุ่มด้านบนเพื่อถ่ายภาพ
    </div>
    <?php else: ?>
    <?php foreach ($gallery as $plateSafe => $items): ?>
    <div class="date-group">
        <div class="date-label">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;opacity:.7"><rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 5v3h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
            <?= htmlspecialchars($safeToPlate[$plateSafe] ?? $plateSafe) ?>
            <span class="date-label-count"><?= count($items) ?> snapshot<?= count($items) !== 1 ? 's' : '' ?></span>
        </div>
        <div class="snap-grid">
        <?php foreach ($items as $item): ?>
        <div class="snap-card" id="card-<?= md5($item['path']) ?>">
            <img class="snap-thumb" loading="lazy"
                 src="<?= htmlspecialchars($item['path']) ?>"
                 alt="<?= htmlspecialchars($item['name']) ?>"
                 onclick="openLb(this.src)">
            <div class="snap-info">
                <span class="snap-name">CH<?= $item['ch'] ?></span>
                <span class="snap-size"><?= $item['date'] ?></span>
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
// ── Gallery ───────────────────────────────────────────────────────────────────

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
            }
        });
}

function deleteAllCarSnaps() {
    var cards = document.querySelectorAll('.snap-card[id^="card-"]');
    if (!cards.length || !confirm('Delete all car snapshots?')) return;
    var paths = [];
    cards.forEach(function(card) {
        var dl = card.querySelector('a[download]');
        if (dl) paths.push(dl.getAttribute('href'));
    });
    var chain = Promise.resolve();
    paths.forEach(function(p) {
        chain = chain.then(function() {
            var fd = new FormData();
            fd.append('path', p);
            return fetch('delete_snap.php', { method: 'POST', body: fd });
        });
    });
    chain.then(function() { location.reload(); });
}

// ── Lightbox ──────────────────────────────────────────────────────────────────

function openLb(src) {
    document.getElementById('lb-img').src = src;
    document.getElementById('lb').classList.add('open');
}
function closeLb() { document.getElementById('lb').classList.remove('open'); }
document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeLb(); });
*/
