<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/settings.php';
require_admin();
require_password_current();
$user = current_user();
$userId = (int) $user['id'];
$openAiVoiceOptionsByModel = [
    'tts-1' => ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'],
    'tts-1-hd' => ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'],
    'gpt-4o-mini-tts' => ['alloy', 'ash', 'ballad', 'coral', 'echo', 'fable', 'nova', 'onyx', 'sage', 'shimmer'],
];
$llamaVoiceOptions = ['EN-FEMALE-1-NEUTRAL'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token()) {
        flash_toast('Security token expired. Refresh the page and try again.', 'error');
    } else {
        $providerToSave = normalize_tts_provider((string) ($_POST['tts_provider'] ?? 'openai'));
        $openAiDefaults = default_tts_provider_settings('openai');
        $llamaDefaults = default_tts_provider_settings('llamacpp');
        $openAiModelToSave = trim((string) ($_POST['tts_openai_model'] ?? $openAiDefaults['model'])) ?: $openAiDefaults['model'];
        $openAiVoiceToSave = trim((string) ($_POST['tts_openai_voice'] ?? $openAiDefaults['voice'])) ?: $openAiDefaults['voice'];
        $llamaModelToSave = trim((string) ($_POST['tts_llamacpp_model'] ?? $llamaDefaults['model'])) ?: $llamaDefaults['model'];
        $llamaVoiceToSave = trim((string) ($_POST['tts_llamacpp_voice'] ?? $llamaDefaults['voice'])) ?: $llamaDefaults['voice'];
        $openAiSpeedToSave = (string) max(0.25, min(4.0, (float) ($_POST['tts_openai_speed'] ?? $openAiDefaults['speed'])));
        $llamaSpeedToSave = (string) max(0.25, min(4.0, (float) ($_POST['tts_llamacpp_speed'] ?? $llamaDefaults['speed'])));
        if (isset($openAiVoiceOptionsByModel[$openAiModelToSave]) && !in_array($openAiVoiceToSave, $openAiVoiceOptionsByModel[$openAiModelToSave], true)) {
            flash_toast('That voice is not available for the selected TTS model.', 'error');
            $returnTo = (string) ($_POST['return_to'] ?? 'config.php');
            header('Location: ' . app_url($returnTo));
            exit;
        }

        set_setting($userId, 'tts_enabled', isset($_POST['tts_enabled']) ? '1' : '0');
        set_setting($userId, 'tts_provider', $providerToSave);
        set_setting($userId, 'tts_openai_base_url', rtrim(trim((string) ($_POST['tts_openai_base_url'] ?? $openAiDefaults['base_url'])), '/') ?: $openAiDefaults['base_url']);
        set_setting($userId, 'tts_openai_model', $openAiModelToSave);
        set_setting($userId, 'tts_openai_voice', $openAiVoiceToSave);
        set_setting($userId, 'tts_openai_speed', $openAiSpeedToSave);
        $openAiApiKey = trim((string) ($_POST['tts_openai_api_key'] ?? ''));
        if ($openAiApiKey !== '') {
            set_setting($userId, 'tts_openai_api_key', $openAiApiKey);
        }
        set_setting($userId, 'tts_llamacpp_base_url', rtrim(trim((string) ($_POST['tts_llamacpp_base_url'] ?? $llamaDefaults['base_url'])), '/') ?: $llamaDefaults['base_url']);
        set_setting($userId, 'tts_llamacpp_model', $llamaModelToSave);
        set_setting($userId, 'tts_llamacpp_voice', $llamaVoiceToSave);
        set_setting($userId, 'tts_llamacpp_speed', $llamaSpeedToSave);
        $llamaApiKey = trim((string) ($_POST['tts_llamacpp_api_key'] ?? ''));
        if ($llamaApiKey !== '') {
            set_setting($userId, 'tts_llamacpp_api_key', $llamaApiKey);
        }
        $activePrefix = 'tts_' . $providerToSave . '_';
        set_setting($userId, 'tts_base_url', rtrim(trim((string) ($_POST[$activePrefix . 'base_url'] ?? '')), '/'));
        set_setting($userId, 'tts_model', $providerToSave === 'openai' ? $openAiModelToSave : $llamaModelToSave);
        set_setting($userId, 'tts_voice', $providerToSave === 'openai' ? $openAiVoiceToSave : $llamaVoiceToSave);
        set_setting($userId, 'tts_speed', $providerToSave === 'openai' ? $openAiSpeedToSave : $llamaSpeedToSave);
        audit_log($userId, 'config_saved', 'TTS settings updated');
        flash_toast('Config saved.', 'success');
        $returnTo = (string) ($_POST['return_to'] ?? 'config.php');
        header('Location: ' . app_url($returnTo));
        exit;
    }
}

$settings = get_user_settings($userId);
$activeProvider = normalize_tts_provider($settings['tts_provider'] ?? 'openai');
$openAiDefaults = default_tts_provider_settings('openai');
$llamaDefaults = default_tts_provider_settings('llamacpp');
$legacyProvider = normalize_tts_provider($settings['tts_provider'] ?? 'openai');
$openAiBaseUrl = (string) ($settings['tts_openai_base_url'] ?? ($legacyProvider === 'openai' ? ($settings['tts_base_url'] ?? $openAiDefaults['base_url']) : $openAiDefaults['base_url']));
$openAiModel = (string) ($settings['tts_openai_model'] ?? ($legacyProvider === 'openai' ? ($settings['tts_model'] ?? $openAiDefaults['model']) : $openAiDefaults['model']));
$openAiVoice = (string) ($settings['tts_openai_voice'] ?? ($legacyProvider === 'openai' ? ($settings['tts_voice'] ?? $openAiDefaults['voice']) : $openAiDefaults['voice']));
$openAiSpeed = (string) ($settings['tts_openai_speed'] ?? ($legacyProvider === 'openai' ? ($settings['tts_speed'] ?? $openAiDefaults['speed']) : $openAiDefaults['speed']));
$openAiMaskedKey = !empty($settings['tts_openai_api_key'] ?? $settings['tts_api_key'] ?? '') ? str_repeat('*', 8) . substr((string) ($settings['tts_openai_api_key'] ?? $settings['tts_api_key']), -4) : '';
$llamaBaseUrl = (string) ($settings['tts_llamacpp_base_url'] ?? ($legacyProvider === 'llamacpp' ? ($settings['tts_base_url'] ?? $llamaDefaults['base_url']) : $llamaDefaults['base_url']));
if (in_array($llamaBaseUrl, ['http://localhost:8081', 'http://127.0.0.1:8081'], true)) {
    $llamaBaseUrl = $llamaDefaults['base_url'];
}
$llamaModel = (string) ($settings['tts_llamacpp_model'] ?? ($legacyProvider === 'llamacpp' ? ($settings['tts_model'] ?? $llamaDefaults['model']) : $llamaDefaults['model']));
$llamaVoice = normalize_llamacpp_voice((string) ($settings['tts_llamacpp_voice'] ?? ($legacyProvider === 'llamacpp' ? ($settings['tts_voice'] ?? $llamaDefaults['voice']) : $llamaDefaults['voice'])));
$llamaSpeed = (string) ($settings['tts_llamacpp_speed'] ?? ($legacyProvider === 'llamacpp' ? ($settings['tts_speed'] ?? $llamaDefaults['speed']) : $llamaDefaults['speed']));
$llamaMaskedKey = !empty($settings['tts_llamacpp_api_key'] ?? '') ? str_repeat('*', 8) . substr((string) $settings['tts_llamacpp_api_key'], -4) : '';
$openAiModelOptions = array_keys($openAiVoiceOptionsByModel);
$openAiVoiceOptions = array_values(array_unique(array_merge(...array_values($openAiVoiceOptionsByModel))));
$llamaVoiceSelectOptions = $llamaVoiceOptions;
if (!in_array($llamaVoice, $llamaVoiceSelectOptions, true)) {
    $llamaVoiceSelectOptions[] = $llamaVoice;
}
$pageTitle = 'Config';
require __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h1 class="h3 fw-bold mb-1">Config</h1>
                <p class="text-secondary">Configure server-side French pronunciation audio.</p>
                <form method="post" class="config-form row g-3 mb-4">
                    <?= csrf_input() ?>
                    <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="ttsEnabled" name="tts_enabled" value="1" <?= (($settings['tts_enabled'] ?? '0') === '1') ? 'checked' : '' ?>><label class="form-check-label" for="ttsEnabled">Enable TTS</label></div></div>
                    <div class="col-md-4"><label class="form-label" for="ttsProvider">Active provider</label><select class="form-select tts-provider-select" id="ttsProvider" name="tts_provider" required><option value="openai" <?= $activeProvider === 'openai' ? 'selected' : '' ?>>OpenAI</option><option value="llamacpp" <?= $activeProvider === 'llamacpp' ? 'selected' : '' ?>>llama.cpp local</option></select></div>
                    <fieldset class="col-12 border rounded p-3 tts-provider-settings" data-provider="openai">
                        <legend class="float-none w-auto px-2 h6">OpenAI</legend>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Base URL</label><input class="form-control" name="tts_openai_base_url" value="<?= e($openAiBaseUrl) ?>" required></div>
                            <div class="col-md-6"><label class="form-label">API key</label><input class="form-control" type="password" name="tts_openai_api_key" placeholder="<?= e($openAiMaskedKey ?: 'Paste API key') ?>"></div>
                            <div class="col-md-4"><label class="form-label">Model</label><select class="form-select tts-model-select" name="tts_openai_model" data-provider="openai" required><?php foreach ($openAiModelOptions as $option): ?><option value="<?= e($option) ?>" <?= $openAiModel === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?><?php if (!in_array($openAiModel, $openAiModelOptions, true)): ?><option value="<?= e($openAiModel) ?>" selected><?= e($openAiModel) ?></option><?php endif; ?></select></div>
                            <div class="col-md-4"><label class="form-label">Voice</label><select class="form-select tts-voice-select" name="tts_openai_voice" data-provider="openai" data-current-voice="<?= e($openAiVoice) ?>" required><?php foreach ($openAiVoiceOptions as $option): ?><option value="<?= e($option) ?>" <?= $openAiVoice === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option><?php endforeach; ?><?php if (!in_array($openAiVoice, $openAiVoiceOptions, true)): ?><option value="<?= e($openAiVoice) ?>" selected><?= e($openAiVoice) ?></option><?php endif; ?></select></div>
                            <div class="col-md-4"><label class="form-label">Speed</label><input class="form-control tts-speed-input" type="number" min="0.25" max="4" step="0.05" name="tts_openai_speed" value="<?= e($openAiSpeed) ?>" required></div>
                        </div>
                    </fieldset>
                    <fieldset class="col-12 border rounded p-3 tts-provider-settings" data-provider="llamacpp">
                        <legend class="float-none w-auto px-2 h6">llama.cpp local OuteTTS</legend>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Base URL</label><input class="form-control" name="tts_llamacpp_base_url" value="<?= e($llamaBaseUrl) ?>" required></div>
                            <div class="col-md-6"><label class="form-label">API key</label><input class="form-control" type="password" name="tts_llamacpp_api_key" placeholder="<?= e($llamaMaskedKey ?: 'Optional for local llama.cpp') ?>"></div>
                            <div class="col-md-4"><label class="form-label">Model</label><input class="form-control" name="tts_llamacpp_model" value="<?= e($llamaModel) ?>" required></div>
                            <div class="col-md-4"><label class="form-label">Speaker / voice</label><select class="form-select" name="tts_llamacpp_voice" required><?php foreach ($llamaVoiceSelectOptions as $option): ?><option value="<?= e($option) ?>" <?= $llamaVoice === $option ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?></select></div>
                            <div class="col-md-4"><label class="form-label">Speed</label><input class="form-control tts-speed-input" type="number" min="0.25" max="4" step="0.05" name="tts_llamacpp_speed" value="<?= e($llamaSpeed) ?>" required></div>
                        </div>
                    </fieldset>
                    <div class="col-12"><button class="btn btn-primary" type="submit">Save Config</button></div>
                </form>
                <div class="border-top pt-4">
                    <label class="form-label" for="testPhrase">Test phrase</label>
                    <div class="input-group"><input id="testPhrase" class="form-control tts-test-phrase" value="L'entrée se fait uniquement sur présentation d'un billet."><button id="testTts" class="btn btn-outline-primary tts-test-button" type="button">Test TTS</button></div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="assets/js/config.js?v=20260529-6"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>