<?php
declare(strict_types=1);

require_once __DIR__ . '/settings.php';

if (!function_exists('normalize_french_text')) {
    function normalize_french_text(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if (class_exists('Normalizer')) {
            $normalized = Normalizer::normalize($value, Normalizer::FORM_C);
            if (is_string($normalized)) {
                return $normalized;
            }
        }

        return $value;
    }
}

function cleanup_old_tts_files(): void
{
    if (!is_dir(TTS_STORAGE_PATH)) {
        return;
    }

    $cutoff = time() - 86400;
    foreach (glob(TTS_STORAGE_PATH . '/*.{mp3,wav}', GLOB_BRACE) ?: [] as $file) {
        if (is_file($file) && filemtime($file) < $cutoff) {
            unlink($file);
        }
    }

    db()->exec("DELETE FROM tts_cache WHERE created_at < (NOW() - INTERVAL 24 HOUR)");
}

function delete_tts_cache_for_vocabulary(int $userId, array $vocabularyIds): int
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $vocabularyIds), static fn (int $id): bool => $id > 0)));
    if ($ids === []) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare('SELECT id, file_path FROM tts_cache WHERE user_id = ? AND vocabulary_id IN (' . $placeholders . ')');
    $stmt->execute(array_merge([$userId], $ids));
    $rows = $stmt->fetchAll();

    foreach ($rows as $row) {
        $relativePath = str_replace(['\\', '../'], ['/', ''], (string) ($row['file_path'] ?? ''));
        $fullPath = realpath(__DIR__ . '/../' . $relativePath);
        $storageRoot = realpath(TTS_STORAGE_PATH);
        if ($fullPath && $storageRoot && str_starts_with($fullPath, $storageRoot) && is_file($fullPath)) {
            unlink($fullPath);
        }
    }

    $cacheIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
    if ($cacheIds === []) {
        return 0;
    }

    $cachePlaceholders = implode(',', array_fill(0, count($cacheIds), '?'));
    $delete = db()->prepare('DELETE FROM tts_cache WHERE user_id = ? AND id IN (' . $cachePlaceholders . ')');
    $delete->execute(array_merge([$userId], $cacheIds));

    return count($cacheIds);
}

function generate_tts_audio(int $userId, ?int $vocabularyId, string $text, array $overrides = []): array
{
    cleanup_old_tts_files();
    $text = normalize_tts_french_input($text);

    $settings = get_tts_settings_for_user($userId);
    if ($settings === null && (string) ($overrides['tts_enabled'] ?? '0') === '1') {
        $settings = resolve_tts_settings(get_user_settings($userId));
    }
    $ttsEnabled = (string) ($overrides['tts_enabled'] ?? $settings['tts_enabled'] ?? '0');
    if ($settings === null || $ttsEnabled !== '1') {
        throw new RuntimeException('TTS is disabled.');
    }

    $provider = normalize_tts_provider((string) ($overrides['tts_provider'] ?? $settings['tts_provider'] ?? 'openai'));
    $providerDefaults = default_tts_provider_settings($provider);
    $apiKey = trim((string) ($overrides['tts_api_key'] ?? $settings['tts_api_key'] ?? $providerDefaults['api_key']));
    if ($provider === 'openai' && $apiKey === '') {
        throw new RuntimeException('OpenAI TTS API key is not configured.');
    }

    $baseUrl = rtrim((string) ($overrides['tts_base_url'] ?? $settings['tts_base_url'] ?? $providerDefaults['base_url']), '/');
    if ($baseUrl === '') {
        throw new RuntimeException('TTS base URL is not configured.');
    }
    $model = trim((string) ($overrides['tts_model'] ?? $settings['tts_model'] ?? 'tts-1')) ?: 'tts-1';
    $voice = trim((string) ($overrides['tts_voice'] ?? $settings['tts_voice'] ?? 'alloy')) ?: 'alloy';
    $speed = (float) ($overrides['tts_speed'] ?? $settings['tts_speed'] ?? '1.0');
    $speed = max(0.25, min(4.0, $speed));
    $languageInstruction = 'The input is French text. Pronounce every word in French from France, using French phonetics for single words and cognates such as retard and carte. Do not switch to English pronunciation.';
    $responseFormat = $provider === 'llamacpp' ? 'wav' : 'mp3';
    $textHash = hash('sha256', $provider . '|' . $model . '|' . $voice . '|' . $speed . '|' . $responseFormat . '|fr-FR|' . $languageInstruction . '|' . $text);

    $stmt = db()->prepare('SELECT file_path FROM tts_cache WHERE user_id = ? AND text_hash = ? AND provider = ? AND voice = ?');
    $stmt->execute([$userId, $textHash, $provider, $voice]);
    $cachedPath = $stmt->fetchColumn();
    if ($cachedPath && is_file(__DIR__ . '/../' . $cachedPath)) {
        return ['url' => app_url($cachedPath), 'cached' => true];
    }

    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL is required for TTS.');
    }
    if (!is_dir(TTS_STORAGE_PATH) && !mkdir(TTS_STORAGE_PATH, 0775, true) && !is_dir(TTS_STORAGE_PATH)) {
        throw new RuntimeException('Unable to create TTS storage directory.');
    }

    $url = $baseUrl . '/v1/audio/speech';
    $payloadData = [
        'model' => $model,
        'input' => $text,
        'voice' => $voice,
        'response_format' => $responseFormat,
        'speed' => $speed,
    ];
    $payloadData['instructions'] = $languageInstruction;
    $payload = json_encode($payloadData, JSON_THROW_ON_ERROR);

    [$response, $status, $error, $contentType] = request_tts_audio($url, $apiKey, $payload);
    if (($response === false || $status < 200 || $status >= 300) && is_string($response) && tts_error_mentions_unsupported_instructions($response)) {
        unset($payloadData['instructions']);
        $payload = json_encode($payloadData, JSON_THROW_ON_ERROR);
        [$response, $status, $error, $contentType] = request_tts_audio($url, $apiKey, $payload);
    }

    if ($response === false || $status < 200 || $status >= 300) {
        $message = 'TTS provider request failed.';
        if ($status > 0) {
            $message .= ' HTTP ' . $status . '.';
        }
        if ($error !== '') {
            $message .= ' ' . $error;
        } elseif (is_string($response)) {
            $json = json_decode($response, true);
            if (isset($json['error']['message'])) {
                $message .= ' ' . $json['error']['message'];
            } elseif (isset($json['detail'])) {
                $message .= ' ' . (is_scalar($json['detail']) ? (string) $json['detail'] : json_encode($json['detail']));
            } elseif (trim($response) !== '') {
                $message .= ' ' . trim(substr($response, 0, 300));
            }
        }
        throw new RuntimeException($message);
    }

    $extension = tts_audio_extension((string) $contentType, $responseFormat);
    $filename = $userId . '-' . $textHash . '.' . $extension;
    $relativePath = TTS_PUBLIC_PATH . '/' . $filename;
    $fullPath = TTS_STORAGE_PATH . '/' . $filename;
    file_put_contents($fullPath, $response, LOCK_EX);

    $stmt = db()->prepare('INSERT INTO tts_cache (user_id, vocabulary_id, text_hash, provider, voice, file_path) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), vocabulary_id = VALUES(vocabulary_id), created_at = CURRENT_TIMESTAMP');
    $stmt->execute([$userId, $vocabularyId, $textHash, $provider, $voice, $relativePath]);

    return ['url' => app_url($relativePath), 'cached' => false];
}

function request_tts_audio(string $url, string $apiKey, string $payload): array
{
    $ch = curl_init($url);
    $headers = [
        'Content-Type: application/json; charset=utf-8',
        'Accept: audio/mpeg, audio/wav, audio/wave, application/json',
    ];
    if ($apiKey !== '') {
        $headers[] = 'Authorization: Bearer ' . $apiKey;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 45,
    ]);
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $error = curl_error($ch);
    curl_close($ch);

    return [$response, $status, $error, $contentType];
}

function tts_audio_extension(string $contentType, string $fallbackFormat): string
{
    $contentType = strtolower($contentType);
    if (str_contains($contentType, 'wav') || str_contains($contentType, 'wave')) {
        return 'wav';
    }
    if (str_contains($contentType, 'mpeg') || str_contains($contentType, 'mp3')) {
        return 'mp3';
    }

    return $fallbackFormat === 'wav' ? 'wav' : 'mp3';
}

function normalize_tts_french_input(string $value): string
{
    $value = mb_strtolower(normalize_french_text($value), 'UTF-8');
    $accentCorrections = [
        'age' => 'âge',
        'apres' => 'après',
        'batiment' => 'bâtiment',
        'bebe' => 'bébé',
        'cafe' => 'café',
        'celebre' => 'célèbre',
        'cle' => 'clé',
        'deja' => 'déjà',
        'ecole' => 'école',
        'eleve' => 'élève',
        'ete' => 'été',
        'etre' => 'être',
        'francais' => 'français',
        'francaise' => 'française',
        'garcon' => 'garçon',
        'hopital' => 'hôpital',
        'hotel' => 'hôtel',
        'ile' => 'île',
        'mere' => 'mère',
        'pere' => 'père',
        'pret' => 'prêt',
        'routiere' => 'routière',
        's il vous plait' => 's\'il vous plaît',
        'tres' => 'très',
    ];

    foreach ($accentCorrections as $plain => $accented) {
        $value = preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($plain, '/') . '(?![\p{L}\p{N}])/u', $accented, $value) ?? $value;
    }

    return $value;
}

function tts_error_mentions_unsupported_instructions(string $response): bool
{
    $json = json_decode($response, true);
    $message = strtolower((string) ($json['error']['message'] ?? $response));

    return str_contains($message, 'instructions') && (str_contains($message, 'unsupported') || str_contains($message, 'unknown') || str_contains($message, 'unrecognized') || str_contains($message, 'extra'));
}
