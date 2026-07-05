<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';

if (current_user()) {
    header('Location: ' . app_url('flashcards.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        flash_toast('Security token expired. Refresh the page and try again.', 'error');
    } else {
        $result = login_user(trim((string) ($_POST['username'] ?? '')), (string) ($_POST['password'] ?? ''));
        flash_toast($result['message'], $result['success'] ? 'success' : 'error');
        if ($result['success']) {
            header('Location: ' . app_url(((int) ($result['force_password_change'] ?? 0) === 1) ? 'change_password.php' : 'flashcards.php'));
            exit;
        }
    }
}

$pageTitle = 'Login';
require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center align-items-center py-5">
    <div class="col-12 col-sm-10 col-md-7 col-lg-5 col-xl-4">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4 p-md-5">
                <h1 class="h3 fw-bold mb-1">French Flash Cards</h1>
                <p class="text-secondary mb-4">Sign in to study your vocabulary.</p>
                <form method="post" novalidate>
                    <?= csrf_input() ?>
                    <div class="mb-3">
                        <label for="username" class="form-label">Username</label>
                        <input id="username" name="username" class="form-control form-control-lg" autocomplete="username" required autofocus>
                    </div>
                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <input id="password" type="password" name="password" class="form-control form-control-lg" autocomplete="current-password" required>
                    </div>
                    <button class="btn btn-primary btn-lg w-100" type="submit">Login</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
