<?php
require_once __DIR__ . '/config.php';

// ── User store ───────────────────────────────────────────────────────────────

function loadUsers(): array {
    if (!file_exists(AUTH_FILE)) return [];
    $data = json_decode(file_get_contents(AUTH_FILE), true);
    if (!is_array($data)) return [];
    if (isset($data['users'])) return $data['users'];
    if (isset($data['username'], $data['password_hash'])) {
        return [['id' => bin2hex(random_bytes(8)), 'username' => $data['username'], 'password_hash' => $data['password_hash'], 'role' => 'admin']];
    }
    return [];
}

function saveUsers(array $users): void {
    file_put_contents(AUTH_FILE, json_encode(['users' => array_values($users)], JSON_PRETTY_PRINT));
}

// ── Session / access control ─────────────────────────────────────────────────

function requireLogin(): void {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['logged_in'])) {
        header('Location: login.php');
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        header('Location: dashboard.php');
        exit;
    }
}

function isAdmin(): bool {
    return ($_SESSION['role'] ?? '') === 'admin';
}

function hasPermission(string $perm): bool {
    if (isAdmin()) return true;
    // Sessions without permissions key (pre-permission-system logins) get full access
    if (!array_key_exists('permissions', $_SESSION)) return true;
    return in_array($perm, $_SESSION['permissions']);
}

function requirePermission(string $perm): void {
    requireLogin();
    if (hasPermission($perm)) return;
    $fallback = 'dashboard.php';
    header('Location: ' . $fallback);
    exit;
}

function isSetupRequired(): bool {
    return empty(loadUsers());
}

function logLoginAttempt(string $username, bool $success): void {
    $logFile = CONFIG_DIR . 'login_log.json';
    $log = file_exists($logFile) ? (json_decode(file_get_contents($logFile), true) ?: []) : [];
    $log[] = [
        'time'     => date('Y-m-d H:i:s'),
        'username' => $username,
        'status'   => $success ? 'success' : 'failed',
        'ip'       => $_SERVER['REMOTE_ADDR'] ?? '',
    ];
    if (count($log) > 2000) $log = array_slice($log, -2000);
    file_put_contents($logFile, json_encode($log, JSON_UNESCAPED_UNICODE), LOCK_EX);
}
