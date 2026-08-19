<?php
require_once __DIR__ . '/includes/auth.php';
requireAdmin();

$csrf    = csrfToken();
$message = '';
$msgType = 'success';

const VALID_PERMS = ['security_cam', 'car_cam', 'snapshots', 'solar_cell'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf'] ?? '')) {
        $message = 'Invalid request token.';
        $msgType = 'error';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'add_user') {
            $uname = trim($_POST['new_username'] ?? '');
            $upass = $_POST['new_password'] ?? '';
            $urole = in_array($_POST['new_role'] ?? '', ['admin', 'viewer']) ? $_POST['new_role'] : 'viewer';
            $uperms = $urole === 'admin'
                ? VALID_PERMS
                : array_values(array_intersect($_POST['permissions'] ?? [], VALID_PERMS));

            if ($uname === '') {
                $message = 'Username is required.'; $msgType = 'error';
            } elseif (strlen($upass) < 6) {
                $message = 'Password must be at least 6 characters.'; $msgType = 'error';
            } else {
                $users = loadUsers();
                $exists = false;
                foreach ($users as $u) {
                    if (strtolower($u['username']) === strtolower($uname)) { $exists = true; break; }
                }
                if ($exists) {
                    $message = 'Username already exists.'; $msgType = 'error';
                } else {
                    $users[] = [
                        'id'            => generateId(),
                        'username'      => $uname,
                        'password_hash' => password_hash($upass, PASSWORD_BCRYPT),
                        'role'          => $urole,
                        'permissions'   => $uperms,
                    ];
                    saveUsers($users);
                    $message = 'User "' . htmlspecialchars($uname) . '" added.';
                }
            }

        } elseif ($action === 'edit_user') {
            $uid   = $_POST['user_id'] ?? '';
            $urole = in_array($_POST['role'] ?? '', ['admin', 'viewer']) ? $_POST['role'] : 'viewer';
            $uperms = $urole === 'admin'
                ? VALID_PERMS
                : array_values(array_intersect($_POST['permissions'] ?? [], VALID_PERMS));

            $users      = loadUsers();
            $adminCount = count(array_filter($users, function($u) { return $u['role'] === 'admin'; }));
            $found      = false;
            foreach ($users as &$u) {
                if ($u['id'] !== $uid) continue;
                if ($u['role'] === 'admin' && $urole !== 'admin' && $adminCount <= 1) {
                    $message = 'Cannot demote the last administrator.'; $msgType = 'error'; break;
                }
                $u['role']        = $urole;
                $u['permissions'] = $uperms;
                $found = true;
                break;
            }
            unset($u);
            if ($found && !$message) { saveUsers($users); $message = 'User updated.'; }
            elseif (!$found && !$message) { $message = 'User not found.'; $msgType = 'error'; }

        } elseif ($action === 'change_password') {
            $uid    = $_POST['user_id'] ?? '';
            $newpwd = $_POST['new_password'] ?? '';
            if (strlen($newpwd) < 6) {
                $message = 'Password must be at least 6 characters.'; $msgType = 'error';
            } else {
                $users = loadUsers();
                $found = false;
                foreach ($users as &$u) {
                    if ($u['id'] !== $uid) continue;
                    $u['password_hash'] = password_hash($newpwd, PASSWORD_BCRYPT);
                    $found = true; break;
                }
                unset($u);
                if ($found) { saveUsers($users); $message = 'Password changed.'; }
                else { $message = 'User not found.'; $msgType = 'error'; }
            }

        } elseif ($action === 'delete_user') {
            $uid = $_POST['user_id'] ?? '';
            if ($uid === ($_SESSION['user_id'] ?? '')) {
                $message = 'You cannot delete your own account.'; $msgType = 'error';
            } else {
                $users      = loadUsers();
                $target     = null;
                foreach ($users as $u) { if ($u['id'] === $uid) { $target = $u; break; } }
                $adminCount = count(array_filter($users, function($u) { return $u['role'] === 'admin'; }));
                if ($target && $target['role'] === 'admin' && $adminCount <= 1) {
                    $message = 'Cannot delete the last administrator.'; $msgType = 'error';
                } else {
                    saveUsers(array_values(array_filter($users, function($u) use ($uid) { return $u['id'] !== $uid; })));
                    $message = 'User deleted.';
                }
            }
        }
    }
}

$users         = loadUsers();
$sessionUserId = $_SESSION['user_id'] ?? '';

function permIcon(array $userPerms, string $perm, bool $isAdmin): string {
    if ($isAdmin || in_array($perm, $userPerms)) {
        return '<span style="color:var(--accent);font-weight:600">✓</span>';
    }
    return '<span style="color:var(--text-muted)">—</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>User Management — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__.'./assets/style.css') ?>">
</head>
<body class="admin-page">
<?php $mainTab = 'admin'; $subTab = 'users'; include __DIR__ . '/includes/app_nav.php'; ?>

<div class="admin-body">

    <?php if ($message): ?>
        <div class="alert alert-<?= $msgType ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <!-- User Table -->
    <div class="admin-card" style="padding:0;overflow:hidden">
        <table class="user-table">
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Role</th>
                    <th style="text-align:center">Security</th>
                    <th style="text-align:center">Car Cam</th>
                    <th style="text-align:center">Snapshots</th>
                    <th style="text-align:center">Solar</th>
                    <th style="text-align:right">Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u):
                $isMe    = $u['id'] === $sessionUserId;
                $uIsAdmin = $u['role'] === 'admin';
                $uPerms  = $u['permissions'] ?? VALID_PERMS;
            ?>
            <tr>
                <td>
                    <?= htmlspecialchars($u['username']) ?>
                    <?php if ($isMe): ?><span class="badge" style="opacity:.5;margin-left:4px">you</span><?php endif; ?>
                </td>
                <td><span class="badge"><?= htmlspecialchars($u['role']) ?></span></td>
                <td style="text-align:center"><?= permIcon($uPerms, 'security_cam', $uIsAdmin) ?></td>
                <td style="text-align:center"><?= permIcon($uPerms, 'car_cam',      $uIsAdmin) ?></td>
                <td style="text-align:center"><?= permIcon($uPerms, 'snapshots',    $uIsAdmin) ?></td>
                <td style="text-align:center"><?= permIcon($uPerms, 'solar_cell',   $uIsAdmin) ?></td>
                <td style="text-align:right">
                    <button class="btn btn-ghost btn-xs"
                        onclick="openEdit(<?= htmlspecialchars(json_encode(['id' => $u['id'], 'username' => $u['username'], 'role' => $u['role'], 'permissions' => $uPerms])) ?>)">Edit</button>
                    <button class="btn btn-ghost btn-xs"
                        onclick="openChangePass(<?= htmlspecialchars(json_encode($u['id'])) ?>, <?= htmlspecialchars(json_encode($u['username'])) ?>)">Password</button>
                    <?php if (!$isMe): ?>
                    <form method="post" style="display:inline" onsubmit="return confirm(<?= htmlspecialchars(json_encode('Delete user ' . $u['username'] . '?')) ?>)">
                        <input type="hidden" name="csrf"    value="<?= $csrf ?>">
                        <input type="hidden" name="action"  value="delete_user">
                        <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-xs">Delete</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Add User -->
    <div class="admin-card">
        <h2>Add User</h2>
        <form method="post" class="inline-form">
            <input type="hidden" name="csrf"   value="<?= $csrf ?>">
            <input type="hidden" name="action" value="add_user">
            <div class="form-row">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="new_username" required>
                </div>
                <div class="form-group">
                    <label>Password <span class="muted">(min 6 chars)</span></label>
                    <input type="password" name="new_password" required minlength="6">
                </div>
                <div class="form-group">
                    <label>Role</label>
                    <select name="new_role" id="addRole" onchange="syncAddPerms(this.value)">
                        <option value="viewer">Viewer</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
            </div>
            <div id="addPermsRow" style="display:flex;gap:20px;margin-top:12px;flex-wrap:wrap">
                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                    <input type="checkbox" name="permissions[]" value="security_cam" checked> Security Section
                </label>
                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                    <input type="checkbox" name="permissions[]" value="car_cam" checked> Car Camera Section
                </label>
                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                    <input type="checkbox" name="permissions[]" value="snapshots"> Trigger Snapshots
                </label>
                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                    <input type="checkbox" name="permissions[]" value="solar_cell"> Solar Section
                </label>
            </div>
            <div style="margin-top:16px">
                <button type="submit" class="btn btn-primary btn-sm">Add User</button>
            </div>
        </form>
    </div>

</div>

<!-- Edit User Modal -->
<div id="editModal" class="modal" onclick="closeEdit()">
    <div class="modal-box modal-sm" onclick="event.stopPropagation()">
        <div class="modal-head">
            <span id="editTitle">Edit User</span>
            <button class="modal-close" onclick="closeEdit()">✕</button>
        </div>
        <form method="post">
            <div class="modal-body" style="padding:20px;display:flex;flex-direction:column;gap:14px">
                <input type="hidden" name="csrf"    value="<?= $csrf ?>">
                <input type="hidden" name="action"  value="edit_user">
                <input type="hidden" name="user_id" id="editUserId">
                <div class="form-group" style="margin:0">
                    <label>Role</label>
                    <select name="role" id="editRole" onchange="syncEditPerms(this.value)" style="width:100%">
                        <option value="viewer">Viewer</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div>
                    <label style="display:block;margin-bottom:8px;font-size:12px;color:var(--text-dim)">Permissions</label>
                    <div id="editPermsRow" style="display:flex;flex-direction:column;gap:8px">
                        <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer">
                            <input type="checkbox" name="permissions[]" value="security_cam" id="ep_security"> Security Section
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer">
                            <input type="checkbox" name="permissions[]" value="car_cam" id="ep_car"> Car Camera Section
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer">
                            <input type="checkbox" name="permissions[]" value="snapshots" id="ep_snap"> Trigger Snapshots
                        </label>
                        <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer">
                            <input type="checkbox" name="permissions[]" value="solar_cell" id="ep_solar"> Solar Section
                        </label>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <span></span>
                <button type="submit" class="btn btn-primary btn-sm">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Change Password Modal -->
<div id="changePassModal" class="modal" onclick="closeChangePass()">
    <div class="modal-box modal-sm" onclick="event.stopPropagation()">
        <div class="modal-head">
            <span id="changePassTitle">Change Password</span>
            <button class="modal-close" onclick="closeChangePass()">✕</button>
        </div>
        <form method="post">
            <div class="modal-body" style="padding:20px;display:flex;flex-direction:column;gap:12px">
                <input type="hidden" name="csrf"    value="<?= $csrf ?>">
                <input type="hidden" name="action"  value="change_password">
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

<script>
function syncAddPerms(role) {
    var row = document.getElementById('addPermsRow');
    var boxes = row.querySelectorAll('input[type=checkbox]');
    boxes.forEach(function(cb) { cb.disabled = role === 'admin'; if (role === 'admin') cb.checked = true; });
}

function syncEditPerms(role) {
    var boxes = document.querySelectorAll('#editPermsRow input[type=checkbox]');
    boxes.forEach(function(cb) { cb.disabled = role === 'admin'; if (role === 'admin') cb.checked = true; });
}

function openEdit(user) {
    document.getElementById('editUserId').value = user.id;
    document.getElementById('editTitle').textContent  = 'Edit — ' + user.username;
    document.getElementById('editRole').value  = user.role;
    document.getElementById('ep_security').checked = user.permissions.indexOf('security_cam') !== -1;
    document.getElementById('ep_car').checked      = user.permissions.indexOf('car_cam')      !== -1;
    document.getElementById('ep_snap').checked     = user.permissions.indexOf('snapshots')    !== -1;
    document.getElementById('ep_solar').checked    = user.permissions.indexOf('solar_cell')   !== -1;
    syncEditPerms(user.role);
    document.getElementById('editModal').classList.add('active');
}
function closeEdit() { document.getElementById('editModal').classList.remove('active'); }

function openChangePass(uid, username) {
    document.getElementById('changePassUserId').value      = uid;
    document.getElementById('changePassTitle').textContent = 'Change Password — ' + username;
    document.getElementById('changePassInput').value       = '';
    document.getElementById('changePassModal').classList.add('active');
    setTimeout(function() { document.getElementById('changePassInput').focus(); }, 50);
}
function closeChangePass() { document.getElementById('changePassModal').classList.remove('active'); }
</script>
<script src="assets/monitor.js"></script>
</body>
</html>
