<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function get_setting(int $userId, string $key, ?string $default = null): ?string
{
    $stmt = db()->prepare('SELECT setting_value FROM settings WHERE user_id = ? AND setting_key = ?');
    $stmt->execute([$userId, $key]);
    $value = $stmt->fetchColumn();

    return $value === false ? $default : (string) $value;
}

function set_setting(int $userId, string $key, ?string $value): void
{
    $stmt = db()->prepare('INSERT INTO settings (user_id, setting_key, setting_value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $stmt->execute([$userId, $key, $value]);
}

function get_user_settings(int $userId): array
{
    $stmt = db()->prepare('SELECT setting_key, setting_value FROM settings WHERE user_id = ?');
    $stmt->execute([$userId]);
    $settings = [];
    foreach ($stmt->fetchAll() as $row) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }

    return $settings;
}

function is_tts_enabled(int $userId): bool
{
    return get_tts_settings_for_user($userId) !== null;
}

function normalize_tts_provider(?string $provider): string
{
    $provider = strtolower(trim((string) $provider));

    return in_array($provider, ['openai', 'llamacpp'], true) ? $provider : 'openai';
}

function default_tts_provider_settings(string $provider): array
{
    if ($provider === 'llamacpp') {
        return [
            'base_url' => 'http://localhost:8082',
            'api_key' => '',
            'model' => 'Llama-OuteTTS-1.0-1B-Q8_0.gguf',
            'voice' => 'EN-FEMALE-1-NEUTRAL',
            'speed' => '1.0',
        ];
    }

    return [
        'base_url' => 'https://api.openai.com',
        'api_key' => '',
        'model' => 'tts-1',
        'voice' => 'alloy',
        'speed' => '1.0',
    ];
}

function normalize_llamacpp_voice(?string $voice): string
{
    $voice = trim((string) $voice);
    if ($voice === '' || strcasecmp($voice, 'FR-FEMALE-1-NEUTRAL') === 0) {
        return 'EN-FEMALE-1-NEUTRAL';
    }

    return $voice;
}

function resolve_tts_settings(array $settings): array
{
    $provider = normalize_tts_provider($settings['tts_provider'] ?? 'openai');
    $defaults = default_tts_provider_settings($provider);
    $prefix = 'tts_' . $provider . '_';

    $resolved = $settings;
    $resolved['tts_provider'] = $provider;
    $resolved['tts_base_url'] = rtrim(trim((string) ($settings[$prefix . 'base_url'] ?? $settings['tts_base_url'] ?? $defaults['base_url'])), '/') ?: $defaults['base_url'];
    if ($provider === 'llamacpp' && in_array($resolved['tts_base_url'], ['http://localhost:8081', 'http://127.0.0.1:8081'], true)) {
        $resolved['tts_base_url'] = $defaults['base_url'];
    }
    $resolved['tts_api_key'] = trim((string) ($settings[$prefix . 'api_key'] ?? $settings['tts_api_key'] ?? $defaults['api_key']));
    $resolved['tts_model'] = trim((string) ($settings[$prefix . 'model'] ?? $settings['tts_model'] ?? $defaults['model'])) ?: $defaults['model'];
    $resolved['tts_voice'] = trim((string) ($settings[$prefix . 'voice'] ?? $settings['tts_voice'] ?? $defaults['voice'])) ?: $defaults['voice'];
    if ($provider === 'llamacpp') {
        $resolved['tts_voice'] = normalize_llamacpp_voice($resolved['tts_voice']);
    }
    $resolved['tts_speed'] = (string) max(0.25, min(4.0, (float) ($settings[$prefix . 'speed'] ?? $settings['tts_speed'] ?? $defaults['speed'])));

    return $resolved;
}

function tts_settings_are_usable(array $settings): bool
{
    $settings = resolve_tts_settings($settings);
    if (($settings['tts_enabled'] ?? '0') !== '1') {
        return false;
    }

    if (($settings['tts_provider'] ?? 'openai') === 'openai') {
        return trim((string) ($settings['tts_api_key'] ?? '')) !== '';
    }

    return trim((string) ($settings['tts_base_url'] ?? '')) !== '';
}

function get_tts_settings_for_user(int $userId): ?array
{
    $settings = get_user_settings($userId);
    $resolvedSettings = resolve_tts_settings($settings);
    if (tts_settings_are_usable($resolvedSettings)) {
        return $resolvedSettings;
    }

    $stmt = db()->prepare(
        "SELECT s.user_id
         FROM settings s
         INNER JOIN users u ON u.id = s.user_id
         WHERE s.setting_key = 'tts_enabled'
           AND s.setting_value = '1'
           AND u.role = 'admin'
         ORDER BY s.user_id ASC
         LIMIT 25"
    );
    $stmt->execute();
    foreach ($stmt->fetchAll() as $row) {
        $adminSettings = resolve_tts_settings(get_user_settings((int) $row['user_id']));
        if (tts_settings_are_usable($adminSettings)) {
            return $adminSettings;
        }
    }

    return null;
}
