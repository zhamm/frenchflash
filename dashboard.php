<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();
require_password_current();

$user = current_user();
$stmt = db()->prepare('SELECT COUNT(*) total, SUM(is_active = 1) active_count, SUM(is_completed = 1) completed_count FROM vocabulary WHERE user_id = ?');
$stmt->execute([(int) $user['id']]);
$stats = $stmt->fetch() ?: ['total' => 0, 'active_count' => 0, 'completed_count' => 0];

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-column flex-md-row justify-content-between gap-3 align-items-md-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Dashboard</h1>
        <p class="text-secondary mb-0">Track your vocabulary list and jump into a study session.</p>
    </div>
    <a class="btn btn-primary" href="<?= e(app_url('flashcards.php')) ?>">Start Studying</a>
</div>
<div class="row g-3">
    <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-secondary">Total cards</div><div class="display-6 fw-bold"><?= (int) $stats['total'] ?></div></div></div></div>
    <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-secondary">Active cards</div><div class="display-6 fw-bold"><?= (int) $stats['active_count'] ?></div></div></div></div>
    <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-secondary">Completed cards</div><div class="display-6 fw-bold"><?= (int) $stats['completed_count'] ?></div></div></div></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
