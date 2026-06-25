<?php
require_once __DIR__ . '/includes/auth.php';

if (isSetupRequired()) { header('Location: setup.php'); exit; }
if (session_status() === PHP_SESSION_NONE) session_start();
if (!empty($_SESSION['logged_in'])) { header('Location: dashboard.php'); exit; }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    foreach (loadUsers() as $user) {
        if ($user['username'] === $username && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['logged_in']   = true;
            $_SESSION['username']    = $user['username'];
            $_SESSION['role']        = $user['role'];
            $_SESSION['user_id']     = $user['id'];
            $_SESSION['permissions'] = $user['role'] === 'admin'
                ? ['security_cam', 'car_cam', 'snapshots']
                : ($user['permissions'] ?? ['security_cam', 'car_cam']);
            logLoginAttempt($username, true);
            header('Location: dashboard.php');
            exit;
        }
    }
    logLoginAttempt($username, false);
    $error = 'Invalid username or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-page">
<div class="auth-card">
    <div class="auth-logo">
        <svg width="48" height="48" viewBox="0 0 48 48" fill="none"><circle cx="24" cy="24" r="24" fill="#00ff88" fill-opacity=".12"/><path d="M12 18l6-4h12l6 4v12l-6 4H18l-6-4V18z" stroke="#00ff88" stroke-width="2" fill="none"/><circle cx="24" cy="24" r="5" fill="#00ff88"/></svg>
    </div>
    <h1>Security Camera Manager</h1>
    <p class="auth-sub">Sign in to access the live view dashboard.</p>

    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
        <label>Username</label>
        <input type="text" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required autofocus>
        <label>Password</label>
        <input type="password" name="password" required>
        <button type="submit" class="btn btn-primary btn-full">Sign In</button>
    </form>
</div>
</body>
</html>
