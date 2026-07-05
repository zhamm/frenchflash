<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/translation.php';
require_once __DIR__ . '/../includes/tts.php';

require_login();
require_password_current();
require_csrf();

$user = current_user();
$userId = (int) $user['id'];
$action = (string) ($_POST['action'] ?? $_GET['action'] ?? 'list');

function clean_text(string $value): string
{
    return normalize_french_text($value);
}

function require_vocab_owner(int $id, int $userId): array
{
    $stmt = db()->prepare('SELECT * FROM vocabulary WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $userId]);
    $row = $stmt->fetch();
    if (!$row) {
        json_response(['success' => false, 'message' => 'Vocabulary entry not found.'], 404);
    }
    return $row;
}

function posted_ids(): array
{
    $rawIds = $_POST['ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = explode(',', (string) $rawIds);
    }

    return array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn (int $id): bool => $id > 0)));
}

function placeholders(int $count): string
{
    return implode(',', array_fill(0, $count, '?'));
}

try {
    if ($action === 'list') {
        $stmt = db()->prepare('SELECT id, english_text, french_text, is_active, is_completed, completed_at, times_shown, times_pronounced, created_at FROM vocabulary WHERE user_id = ? ORDER BY created_at DESC, id DESC');
        $stmt->execute([$userId]);
        json_response(['success' => true, 'items' => $stmt->fetchAll()]);
    }

    if ($action === 'create') {
        $english = clean_text((string) ($_POST['english_text'] ?? ''));
        $french = clean_text((string) ($_POST['french_text'] ?? ''));
        if ($english === '') {
            json_response(['success' => false, 'message' => 'English text is required.'], 422);
        }
        if ($french === '') {
            $french = clean_text(translate_english_to_french($english));
        }
        $existing = null;
        $select = db()->prepare('SELECT id, french_text FROM vocabulary WHERE user_id = ? AND english_text = ?');
        $select->execute([$userId, $english]);
        $existing = $select->fetch();
        if ($existing && clean_text((string) $existing['french_text']) !== $french) {
            delete_tts_cache_for_vocabulary($userId, [(int) $existing['id']]);
        }
        $stmt = db()->prepare('INSERT INTO vocabulary (user_id, english_text, french_text) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE french_text = VALUES(french_text), is_active = 1, updated_at = CURRENT_TIMESTAMP');
        $stmt->execute([$userId, $english, $french]);
        audit_log($userId, 'vocabulary_created', $english);
        json_response(['success' => true, 'message' => 'Vocabulary saved successfully.', 'french_text' => $french]);
    }

    if ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $existing = require_vocab_owner($id, $userId);
        $english = clean_text((string) ($_POST['english_text'] ?? ''));
        $french = clean_text((string) ($_POST['french_text'] ?? ''));
        if ($english === '' || $french === '') {
            json_response(['success' => false, 'message' => 'English and French text are required.'], 422);
        }
        if (clean_text((string) $existing['french_text']) !== $french) {
            delete_tts_cache_for_vocabulary($userId, [$id]);
        }
        $stmt = db()->prepare('UPDATE vocabulary SET english_text = ?, french_text = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([$english, $french, $id, $userId]);
        audit_log($userId, 'vocabulary_updated', (string) $id);
        json_response(['success' => true, 'message' => 'Vocabulary updated successfully.']);
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        require_vocab_owner($id, $userId);
        delete_tts_cache_for_vocabulary($userId, [$id]);
        $stmt = db()->prepare('DELETE FROM vocabulary WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        audit_log($userId, 'vocabulary_deleted', (string) $id);
        json_response(['success' => true, 'message' => 'Vocabulary deleted successfully.']);
    }

    if ($action === 'toggle_active') {
        $id = (int) ($_POST['id'] ?? 0);
        $row = require_vocab_owner($id, $userId);
        $newValue = ((int) $row['is_active']) === 1 ? 0 : 1;
        $stmt = db()->prepare('UPDATE vocabulary SET is_active = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([$newValue, $id, $userId]);
        json_response(['success' => true, 'message' => $newValue ? 'Card activated.' : 'Card deactivated.']);
    }

    if ($action === 'reset_one') {
        $id = (int) ($_POST['id'] ?? 0);
        require_vocab_owner($id, $userId);
        $stmt = db()->prepare('UPDATE vocabulary SET is_completed = 0, completed_at = NULL WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        json_response(['success' => true, 'message' => 'Card reset.']);
    }

    if (in_array($action, ['bulk_deactivate', 'bulk_reset', 'bulk_delete'], true)) {
        $ids = posted_ids();
        if ($ids === []) {
            json_response(['success' => false, 'message' => 'Select at least one vocabulary entry.'], 422);
        }
        $params = array_merge([$userId], $ids);
        $where = 'user_id = ? AND id IN (' . placeholders(count($ids)) . ')';

        if ($action === 'bulk_deactivate') {
            $stmt = db()->prepare('UPDATE vocabulary SET is_active = 0 WHERE ' . $where);
            $stmt->execute($params);
            $count = $stmt->rowCount();
            audit_log($userId, 'vocabulary_bulk_deactivated', (string) $count);
            json_response(['success' => true, 'message' => sprintf('%d vocabulary entries deactivated.', $count)]);
        }

        if ($action === 'bulk_reset') {
            $stmt = db()->prepare('UPDATE vocabulary SET is_completed = 0, completed_at = NULL WHERE ' . $where);
            $stmt->execute($params);
            $count = $stmt->rowCount();
            audit_log($userId, 'vocabulary_bulk_reset', (string) $count);
            json_response(['success' => true, 'message' => sprintf('%d vocabulary entries reset.', $count)]);
        }

        delete_tts_cache_for_vocabulary($userId, $ids);
        $stmt = db()->prepare('DELETE FROM vocabulary WHERE ' . $where);
        $stmt->execute($params);
        $count = $stmt->rowCount();
        audit_log($userId, 'vocabulary_bulk_deleted', (string) $count);
        json_response(['success' => true, 'message' => sprintf('%d vocabulary entries deleted.', $count)]);
    }

    if ($action === 'bulk_import') {
        $text = str_replace(["\r\n", "\r"], "\n", (string) ($_POST['bulk_text'] ?? ''));
        $lines = array_filter(array_map('trim', explode("\n", $text)), static fn ($line) => $line !== '');
        $counts = ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $pdo = db();
        $select = $pdo->prepare('SELECT id, french_text FROM vocabulary WHERE user_id = ? AND english_text = ?');
        $insert = $pdo->prepare('INSERT INTO vocabulary (user_id, english_text, french_text) VALUES (?, ?, ?)');
        $update = $pdo->prepare('UPDATE vocabulary SET french_text = ?, is_active = 1 WHERE id = ? AND user_id = ?');

        foreach ($lines as $line) {
            $parts = array_map('trim', str_getcsv($line));
            $english = clean_text((string) ($parts[0] ?? ''));
            $french = clean_text((string) ($parts[1] ?? ''));
            if ($english === '') {
                $counts['failed']++;
                continue;
            }
            if ($french === '') {
                try {
                    $french = clean_text(translate_english_to_french($english));
                } catch (Throwable) {
                    $counts['failed']++;
                    continue;
                }
            }
            $select->execute([$userId, $english]);
            $existingRow = $select->fetch();
            if ($existingRow) {
                $existingId = (int) $existingRow['id'];
                if (clean_text((string) $existingRow['french_text']) !== $french) {
                    delete_tts_cache_for_vocabulary($userId, [$existingId]);
                }
                $update->execute([$french, $existingId, $userId]);
                $counts['updated']++;
            } else {
                $insert->execute([$userId, $english, $french]);
                $counts['inserted']++;
            }
        }
        $message = sprintf('Import complete: %d inserted, %d updated, %d skipped, %d failed.', $counts['inserted'], $counts['updated'], $counts['skipped'], $counts['failed']);
        audit_log($userId, 'bulk_import', $message);
        json_response(['success' => true, 'message' => $message, 'counts' => $counts]);
    }

    json_response(['success' => false, 'message' => 'Invalid request.'], 400);
} catch (Throwable $e) {
    json_response(['success' => false, 'message' => 'Request failed: ' . $e->getMessage()], 500);
}
