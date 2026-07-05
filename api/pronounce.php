<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/tts.php';

require_login();
require_password_current();
require_csrf();
$userId = (int) current_user()['id'];
$id = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : null;
$text = trim((string) ($_POST['text'] ?? ''));
$isPreload = (string) ($_POST['preload'] ?? '') === '1';
$recordPlayback = (string) ($_POST['record_playback'] ?? '') === '1';
$ttsOverrides = [];

foreach (['tts_enabled', 'tts_provider', 'tts_base_url', 'tts_api_key', 'tts_model', 'tts_voice', 'tts_speed'] as $settingKey) {
    if (isset($_POST[$settingKey]) && trim((string) $_POST[$settingKey]) !== '') {
        if (!is_admin()) {
            json_response(['success' => false, 'message' => 'Administrator access is required to test custom TTS settings.'], 403);
        }
        $ttsOverrides[$settingKey] = trim((string) $_POST[$settingKey]);
    }
}

try {
    if ($id !== null) {
        $stmt = db()->prepare('SELECT french_text FROM vocabulary WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            json_response(['success' => false, 'message' => 'Card not found.'], 404);
        }
        $text = trim((string) $row['french_text']);
    }

    if ($recordPlayback) {
        if ($id === null) {
            json_response(['success' => false, 'message' => 'Card ID is required.'], 422);
        }
        $stmt = db()->prepare('UPDATE vocabulary SET times_pronounced = times_pronounced + 1 WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        json_response(['success' => true, 'message' => 'Pronunciation playback recorded.']);
    }

    if ($text === '') {
        json_response(['success' => false, 'message' => 'No text was provided for pronunciation.'], 422);
    }

    $audio = generate_tts_audio($userId, $id, $text, $ttsOverrides);
    if ($id !== null && !$isPreload) {
        $stmt = db()->prepare('UPDATE vocabulary SET times_pronounced = times_pronounced + 1 WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
    }
    json_response(['success' => true, 'message' => 'Pronunciation ready.', 'audio_url' => $audio['url'], 'cached' => $audio['cached']]);
} catch (Throwable $e) {
    json_response(['success' => false, 'message' => $e->getMessage()], 500);
}