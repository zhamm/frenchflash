<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

require_admin();
require_password_current();
require_csrf();

$currentUser = current_user();
$currentUserId = (int) $currentUser['id'];
$action = (string) ($_POST['action'] ?? $_GET['action'] ?? 'list');

function clean_username(string $value): string
{
    return trim(preg_replace('/\s+/', '', $value) ?? '');
}

function valid_role(string $role): bool
{
    return in_array($role, ['admin', 'user'], true);
}

function require_user_row(int $id): array
{
    $stmt = db()->prepare('SELECT id, username, role, force_password_change, created_at, updated_at FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_response(['success' => false, 'message' => 'User not found.'], 404);
    }

    return $row;
}

function admin_count(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
}

try {
    if ($action === 'list') {
        $stmt = db()->query('SELECT id, username, role, force_password_change, created_at, updated_at FROM users ORDER BY username ASC');
        json_response(['success' => true, 'items' => $stmt->fetchAll(), 'current_user_id' => $currentUserId]);
    }

    if ($action === 'create') {
        $username = clean_username((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? 'user');
        $forcePasswordChange = isset($_POST['force_password_change']) ? 1 : 0;

        if ($username === '' || strlen($username) > 100) {
            json_response(['success' => false, 'message' => 'Username is required and must be 100 characters or fewer.'], 422);
        }
        if (!preg_match('/^[A-Za-z0-9_.@-]+$/', $username)) {
            json_response(['success' => false, 'message' => 'Username may contain letters, numbers, dots, underscores, hyphens, and @.'], 422);
        }
        if (!valid_role($role)) {
            json_response(['success' => false, 'message' => 'Invalid role.'], 422);
        }
        if ($errors = password_strength_errors($password)) {
            json_response(['success' => false, 'message' => implode(' ', $errors)], 422);
        }

        $stmt = db()->prepare('INSERT INTO users (username, password_hash, role, force_password_change) VALUES (?, ?, ?, ?)');
        $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $role, $forcePasswordChange]);
        audit_log($currentUserId, 'user_created', $username);
        json_response(['success' => true, 'message' => 'User created successfully.']);
    }

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $row = require_user_row($id);
        $username = clean_username((string) ($_POST['username'] ?? ''));
        $role = (string) ($_POST['role'] ?? 'user');
        $password = (string) ($_POST['password'] ?? '');
        $forcePasswordChange = isset($_POST['force_password_change']) ? 1 : 0;

        if ($username === '' || strlen($username) > 100) {
            json_response(['success' => false, 'message' => 'Username is required and must be 100 characters or fewer.'], 422);
        }
        if (!preg_match('/^[A-Za-z0-9_.@-]+$/', $username)) {
            json_response(['success' => false, 'message' => 'Username may contain letters, numbers, dots, underscores, hyphens, and @.'], 422);
        }
        if (!valid_role($role)) {
            json_response(['success' => false, 'message' => 'Invalid role.'], 422);
        }
        if ($row['role'] === 'admin' && $role !== 'admin' && admin_count() <= 1) {
            json_response(['success' => false, 'message' => 'You cannot demote the last admin user.'], 422);
        }
        if ($id === $currentUserId && $role !== 'admin') {
            json_response(['success' => false, 'message' => 'You cannot remove your own admin role.'], 422);
        }

        if ($password !== '') {
            if ($errors = password_strength_errors($password)) {
                json_response(['success' => false, 'message' => implode(' ', $errors)], 422);
            }
            $stmt = db()->prepare('UPDATE users SET username = ?, role = ?, force_password_change = ?, password_hash = ? WHERE id = ?');
            $stmt->execute([$username, $role, $forcePasswordChange, password_hash($password, PASSWORD_DEFAULT), $id]);
        } else {
            $stmt = db()->prepare('UPDATE users SET username = ?, role = ?, force_password_change = ? WHERE id = ?');
            $stmt->execute([$username, $role, $forcePasswordChange, $id]);
        }

        audit_log($currentUserId, 'user_updated', (string) $id);
        json_response(['success' => true, 'message' => 'User updated successfully.']);
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        $row = require_user_row($id);

        if ($id === $currentUserId) {
            json_response(['success' => false, 'message' => 'You cannot delete your own account.'], 422);
        }
        if ($row['role'] === 'admin' && admin_count() <= 1) {
            json_response(['success' => false, 'message' => 'You cannot delete the last admin user.'], 422);
        }

        $stmt = db()->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$id]);
        audit_log($currentUserId, 'user_deleted', (string) $id);
        json_response(['success' => true, 'message' => 'User deleted successfully.']);
    }

    json_response(['success' => false, 'message' => 'Invalid request.'], 400);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        json_response(['success' => false, 'message' => 'That username is already in use.'], 409);
    }
    json_response(['success' => false, 'message' => 'Request failed.'], 500);
} catch (Throwable $e) {
    json_response(['success' => false, 'message' => 'Request failed: ' . $e->getMessage()], 500);
}