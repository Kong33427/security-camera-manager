<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

$config  = loadCameras();
$message = '';
$msgType = 'success';

// ── Handle POST actions ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf'] ?? '')) {
        $message = 'Invalid request token. Please try again.';
        $msgType = 'error';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'add_recorder') {
            $rec = [
                'id'       => generateId(),
                'name'     => trim($_POST['rec_name'] ?? ''),
                'url'      => rtrim(trim($_POST['rec_url'] ?? ''), '/'),
                'username' => trim($_POST['rec_user'] ?? ''),
                'password' => $_POST['rec_pass'] ?? '',
                'cameras'  => [],
            ];
            if ($rec['name'] && $rec['url']) {
                $config['recorders'][] = $rec;
                saveCameras($config);
                $message = 'Recorder "' . htmlspecialchars($rec['name']) . '" added.';
            } else {
                $message = 'Name and URL are required.';
                $msgType = 'error';
            }

        } elseif ($action === 'edit_recorder') {
            $rid = $_POST['rec_id'] ?? '';
            foreach ($config['recorders'] as &$r) {
                if ($r['id'] === $rid) {
                    $r['name']     = trim($_POST['rec_name'] ?? $r['name']);
                    $r['url']      = rtrim(trim($_POST['rec_url'] ?? $r['url']), '/');
                    $r['username'] = trim($_POST['rec_user'] ?? $r['username']);
                    if (($_POST['rec_pass'] ?? '') !== '') $r['password'] = $_POST['rec_pass'];
                    break;
                }
            }
            unset($r);
            saveCameras($config);
            $message = 'Recorder updated.';

        } elseif ($action === 'delete_recorder') {
            $rid = $_POST['rec_id'] ?? '';
            $config['recorders'] = array_values(array_filter($config['recorders'], function($r) use ($rid) { return $r['id'] !== $rid; }));
            saveCameras($config);
            $message = 'Recorder deleted.';

        } elseif ($action === 'add_camera') {
            $rid  = $_POST['rec_id'] ?? '';
            $camN = (int)($_POST['cam_number'] ?? 1);
            $cam  = [
                'id'      => generateId(),
                'name'    => trim($_POST['cam_name'] ?? ''),
                'channel' => ($camN * 100) + 1,  // Hikvision: camera N → channel N01
                'enabled' => true,
            ];
            // Allow manual channel override
            if (!empty($_POST['cam_channel'])) {
                $cam['channel'] = (int)$_POST['cam_channel'];
            }
            if ($cam['name']) {
                foreach ($config['recorders'] as &$r) {
                    if ($r['id'] === $rid) { $r['cameras'][] = $cam; break; }
                }
                unset($r);
                saveCameras($config);
                $message = 'Camera "' . htmlspecialchars($cam['name']) . '" added.';
            } else {
                $message = 'Camera name is required.';
                $msgType = 'error';
            }

        } elseif ($action === 'edit_camera') {
            $rid = $_POST['rec_id'] ?? '';
            $cid = $_POST['cam_id'] ?? '';
            foreach ($config['recorders'] as &$r) {
                if ($r['id'] !== $rid) continue;
                foreach ($r['cameras'] as &$c) {
                    if ($c['id'] !== $cid) continue;
                    $c['name']    = trim($_POST['cam_name'] ?? $c['name']);
                    $camN         = (int)($_POST['cam_number'] ?? 1);
                    $c['channel'] = ($camN * 100) + 1;
                    if (!empty($_POST['cam_channel'])) $c['channel'] = (int)$_POST['cam_channel'];
                    break 2;
                }
            }
            unset($r, $c);
            saveCameras($config);
            $message = 'Camera updated.';

        } elseif ($action === 'toggle_camera') {
            $rid = $_POST['rec_id'] ?? '';
            $cid = $_POST['cam_id'] ?? '';
            foreach ($config['recorders'] as &$r) {
                if ($r['id'] !== $rid) continue;
                foreach ($r['cameras'] as &$c) {
                    if ($c['id'] === $cid) { $c['enabled'] = !$c['enabled']; break 2; }
                }
            }
            unset($r, $c);
            saveCameras($config);
            $message = 'Camera status toggled.';

        } elseif ($action === 'delete_camera') {
            $rid = $_POST['rec_id'] ?? '';
            $cid = $_POST['cam_id'] ?? '';
            foreach ($config['recorders'] as &$r) {
                if ($r['id'] !== $rid) continue;
                $r['cameras'] = array_values(array_filter($r['cameras'], function($c) use ($cid) { return $c['id'] !== $cid; }));
                break;
            }
            unset($r);
            saveCameras($config);
            $message = 'Camera deleted.';

        } elseif ($action === 'add_cameras_bulk') {
            $rid          = $_POST['rec_id']      ?? '';
            $newCameras   = json_decode($_POST['cameras_json'] ?? '[]', true);
            $removeIds    = json_decode($_POST['remove_ids_json'] ?? '[]', true);
            if (!is_array($newCameras)) $newCameras = [];
            if (!is_array($removeIds))  $removeIds  = [];
            $added   = 0;
            $removed = 0;
            foreach ($config['recorders'] as &$r) {
                if ($r['id'] !== $rid) continue;
                if (!empty($removeIds)) {
                    $before = count($r['cameras']);
                    $r['cameras'] = array_values(array_filter($r['cameras'], function($c) use ($removeIds) { return !in_array($c['id'], $removeIds); }));
                    $removed = $before - count($r['cameras']);
                }
                $existingChannels = array_column($r['cameras'], 'channel');
                foreach ($newCameras as $nc) {
                    $ch = (int)$nc['channel'];
                    $ip = trim($nc['ip'] ?? '');
                    if ($ch <= 0) continue;
                    if (!in_array($ch, $existingChannels)) {
                        $r['cameras'][] = ['id' => generateId(), 'name' => trim($nc['name']), 'channel' => $ch, 'enabled' => true, 'ip' => $ip];
                        $existingChannels[] = $ch;
                        $added++;
                    } elseif ($ip !== '') {
                        foreach ($r['cameras'] as &$ec) {
                            if ((int)$ec['channel'] === $ch) { $ec['ip'] = $ip; break; }
                        }
                        unset($ec);
                    }
                }
                break;
            }
            unset($r);
            saveCameras($config);
            $parts = [];
            if ($added)   $parts[] = $added . ' camera(s) added';
            if ($removed) $parts[] = $removed . ' camera(s) removed';
            $message = $parts ? implode(', ', $parts) . '.' : 'No changes made.';

        } elseif ($action === 'add_user') {
            $uname = trim($_POST['new_username'] ?? '');
            $upass = $_POST['new_password'] ?? '';
            $urole = in_array($_POST['new_role'] ?? '', ['admin', 'viewer']) ? $_POST['new_role'] : 'viewer';
            if ($uname === '') {
                $message = 'Username is required.';
                $msgType = 'error';
            } elseif (strlen($upass) < 6) {
                $message = 'Password must be at least 6 characters.';
                $msgType = 'error';
            } else {
                $users = loadUsers();
                $exists = false;
                foreach ($users as $u) {
                    if (strtolower($u['username']) === strtolower($uname)) { $exists = true; break; }
                }
                if ($exists) {
                    $message = 'Username already exists.';
                    $msgType = 'error';
                } else {
                    $users[] = ['id' => generateId(), 'username' => $uname, 'password_hash' => password_hash($upass, PASSWORD_BCRYPT), 'role' => $urole];
                    saveUsers($users);
                    $message = 'User "' . htmlspecialchars($uname) . '" added.';
                }
            }

        } elseif ($action === 'delete_user') {
            $uid = $_POST['user_id'] ?? '';
            if ($uid === ($_SESSION['user_id'] ?? '')) {
                $message = 'You cannot delete your own account.';
                $msgType = 'error';
            } else {
                $users  = loadUsers();
                $target = null;
                foreach ($users as $u) { if ($u['id'] === $uid) { $target = $u; break; } }
                $adminCount = count(array_filter($users, function($u) { return $u['role'] === 'admin'; }));
                if ($target && $target['role'] === 'admin' && $adminCount <= 1) {
                    $message = 'Cannot delete the last administrator account.';
                    $msgType = 'error';
                } else {
                    saveUsers(array_values(array_filter($users, function($u) use ($uid) { return $u['id'] !== $uid; })));
                    $message = 'User deleted.';
                }
            }

        } elseif ($action === 'change_password') {
            $uid    = $_POST['user_id'] ?? '';
            $newpwd = $_POST['new_password'] ?? '';
            if (strlen($newpwd) < 6) {
                $message = 'Password must be at least 6 characters.';
                $msgType = 'error';
            } else {
                $users = loadUsers();
                $found = false;
                foreach ($users as &$u) {
                    if ($u['id'] === $uid) { $u['password_hash'] = password_hash($newpwd, PASSWORD_BCRYPT); $found = true; break; }
                }
                unset($u);
                if ($found) { saveUsers($users); $message = 'Password changed.'; }
                else { $message = 'User not found.'; $msgType = 'error'; }
            }
        }

        // Reload config after changes
        $config = loadCameras();
    }
}

$csrf = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manage Cameras — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
</head>
<body class="admin-page">
<?php $mainTab = 'admin'; $subTab = 'cameras'; include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <?php if ($message): ?>
        <div class="alert alert-<?= $msgType ?>"><?= $message ?></div>
    <?php endif; ?>

    <!-- Add Recorder Form -->
    <div class="admin-card">
        <h2>Add Recorder</h2>
        <form method="post" class="inline-form">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="add_recorder">
            <div class="form-row">
                <div class="form-group">
                    <label>Recorder Name</label>
                    <input type="text" name="rec_name" placeholder="e.g. Main Office" required>
                </div>
                <div class="form-group form-group-wide">
                    <label>Recorder URL</label>
                    <input type="url" name="rec_url" placeholder="http://sure2.fortiddns.com:91" required>
                </div>
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="rec_user" placeholder="admin" value="admin">
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="rec_pass" placeholder="password">
                </div>
                <div class="form-group form-group-action">
                    <label>&nbsp;</label>
                    <button type="submit" class="btn btn-primary">Add Recorder</button>
                </div>
            </div>
        </form>
    </div>

    <!-- Recorders & Cameras -->
    <?php if (empty($config['recorders'])): ?>
        <div class="empty-state small">
            <p>No recorders yet. Add one above.</p>
        </div>
    <?php endif; ?>

    <?php foreach ($config['recorders'] as $rec): ?>
    <div class="admin-card recorder-card">
        <div class="recorder-header">
            <div class="recorder-info">
                <h3><?= htmlspecialchars($rec['name']) ?></h3>
                <span class="muted"><?= htmlspecialchars($rec['url']) ?></span>
                <span class="badge"><?= count($rec['cameras'] ?? []) ?> camera<?= count($rec['cameras'] ?? []) !== 1 ? 's' : '' ?></span>
            </div>
            <div class="recorder-actions">
                <button class="btn btn-primary btn-sm" onclick="discoverCameras('<?= $rec['id'] ?>', this)">Discover Cameras</button>
                <button class="btn btn-outline btn-sm" onclick="testRecorder('<?= urlencode($rec['id']) ?>', this)" title="Test connection">Test</button>
                <button class="btn btn-ghost btn-sm" onclick="checkTime(<?= htmlspecialchars(json_encode($rec['id'])) ?>)" title="Check device clocks vs Bangkok time">Check Time</button>
                <button class="btn btn-ghost btn-sm" onclick="openNtp(<?= htmlspecialchars(json_encode($rec['id'])) ?>, <?= htmlspecialchars(json_encode($rec['name'])) ?>)" title="Enable NTP on this recorder">Enable NTP</button>
                <button class="btn btn-outline btn-sm" onclick="toggleEdit('edit-rec-<?= $rec['id'] ?>')">Edit</button>
                <form method="post" style="display:inline" onsubmit="return confirm('Delete this recorder and ALL its cameras?')">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="delete_recorder">
                    <input type="hidden" name="rec_id" value="<?= $rec['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                </form>
            </div>
        </div>

        <!-- Edit Recorder -->
        <div id="edit-rec-<?= $rec['id'] ?>" class="edit-form hidden">
            <form method="post" class="inline-form">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="edit_recorder">
                <input type="hidden" name="rec_id" value="<?= $rec['id'] ?>">
                <div class="form-row">
                    <div class="form-group">
                        <label>Name</label>
                        <input type="text" name="rec_name" value="<?= htmlspecialchars($rec['name']) ?>" required>
                    </div>
                    <div class="form-group form-group-wide">
                        <label>URL</label>
                        <input type="url" name="rec_url" value="<?= htmlspecialchars($rec['url']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Username</label>
                        <input type="text" name="rec_user" value="<?= htmlspecialchars($rec['username']) ?>">
                    </div>
                    <div class="form-group">
                        <label>New Password (leave blank to keep)</label>
                        <input type="password" name="rec_pass" placeholder="unchanged">
                    </div>
                    <div class="form-group form-group-action">
                        <label>&nbsp;</label>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Camera List -->
        <?php $camNameCounts = array_count_values(array_column($rec['cameras'] ?? [], 'name')); ?>
        <div class="camera-list">
            <?php if (empty($rec['cameras'])): ?>
                <p class="muted" style="padding:8px 0">No cameras on this recorder yet.</p>
            <?php endif; ?>
            <?php foreach ($rec['cameras'] ?? [] as $cam): ?>
            <div class="cam-row <?= $cam['enabled'] ? 'cam-enabled' : 'cam-disabled' ?>">
                <div class="cam-row-info">
                    <span class="cam-dot <?= $cam['enabled'] ? 'dot-on' : 'dot-off' ?>"></span>
                    <strong><?= htmlspecialchars($cam['name']) ?></strong>
                    <?php if ($camNameCounts[$cam['name']] > 1): ?>
                        <span class="muted" style="color:#ff9800" title="Another camera on this recorder has the same name">⚠ duplicate name</span>
                    <?php endif; ?>
                    <span class="muted">Channel <?= $cam['channel'] ?></span>
                </div>
                <div class="cam-row-actions">
                    <button class="btn btn-outline btn-xs" onclick="capturePreview('<?= $rec['id'] ?>', '<?= $cam['id'] ?>', this)" title="Grab a current snapshot and save it as this camera's reference preview image">Preview</button>
                    <span class="cam-preview-status muted" style="font-size:11px"></span>
                    <button class="btn btn-ghost btn-xs" onclick="toggleEdit('edit-cam-<?= $cam['id'] ?>')">Edit</button>
                    <form method="post" style="display:inline">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="toggle_camera">
                        <input type="hidden" name="rec_id" value="<?= $rec['id'] ?>">
                        <input type="hidden" name="cam_id" value="<?= $cam['id'] ?>">
                        <button type="submit" class="btn btn-ghost btn-xs"><?= $cam['enabled'] ? 'Disable' : 'Enable' ?></button>
                    </form>
                    <form method="post" style="display:inline" onsubmit="return confirm('Delete this camera?')">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="delete_camera">
                        <input type="hidden" name="rec_id" value="<?= $rec['id'] ?>">
                        <input type="hidden" name="cam_id" value="<?= $cam['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                    </form>
                </div>
                <!-- Edit Camera Row -->
                <div id="edit-cam-<?= $cam['id'] ?>" class="edit-form edit-cam-form hidden">
                    <form method="post" class="inline-form">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="edit_camera">
                        <input type="hidden" name="rec_id" value="<?= $rec['id'] ?>">
                        <input type="hidden" name="cam_id" value="<?= $cam['id'] ?>">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Camera Name</label>
                                <input type="text" name="cam_name" value="<?= htmlspecialchars($cam['name']) ?>" required>
                            </div>
                            <div class="form-group">
                                <label>ISAPI Channel (e.g. 101)</label>
                                <input type="number" name="cam_channel" value="<?= $cam['channel'] ?>" min="101">
                            </div>
                            <div class="form-group form-group-action">
                                <label>&nbsp;</label>
                                <button type="submit" class="btn btn-primary btn-sm">Save</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Add Camera to this Recorder -->
        <div class="add-camera-form">
            <button class="btn btn-ghost btn-sm" onclick="toggleEdit('add-cam-<?= $rec['id'] ?>')">+ Add Camera</button>
            <div id="add-cam-<?= $rec['id'] ?>" class="edit-form hidden" style="margin-top:12px">
                <form method="post" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= $csrf ?>">
                    <input type="hidden" name="action" value="add_camera">
                    <input type="hidden" name="rec_id" value="<?= $rec['id'] ?>">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Camera Name</label>
                            <input type="text" name="cam_name" placeholder="e.g. Front Door" required>
                        </div>
                        <div class="form-group">
                            <label>ISAPI Channel</label>
                            <input type="number" name="cam_channel" placeholder="101, 201, 301…" min="101" title="Hikvision: Camera 1 = 101, Camera 2 = 201, Camera 3 = 301, etc.">
                        </div>
                        <div class="form-group form-group-action">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn btn-primary btn-sm">Add Camera</button>
                        </div>
                    </div>
                    <p class="hint">Hikvision channel numbers: Camera 1 → 101, Camera 2 → 201, Camera 3 → 301, etc.</p>
                </form>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <!-- User Management -->
    <div class="admin-card">
        <h2>User Management</h2>
        <?php
        $users           = loadUsers();
        $sessionUserId   = $_SESSION['user_id']  ?? '';
        $sessionUsername = $_SESSION['username'] ?? '';
        ?>
        <table class="user-table">
            <thead>
                <tr><th>Username</th><th>Role</th><th style="text-align:right">Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u):
                $isMe = $u['id'] === $sessionUserId || $u['username'] === $sessionUsername;
            ?>
            <tr>
                <td><?= htmlspecialchars($u['username']) ?> <?php if ($isMe): ?><span class="badge" style="opacity:.5">you</span><?php endif; ?></td>
                <td><span class="badge"><?= htmlspecialchars($u['role']) ?></span></td>
                <td style="text-align:right">
                    <button class="btn btn-ghost btn-xs" onclick="openChangePass(<?= htmlspecialchars(json_encode($u['id'])) ?>, <?= htmlspecialchars(json_encode($u['username'])) ?>)">Change Password</button>
                    <?php if (!$isMe): ?>
                    <form method="post" style="display:inline" onsubmit="return confirm(<?= htmlspecialchars(json_encode('Delete user ' . $u['username'] . '?')) ?>)">
                        <input type="hidden" name="csrf" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <form method="post" class="inline-form" style="margin-top:20px">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="add_user">
            <h3 style="margin:0 0 12px;font-size:13px;color:var(--text-dim)">Add User</h3>
            <div class="form-row">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="new_username" required>
                </div>
                <div class="form-group">
                    <label>Password (min 6 chars)</label>
                    <input type="password" name="new_password" required minlength="6">
                </div>
                <div class="form-group">
                    <label>Role</label>
                    <select name="new_role">
                        <option value="viewer">Viewer (dashboard only)</option>
                        <option value="admin">Admin (full access)</option>
                    </select>
                </div>
                <div class="form-group form-group-action">
                    <label>&nbsp;</label>
                    <button type="submit" class="btn btn-primary btn-sm">Add User</button>
                </div>
            </div>
        </form>
    </div>

</div><!-- /admin-body -->

<!-- Change Password Modal -->
<div id="changePassModal" class="modal" onclick="closeChangePass()">
    <div class="modal-box modal-sm" onclick="event.stopPropagation()">
        <div class="modal-head">
            <span id="changePassTitle">Change Password</span>
            <button class="modal-close" onclick="closeChangePass()">✕</button>
        </div>
        <form method="post">
            <div class="modal-body" style="padding:20px;display:flex;flex-direction:column;gap:12px">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="change_password">
                <input type="hidden" name="user_id" id="changePassUserId">
                <label>New Password</label>
                <input type="password" name="new_password" id="changePassInput" required minlength="6" placeholder="At least 6 characters">
            </div>
            <div class="modal-foot">
                <span></span>
                <button type="submit" class="btn btn-primary btn-sm">Save Password</button>
            </div>
        </form>
    </div>
</div>

<!-- Clock Check Modal -->
<div id="timeModal" class="modal" onclick="closeTimeModal()">
    <div class="modal-box" onclick="event.stopPropagation()">
        <div class="modal-head">
            <span>Clock Check</span>
            <button class="modal-close" onclick="closeTimeModal()">✕</button>
        </div>
        <div class="modal-body" id="timeBody" style="padding:20px;max-height:70vh;overflow-y:auto">
            <p class="muted" style="text-align:center">Checking device clocks…</p>
        </div>
    </div>
</div>

<!-- Test Connection Modal -->
<div id="testModal" class="modal" onclick="closeTestModal()">
    <div class="modal-box modal-sm" onclick="event.stopPropagation()">
        <div class="modal-head">
            <span>Connection Test</span>
            <button class="modal-close" onclick="closeTestModal()">✕</button>
        </div>
        <div class="modal-body" id="testResult" style="padding:24px;text-align:center">
            Testing connection…
        </div>
    </div>
</div>

<!-- Discover Cameras Modal -->
<div id="discoverModal" class="modal" onclick="closeDiscoverModal()">
    <div class="modal-box modal-sm" onclick="event.stopPropagation()">
        <div class="modal-head">
            <span>Discover Cameras</span>
            <button class="modal-close" onclick="closeDiscoverModal()">✕</button>
        </div>
        <div class="modal-body" id="discoverBody" style="padding:20px;max-height:60vh;overflow-y:auto">
            <p class="muted">Scanning recorder…</p>
        </div>
        <div class="modal-foot">
            <span id="discoverCount" class="muted"></span>
            <button class="btn btn-primary btn-sm" id="discoverAddBtn" onclick="applyDiscoverChanges()" style="display:none">Apply Changes</button>
        </div>
    </div>
</div>

<!-- Enable NTP Modal -->
<div id="ntpModal" class="modal" onclick="closeNtpModal()">
    <div class="modal-box modal-sm" onclick="event.stopPropagation()">
        <div class="modal-head">
            <span id="ntpTitle">Enable NTP</span>
            <button class="modal-close" onclick="closeNtpModal()">✕</button>
        </div>
        <div class="modal-body" style="padding:20px;display:flex;flex-direction:column;gap:14px">
            <p style="margin:0;font-size:13px;color:var(--text-dim)">Sets the recorder's time mode to NTP and configures the NTP server. The timezone already set on the device will be preserved.</p>
            <div class="form-group" style="margin:0">
                <label>NTP Server</label>
                <input type="text" id="ntpHost" value="pool.ntp.org" placeholder="pool.ntp.org" style="width:100%">
            </div>
            <div id="ntpResult" style="display:none"></div>
        </div>
        <div class="modal-foot">
            <span></span>
            <button class="btn btn-primary btn-sm" id="ntpApplyBtn" onclick="applyNtp()">Enable NTP</button>
        </div>
    </div>
</div>

<!-- Hidden bulk-add form -->
<form id="bulkAddForm" method="post" style="display:none">
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="add_cameras_bulk">
    <input type="hidden" name="rec_id" id="bulkRecId">
    <input type="hidden" name="cameras_json" id="bulkCamerasJson">
    <input type="hidden" name="remove_ids_json" id="bulkRemoveIdsJson">
</form>

<script>
var discoverRecId = null;

function capturePreview(recId, camId, btn) {
    var statusEl = btn.parentElement.querySelector('.cam-preview-status');
    btn.disabled = true;
    btn.textContent = '…';
    statusEl.textContent = '';
    fetch('camera_preview_set.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'csrf=<?= urlencode($csrf) ?>&rec_id=' + encodeURIComponent(recId) + '&cam_id=' + encodeURIComponent(camId)
    })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            statusEl.textContent = d.ok ? '✓ Saved' : '✗ ' + (d.error || 'Failed');
            statusEl.style.color = d.ok ? 'var(--accent)' : 'var(--danger)';
        })
        .catch(function() {
            statusEl.textContent = '✗ Network error';
            statusEl.style.color = 'var(--danger)';
        })
        .finally(function() {
            btn.disabled = false;
            btn.textContent = 'Preview';
        });
}

function toggleEdit(id) {
    document.getElementById(id).classList.toggle('hidden');
}

function testRecorder(recId, btn) {
    btn.disabled = true;
    btn.textContent = '…';
    document.getElementById('testModal').classList.add('active');
    document.getElementById('testResult').innerHTML = '<p class="muted">Connecting to recorder…</p>';
    fetch('test_connection.php?rec_id=' + encodeURIComponent(recId))
        .then(function(r) { return r.json(); })
        .then(function(data) {
            document.getElementById('testResult').innerHTML = data.ok
                ? '<p style="color:#00ff88">✓ Connection successful!<br><small>' + data.message + '</small></p>'
                : '<p style="color:#ff4444">✗ Connection failed<br><small>' + data.message + '</small></p>';
        })
        .catch(function() {
            document.getElementById('testResult').innerHTML = '<p style="color:#ff4444">✗ Request error</p>';
        })
        .finally(function() { btn.disabled = false; btn.textContent = 'Test'; });
}

function closeTestModal() {
    document.getElementById('testModal').classList.remove('active');
}

function discoverCameras(recId, btn) {
    discoverRecId = recId;
    btn.disabled = true;
    btn.textContent = 'Scanning…';
    document.getElementById('discoverModal').classList.add('active');
    document.getElementById('discoverBody').innerHTML = '<p class="muted" style="text-align:center;padding:20px">Scanning recorder for cameras…<br><small>This may take up to 30 seconds on first run.</small></p>';
    document.getElementById('discoverAddBtn').style.display = 'none';
    document.getElementById('discoverCount').textContent = '';

    fetch('discover.php?rec_id=' + encodeURIComponent(recId))
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.ok) {
                document.getElementById('discoverBody').innerHTML = '<p style="color:#ff4444;padding:10px">✗ ' + data.message + '</p>';
                return;
            }
            var html = '';
            var newChannels = data.channels.filter(function(ch) { return !ch.already_added; });
            var existing     = data.existing || [];
            var missing      = existing.filter(function(c) { return !c.found; });

            if (newChannels.length) {
                html += '<div class="discover-list">';
                html += '<label class="discover-item" style="display:flex;align-items:center;gap:10px;padding:8px;border-bottom:1px solid #1c1c30;font-weight:600;color:#888">';
                html += '<input type="checkbox" id="selectAll" onchange="toggleAll(this)"> New cameras found — select to add</label>';
                for (var i = 0; i < newChannels.length; i++) {
                    var ch = newChannels[i];
                    html += '<label class="discover-item" style="display:flex;align-items:center;gap:10px;padding:10px;border-bottom:1px solid #1c1c30;cursor:pointer">';
                    html += '<input type="checkbox" class="cam-check-add" checked data-name="' + ch.name.replace(/"/g, '&quot;') + '" data-channel="' + ch.channel + '" data-ip="' + (ch.ip || '') + '">';
                    html += '<span style="flex:1">' + ch.name + '</span>';
                    html += '<span style="color:#555;font-size:11px;font-family:monospace">' + (ch.ip ? ch.ip + ' · ' : '') + 'ch ' + ch.channel + '</span>';
                    html += '</label>';
                }
                html += '</div>';
            }

            if (existing.length) {
                html += '<div class="discover-list" style="margin-top:' + (newChannels.length ? '16px' : '0') + '">';
                html += '<div style="padding:8px;font-weight:600;color:#888;border-bottom:1px solid #1c1c30">Cameras in your list</div>';
                for (var j = 0; j < existing.length; j++) {
                    var c = existing[j];
                    html += '<label class="discover-item" style="display:flex;align-items:center;gap:10px;padding:10px;border-bottom:1px solid #1c1c30;cursor:pointer">';
                    if (c.found) {
                        html += '<input type="checkbox" disabled>';
                        html += '<span style="flex:1">' + c.name + '</span>';
                        html += '<span style="color:#00c853;font-size:11px">✓ Found</span>';
                    } else {
                        html += '<input type="checkbox" class="cam-check-remove" data-id="' + c.id + '">';
                        html += '<span style="flex:1">' + c.name + '</span>';
                        html += '<span style="color:#ff9800;font-size:11px">⚠ Not found — check to remove</span>';
                    }
                    html += '</label>';
                }
                html += '</div>';
            }

            if (!newChannels.length && !existing.length) {
                html = '<p class="muted" style="text-align:center;padding:20px">No cameras found on this recorder.</p>';
            }

            document.getElementById('discoverBody').innerHTML = html;
            var selectAll = document.getElementById('selectAll');
            if (selectAll) selectAll.checked = true;
            updateDiscoverCount();
            document.getElementById('discoverAddBtn').style.display = (newChannels.length || missing.length) ? '' : 'none';
            document.querySelectorAll('.cam-check-add, .cam-check-remove').forEach(function(cb) {
                cb.addEventListener('change', updateDiscoverCount);
            });
        })
        .catch(function() {
            document.getElementById('discoverBody').innerHTML = '<p style="color:#ff4444;padding:10px">✗ Network error. Check that the recorder URL is reachable from this server.</p>';
        })
        .finally(function() { btn.disabled = false; btn.textContent = 'Discover Cameras'; });
}

function toggleAll(master) {
    document.querySelectorAll('.cam-check-add').forEach(function(cb) {
        cb.checked = master.checked;
    });
    updateDiscoverCount();
}

function updateDiscoverCount() {
    var adding   = document.querySelectorAll('.cam-check-add:checked').length;
    var removing = document.querySelectorAll('.cam-check-remove:checked').length;
    var parts = [];
    if (adding)   parts.push(adding + ' to add');
    if (removing) parts.push(removing + ' to remove');
    document.getElementById('discoverCount').textContent = parts.join(', ');
}

function applyDiscoverChanges() {
    var cameras = [];
    document.querySelectorAll('.cam-check-add:checked').forEach(function(cb) {
        cameras.push({ name: cb.dataset.name, channel: parseInt(cb.dataset.channel), ip: cb.dataset.ip || '' });
    });
    var removeIds = [];
    document.querySelectorAll('.cam-check-remove:checked').forEach(function(cb) {
        removeIds.push(cb.dataset.id);
    });
    if (cameras.length === 0 && removeIds.length === 0) { alert('Nothing selected to add or remove.'); return; }
    document.getElementById('bulkRecId').value = discoverRecId;
    document.getElementById('bulkCamerasJson').value = JSON.stringify(cameras);
    document.getElementById('bulkRemoveIdsJson').value = JSON.stringify(removeIds);
    document.getElementById('bulkAddForm').submit();
}

function closeDiscoverModal() {
    document.getElementById('discoverModal').classList.remove('active');
}

function checkTime(recId) {
    document.getElementById('timeModal').classList.add('active');
    document.getElementById('timeBody').innerHTML = '<p class="muted" style="text-align:center;padding:20px">Checking device clocks…</p>';
    fetch('check_time.php?rec_id=' + encodeURIComponent(recId) + '&t=' + Date.now())
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.ok) {
                document.getElementById('timeBody').innerHTML = '<p style="color:var(--danger);padding:10px">✗ ' + data.message + '</p>';
                return;
            }
            var html = '<p style="font-size:12px;color:var(--text-dim);margin:0 0 16px">Bangkok time (server): <strong style="color:#fff;font-family:var(--mono)">' + data.server_time + '</strong></p>';
            html += '<table style="width:100%;border-collapse:collapse;font-size:13px">';
            html += '<thead><tr><th style="text-align:left;padding:6px 8px;color:var(--text-dim);font-weight:600;border-bottom:1px solid var(--border)">Device</th>';
            html += '<th style="text-align:left;padding:6px 8px;color:var(--text-dim);font-weight:600;border-bottom:1px solid var(--border)">Device Time</th>';
            html += '<th style="text-align:right;padding:6px 8px;color:var(--text-dim);font-weight:600;border-bottom:1px solid var(--border)">Offset</th></tr></thead><tbody>';
            html += timeRow(data.nvr, true);
            if (data.cameras.length === 0) {
                html += '<tr><td colspan="3" style="padding:12px 8px;color:var(--text-dim);font-size:12px">No cameras with stored IPs to check directly. Use Discover Cameras to populate IPs.</td></tr>';
            } else {
                data.cameras.forEach(function(c) { html += timeRow(c, false); });
            }
            html += '</tbody></table>';
            document.getElementById('timeBody').innerHTML = html;
        })
        .catch(function() {
            document.getElementById('timeBody').innerHTML = '<p style="color:var(--danger);padding:10px">✗ Request failed.</p>';
        });
}

function timeRow(r, isNvr) {
    var prefix = isNvr ? '<span class="badge" style="margin-right:6px">NVR</span>' : '';
    var label  = prefix + r.label;
    var ip     = r.ip ? '<br><span style="font-size:11px;color:var(--text-dim);font-family:var(--mono)">' + r.ip + '</span>' : '';
    if (!r.ok) {
        return '<tr style="border-bottom:1px solid var(--border)">'
            + '<td style="padding:8px">' + label + ip + '</td>'
            + '<td colspan="2" style="padding:8px;color:var(--text-dim);font-size:12px">— ' + r.error + '</td></tr>';
    }
    var sec    = r.offset_sec;
    var absSec = Math.abs(sec);
    var color  = absSec <= 30 ? 'var(--accent)' : (absSec <= 300 ? '#ffaa00' : 'var(--danger)');
    var offStr;
    if (absSec <= 2)       offStr = 'On time';
    else if (sec > 0)      offStr = absSec + 's behind';
    else                   offStr = absSec + 's ahead';
    var mode = r.mode ? '<br><span style="font-size:11px;color:var(--text-dim)">' + r.mode + '</span>' : '';
    return '<tr style="border-bottom:1px solid var(--border)">'
        + '<td style="padding:8px">' + label + ip + '</td>'
        + '<td style="padding:8px;font-family:var(--mono);font-size:12px">' + r.time + mode + '</td>'
        + '<td style="padding:8px;text-align:right;font-family:var(--mono);font-weight:700;color:' + color + '">' + offStr + '</td></tr>';
}

function closeTimeModal() {
    document.getElementById('timeModal').classList.remove('active');
}

function openChangePass(uid, username) {
    document.getElementById('changePassUserId').value = uid;
    document.getElementById('changePassTitle').textContent = 'Change Password — ' + username;
    document.getElementById('changePassInput').value = '';
    document.getElementById('changePassModal').classList.add('active');
    setTimeout(function() { document.getElementById('changePassInput').focus(); }, 50);
}
function closeChangePass() {
    document.getElementById('changePassModal').classList.remove('active');
}

var _ntpRecId = '';
function openNtp(recId, recName) {
    _ntpRecId = recId;
    document.getElementById('ntpTitle').textContent = 'Enable NTP — ' + recName;
    document.getElementById('ntpResult').style.display = 'none';
    document.getElementById('ntpResult').innerHTML = '';
    document.getElementById('ntpApplyBtn').disabled = false;
    document.getElementById('ntpApplyBtn').textContent = 'Enable NTP';
    document.getElementById('ntpModal').classList.add('active');
    setTimeout(function() { document.getElementById('ntpHost').focus(); }, 50);
}
function closeNtpModal() {
    document.getElementById('ntpModal').classList.remove('active');
}
function applyNtp() {
    var host = document.getElementById('ntpHost').value.trim();
    if (!host) { alert('Please enter an NTP server hostname.'); return; }
    var btn = document.getElementById('ntpApplyBtn');
    btn.disabled = true;
    btn.textContent = 'Applying…';
    var res = document.getElementById('ntpResult');
    res.style.display = 'none';
    res.innerHTML = '';
    fetch('set_ntp.php?rec_id=' + encodeURIComponent(_ntpRecId) + '&ntp_host=' + encodeURIComponent(host) + '&t=' + Date.now())
        .then(function(r) { return r.json(); })
        .then(function(d) {
            var color = d.ok ? (d.partial ? '#ffaa00' : 'var(--accent)') : 'var(--danger)';
            res.innerHTML = '<p style="margin:0;font-size:13px;color:' + color + '">' + (d.ok ? (d.partial ? '⚠ ' : '✓ ') : '✗ ') + d.message + '</p>';
            res.style.display = '';
            btn.disabled = false;
            btn.textContent = 'Enable NTP';
        })
        .catch(function() {
            res.innerHTML = '<p style="margin:0;font-size:13px;color:var(--danger)">✗ Request failed.</p>';
            res.style.display = '';
            btn.disabled = false;
            btn.textContent = 'Enable NTP';
        });
}
</script>
<script src="assets/monitor.js"></script>
</body>
</html>
