<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/settings.php';
require_login();
require_password_current();
$user = current_user();
$isAdmin = is_admin();
$settings = get_user_settings((int) $user['id']);
$openAiVoiceOptionsByModel = [
    'tts-1' => ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'],
    'tts-1-hd' => ['alloy', 'echo', 'fable', 'onyx', 'nova', 'shimmer'],
    'gpt-4o-mini-tts' => ['alloy', 'ash', 'ballad', 'coral', 'echo', 'fable', 'nova', 'onyx', 'sage', 'shimmer'],
];
$llamaVoiceOptions = ['EN-FEMALE-1-NEUTRAL'];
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
$pageTitle = 'Admin';
$extraHead = '<link rel="stylesheet" href="https://cdn.datatables.net/2.0.8/css/dataTables.bootstrap5.css">';
require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Admin</h1>
        <p class="text-secondary mb-0">Manage your vocabulary, imports, and pronunciation.</p>
    </div>
</div>
<ul class="nav nav-tabs" id="adminTabs" role="tablist">
    <li class="nav-item" role="presentation"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#vocabularyTab" type="button" role="tab">Vocabulary</button></li>
    <?php if ($isAdmin): ?>
    <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#usersTab" type="button" role="tab">Users</button></li>
    <?php endif; ?>
    <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#bulkTab" type="button" role="tab">Bulk Import</button></li>
    <?php if ($isAdmin): ?>
    <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#configTab" type="button" role="tab">Config</button></li>
    <?php endif; ?>
</ul>
<div class="tab-content bg-white border border-top-0 p-3 p-md-4 shadow-sm">
    <div class="tab-pane fade show active" id="vocabularyTab" role="tabpanel">
        <form id="addVocabularyForm" class="row g-3 align-items-end mb-4">
            <div class="col-md-10"><label class="form-label" for="englishText">English</label><input class="form-control" id="englishText" name="english_text" maxlength="255" required></div>
            <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Translate & Add</button></div>
        </form>
        <div class="d-flex flex-column flex-md-row gap-2 justify-content-between mb-3">
            <input id="vocabularySearch" class="form-control search-input" placeholder="Search vocabulary" aria-label="Search vocabulary">
            <div class="d-flex flex-column flex-sm-row gap-2">
                <button id="bulkDeactivate" class="btn btn-outline-secondary" type="button" disabled>Deactivate Selected</button>
                <button id="bulkReset" class="btn btn-outline-primary" type="button" disabled>Reset Selected</button>
                <button id="bulkDelete" class="btn btn-outline-danger" type="button" disabled>Delete Selected</button>
                <button id="resetAllCompleted" class="btn btn-outline-primary" type="button">Reset Completed</button>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle" id="vocabularyTable">
                <thead><tr><th><input id="selectAllVocabulary" class="form-check-input" type="checkbox" aria-label="Select all visible vocabulary"></th><th>English</th><th>French</th><th>Active</th><th>Completed</th><th>Times Shown</th><th>Times Pronounced</th><th>Date Added</th><th>Date Completed</th><th class="text-end">Actions</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
    <?php if ($isAdmin): ?>
    <div class="tab-pane fade" id="usersTab" role="tabpanel">
        <form id="addUserForm" class="row g-3 align-items-end mb-4">
            <div class="col-md-3"><label class="form-label" for="newUsername">Username</label><input class="form-control" id="newUsername" name="username" maxlength="100" autocomplete="off" required></div>
            <div class="col-md-3"><label class="form-label" for="newUserPassword">Temporary password</label><input class="form-control" id="newUserPassword" type="password" name="password" autocomplete="new-password" required></div>
            <div class="col-md-2"><label class="form-label" for="newUserRole">Role</label><select class="form-select" id="newUserRole" name="role"><option value="user">User</option><option value="admin">Admin</option></select></div>
            <div class="col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="newUserForcePassword" name="force_password_change" value="1" checked><label class="form-check-label" for="newUserForcePassword">Force change</label></div></div>
            <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Add User</button></div>
        </form>
        <div class="d-flex flex-column flex-md-row gap-2 justify-content-between mb-3">
            <input id="userSearch" class="form-control search-input" placeholder="Search users" aria-label="Search users">
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle w-100" id="usersTable">
                <thead><tr><th>Username</th><th>Role</th><th>Password Change</th><th>Created</th><th>Updated</th><th class="text-end">Actions</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    <div class="tab-pane fade" id="bulkTab" role="tabpanel">
        <form id="bulkImportForm">
            <label for="bulkText" class="form-label">Paste one English item per line, or use English,French pairs to override the automatic translation.</label>
            <textarea id="bulkText" name="bulk_text" class="form-control font-monospace" rows="12" required></textarea>
            <button class="btn btn-primary mt-3" type="submit"><span class="spinner-border spinner-border-sm me-2 d-none" aria-hidden="true"></span><span class="bulk-import-label">Import Vocabulary</span></button>
        </form>
    </div>
    <?php if ($isAdmin): ?>
    <div class="tab-pane fade" id="configTab" role="tabpanel">
        <form method="post" action="<?= e(app_url('config.php')) ?>" class="config-form row g-3">
            <?= csrf_input() ?>
            <input type="hidden" name="return_to" value="admin.php#configTab">
            <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="adminTtsEnabled" name="tts_enabled" value="1" <?= (($settings['tts_enabled'] ?? '0') === '1') ? 'checked' : '' ?>><label class="form-check-label" for="adminTtsEnabled">Enable TTS</label></div></div>
            <div class="col-md-4"><label class="form-label" for="adminTtsProvider">Active provider</label><select class="form-select tts-provider-select" id="adminTtsProvider" name="tts_provider" required><option value="openai" <?= $activeProvider === 'openai' ? 'selected' : '' ?>>OpenAI</option><option value="llamacpp" <?= $activeProvider === 'llamacpp' ? 'selected' : '' ?>>llama.cpp local</option></select></div>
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
        <div class="border-top pt-4 mt-4">
            <label class="form-label" for="adminTestPhrase">Test phrase</label>
            <div class="input-group"><input id="adminTestPhrase" class="form-control tts-test-phrase" value="Bonjour"><button class="btn btn-outline-primary tts-test-button" type="button">Test TTS</button></div>
        </div>
    </div>
    <?php endif; ?>
</div>
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" id="editVocabularyForm"><div class="modal-header"><h2 class="modal-title h5">Edit Vocabulary</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" name="id"><div class="mb-3"><label class="form-label">English</label><input class="form-control" name="english_text" maxlength="255" required></div><div class="mb-3"><label class="form-label">French</label><input class="form-control" name="french_text" maxlength="255" required></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div></form></div></div>
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5">Delete Vocabulary</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body">Delete this vocabulary entry?</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button id="confirmDelete" class="btn btn-danger" type="button">Delete</button></div></div></div></div>
<?php if ($isAdmin): ?>
<div class="modal fade" id="editUserModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" id="editUserForm"><div class="modal-header"><h2 class="modal-title h5">Edit User</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" name="id"><div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="username" maxlength="100" required></div><div class="mb-3"><label class="form-label">Role</label><select class="form-select" name="role"><option value="user">User</option><option value="admin">Admin</option></select></div><div class="mb-3"><label class="form-label">New password</label><input class="form-control" type="password" name="password" autocomplete="new-password"><div class="form-text">Leave blank to keep the current password.</div></div><div class="form-check"><input class="form-check-input" type="checkbox" id="editUserForcePassword" name="force_password_change" value="1"><label class="form-check-label" for="editUserForcePassword">Force password change on next login</label></div></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save User</button></div></form></div></div>
<div class="modal fade" id="deleteUserModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><h2 class="modal-title h5">Delete User</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body">Delete this user and all vocabulary, settings, and cached TTS records owned by the account?</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button id="confirmUserDelete" class="btn btn-danger" type="button">Delete User</button></div></div></div></div>
<?php endif; ?>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.0.8/js/dataTables.js"></script>
<script src="https://cdn.datatables.net/2.0.8/js/dataTables.bootstrap5.js"></script>
<script src="assets/js/config.js?v=20260529-6"></script>
<script src="assets/js/admin.js?v=20260529-9"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
