<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();
require_password_current();
require_csrf();
$userId = (int) current_user()['id'];
$id = (int) ($_POST['id'] ?? 0);

$stmt = db()->prepare('UPDATE vocabulary SET is_completed = 1, completed_at = NOW() WHERE id = ? AND user_id = ?');
$stmt->execute([$id, $userId]);
if ($stmt->rowCount() < 1) {
    json_response(['success' => false, 'message' => 'Card not found.'], 404);
}
audit_log($userId, 'card_completed', (string) $id);
json_response(['success' => true, 'message' => 'Card marked completed.']);
