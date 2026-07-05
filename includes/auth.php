<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/toast.php';

function audit_log(?int $userId, string $action, ?string $details = null): void
{
    $stmt = db()->prepare('INSERT INTO audit_log (user_id, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([
        $userId,
        $action,
        $details,
        $_SERVER['REMOTE_ADDR'] ?? null,
        $_SERVER['HTTP_USER_AGENT'] ?? null,
    ]);
}

function current_user(): ?array
{
    static $user = null;
    static $loaded = false;

    if ($loaded) {
        return $user;
    }

    $loaded = true;
    $userId = $_SESSION['user_id'] ?? null;
    if (!$userId) {
        return null;
    }

    $stmt = db()->prepare('SELECT id, username, role, force_password_change, created_at FROM users WHERE id = ?');
    $stmt->execute([(int) $userId]);
    $user = $stmt->fetch() ?: null;

    return $user;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && $user['role'] === 'admin';
}

function require_admin(): void
{
    require_login();

    if (is_admin()) {
        return;
    }

    if (wants_json()) {
        json_response(['success' => false, 'message' => 'Administrator access is required.'], 403);
    }

    http_response_code(403);
    echo 'Administrator access is required.';
    exit;
}

function require_login(): void
{
    if (current_user() !== null) {
        return;
    }

    if (wants_json()) {
        json_response(['success' => false, 'message' => 'Please log in again.'], 401);
    }

    header('Location: ' . app_url('login.php'));
    exit;
}

function require_password_current(): void
{
    $user = current_user();
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($user && (int) $user['force_password_change'] === 1 && !in_array($script, ['change_password.php', 'logout.php'], true)) {
        header('Location: ' . app_url('change_password.php'));
        exit;
    }
}

function password_strength_errors(string $password): array
{
    $errors = [];
    if (strlen($password) < 10) {
        $errors[] = 'Password must be at least 10 characters.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must include an uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must include a lowercase letter.';
    }
    if (!preg_match('/\d/', $password)) {
        $errors[] = 'Password must include a number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must include a special character.';
    }

    return $errors;
}

function login_user(string $username, string $password): array
{
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $stmt = db()->prepare("SELECT COUNT(*) FROM audit_log WHERE action = 'login_failed' AND ip_address = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)");
    $stmt->execute([$ipAddress]);
    if ((int) $stmt->fetchColumn() >= 8) {
        return ['success' => false, 'message' => 'Too many failed attempts. Try again in 15 minutes.'];
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        audit_log($user['id'] ?? null, 'login_failed', 'Username: ' . $username);
        return ['success' => false, 'message' => 'Invalid username or password.'];
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    unset($_SESSION['csrf_token']);
    audit_log((int) $user['id'], 'login_success');

    return ['success' => true, 'message' => 'Welcome back.', 'force_password_change' => (int) $user['force_password_change']];
}

function logout_user(): void
{
    if ($user = current_user()) {
        audit_log((int) $user['id'], 'logout');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
