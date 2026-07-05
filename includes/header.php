<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/settings.php';

$pageTitle = $pageTitle ?? APP_NAME;
$user = current_user();
$darkModeEnabled = $user ? get_setting((int) $user['id'], 'ui_dark_mode', '0') === '1' : false;
$toasts = consume_toasts();
?>
<!doctype html>
<html lang="en" data-bs-theme="<?= $darkModeEnabled ? 'dark' : 'light' ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(generate_csrf_token()) ?>">
    <title><?= e($pageTitle) ?> - <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/output.css?v=20260529-5">
    <?= $extraHead ?? '' ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/app.js?v=20260529-2"></script>
</head>
<body class="bg-body-tertiary min-vh-100 d-flex flex-column">
<?php if ($user): ?>
<nav class="navbar navbar-expand-lg bg-body border-bottom sticky-top">
    <div class="container">
        <a class="navbar-brand fw-semibold" href="<?= e(app_url('flashcards.php')) ?>"><?= e(APP_NAME) ?></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                <li class="nav-item"><a class="nav-link" href="<?= e(app_url('flashcards.php')) ?>">Flash Cards</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= e(app_url('admin.php')) ?>">Admin</a></li>
                <li class="nav-item"><a class="nav-link" href="<?= e(app_url('help.php')) ?>">Help</a></li>
                <?php if (is_admin()): ?>
                <li class="nav-item"><a class="nav-link" href="<?= e(app_url('config.php')) ?>">Config</a></li>
                <?php endif; ?>
                <li class="nav-item dropdown ms-lg-2">
                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <?= e((string) $user['username']) ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="<?= e(app_url('change_password.php')) ?>">Change Password</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <div class="dropdown-item-text">
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="darkModeToggle" <?= $darkModeEnabled ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="darkModeToggle">Dark mode</label>
                                </div>
                            </div>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= e(app_url('logout.php')) ?>">Logout</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
<?php endif; ?>
<main class="flex-grow-1 py-4">
    <div class="container">
