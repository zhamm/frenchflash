<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/settings.php';

require_login();
require_csrf();

$user = current_user();
$userId = (int) $user['id'];
$action = (string) ($_POST['action'] ?? '');

if ($action === 'set_dark_mode') {
    $enabled = (string) ($_POST['enabled'] ?? '0') === '1' ? '1' : '0';
    set_setting($userId, 'ui_dark_mode', $enabled);
    json_response(['success' => true, 'message' => 'Preference saved.', 'dark_mode' => $enabled]);
}

json_response(['success' => false, 'message' => 'Invalid request.'], 400);
