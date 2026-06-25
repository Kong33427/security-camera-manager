<?php
require_once __DIR__ . '/includes/auth.php';

if (!isSetupRequired()) {
    header('Location: index.php');
    exit;
}

$error = '';
$done  = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password']         ?? '';
    $confirm  = $_POST['confirm']          ?? '';

    if ($username === '' || $password === '') {
        $error = 'Username and password are required.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        if (!is_dir(CONFIG_DIR)) mkdir(CONFIG_DIR, 0755, true);
        saveUsers([['id' => generateId(), 'username' => $username, 'password_hash' => password_hash($password, PASSWORD_BCRYPT), 'role' => 'admin']]);
        saveCameras(['recorders' => []]);
        $done = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Setup — Security Camera Manager</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-page">
<div class="auth-card">
    <div class="auth-logo">
        <svg width="48" height="48" viewBox="0 0 48 48" fill="none"><circle cx="24" cy="24" r="24" fill="#00ff88" fill-opacity=".12"/><path d="M12 18l6-4h12l6 4v12l-6 4H18l-6-4V18z" stroke="#00ff88" stroke-width="2" fill="none"/><circle cx="24" cy="24" r="5" fill="#00ff88"/></svg>
    </div>
    <h1>Initial Setup</h1>
    <p class="auth-sub">Create your administrator account to get started.</p>

    <?php if ($done): ?>
        <div class="alert alert-success">Setup complete! <a href="login.php">Log in now</a></div>
    <?php else: ?>
        <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="post" autocomplete="off">
            <label>Username</label>
            <input type="text" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required autofocus>
            <label>Password</label>
            <input type="password" name="password" required>
            <label>Confirm Password</label>
            <input type="password" name="confirm" required>
            <button type="submit" class="btn btn-primary btn-full">Create Account</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
