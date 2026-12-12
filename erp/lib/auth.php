<?php
require_once __DIR__ . '/helpers.php';

/** Currently logged-in user row or null. */
function current_user(): ?array {
    static $u = null;
    static $loaded = false;
    if (!$loaded) {
        $loaded = true;
        if (!empty($_SESSION['user_id'])) {
            $u = qr('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['user_id']]);
        }
    }
    return $u;
}

function login(string $username, string $password): bool {
    $u = qr('SELECT * FROM users WHERE username = ? AND active = 1', [$username]);
    if ($u && password_verify($password, $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $u['id'];
        audit('login', 'User ' . $u['username'] . ' logged in');
        return true;
    }
    return false;
}

function logout(): void {
    audit('logout', 'User logged out');
    session_destroy();
}

/** Require a logged-in user; redirect to login otherwise. */
function require_login(): array {
    $u = current_user();
    if (!$u) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
    return $u;
}

/** Require one of the given roles (admin implies everything). */
function require_role(array $roles): array {
    $u = require_login();
    if ($u['role'] !== 'admin' && !in_array($u['role'], $roles, true)) {
        http_response_code(403);
        exit('403 — Your role (' . e($u['role']) . ') cannot access this module.');
    }
    return $u;
}

/** Whether the current user may see a nav/module key. */
function can(string $module): bool {
    $u = current_user();
    if (!$u) return false;
    if ($u['role'] === 'admin') return true;
    $staff = ['dashboard', 'contacts', 'products', 'inventory', 'quotes', 'invoices', 'purchase_orders', 'bills'];
    $manager = array_merge($staff, ['payments', 'journal', 'reports', 'settings']);
    return in_array($module, $u['role'] === 'manager' ? $manager : $staff, true);
}
