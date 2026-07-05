<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

require_login();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!validate_csrf_token()) {
        flash_toast('Security token expired. Refresh the page and try again.', 'error');
    } elseif ($newPassword !== $confirmPassword) {
        flash_toast('New passwords do not match.', 'error');
    } elseif ($errors = password_strength_errors($newPassword)) {
        flash_toast(implode(' ', $errors), 'error');
    } else {
        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([(int) $user['id']]);
        $hash = (string) $stmt->fetchColumn();
        if (!password_verify($currentPassword, $hash)) {
            flash_toast('Current password is incorrect.', 'error');
        } else {
            $stmt = db()->prepare('UPDATE users SET password_hash = ?, force_password_change = 0 WHERE id = ?');
            $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $user['id']]);
            audit_log((int) $user['id'], 'password_changed');
            flash_toast('Password changed successfully.', 'success');
            header('Location: ' . app_url('flashcards.php'));
            exit;
        }
    }
}

$pageTitle = 'Change Password';
require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center py-4">
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 fw-bold mb-2">Change Password</h1>
                <p class="text-secondary">Your account must use a new password before continuing.</p>
                <form method="post">
                    <?= csrf_input() ?>
                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current password</label>
                        <input class="form-control" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new_password">New password</label>
                        <input class="form-control" type="password" id="new_password" name="new_password" autocomplete="new-password" required>
                        <div class="form-text">Use at least 10 characters with uppercase, lowercase, number, and special character.</div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="confirm_password">Confirm new password</label>
                        <input class="form-control" type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
                    </div>
                    <button class="btn btn-primary" type="submit">Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
