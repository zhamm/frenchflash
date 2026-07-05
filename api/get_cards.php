<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/settings.php';

require_login();
require_password_current();
require_csrf();
$user = current_user();
$userId = (int) $user['id'];

$stmt = db()->prepare('SELECT id, english_text, french_text, times_shown, times_pronounced FROM vocabulary WHERE user_id = ? AND is_active = 1 AND is_completed = 0 ORDER BY id DESC');
$stmt->execute([$userId]);
json_response(['success' => true, 'cards' => $stmt->fetchAll(), 'tts_enabled' => is_tts_enabled($userId)]);
