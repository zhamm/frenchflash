<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();
require_password_current();
require_csrf();
$userId = (int) current_user()['id'];
$id = (int) ($_POST['id'] ?? 0);

$stmt = db()->prepare('UPDATE vocabulary SET times_shown = times_shown + 1 WHERE id = ? AND user_id = ?');
$stmt->execute([$id, $userId]);
if ($stmt->rowCount() < 1) {
    json_response(['success' => false, 'message' => 'Card not found.'], 404);
}
json_response(['success' => true, 'message' => 'Shown count updated.']);
