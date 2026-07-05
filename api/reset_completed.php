<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

require_login();
require_password_current();
require_csrf();
$userId = (int) current_user()['id'];

$stmt = db()->prepare('UPDATE vocabulary SET is_completed = 0, completed_at = NULL WHERE user_id = ? AND is_completed = 1');
$stmt->execute([$userId]);
$count = $stmt->rowCount();
audit_log($userId, 'completed_reset', (string) $count);
json_response(['success' => true, 'message' => $count . ' completed card(s) reset.', 'count' => $count]);
