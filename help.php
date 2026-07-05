<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();
require_password_current();
$pageTitle = 'Help';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto help-page">
    <div class="mb-4">
        <h1 class="h3 fw-bold mb-1">Help</h1>
        <p class="text-secondary mb-0">Set up your vocabulary list, study both directions, and keep cards moving through your practice queue.</p>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">Build a Flash Card List</h2>
                    <ol class="mb-0">
                        <li>Open Admin.</li>
                        <li>In Vocabulary, type an English word or phrase and choose Translate &amp; Add.</li>
                        <li>Use Edit if you want to adjust the English or French text.</li>
                        <li>Use Bulk Import to paste many entries at once, one per line.  The words will automatically be translated.</li>
                        <li>Use English,French pairs when you want to provide your own French translation.</li>
                    </ol>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">Study Your Cards</h2>
                    <ol class="mb-0">
                        <li>Open Flash Cards.</li>
                        <li>Set the F-E / E-F switch to choose the direction.</li>
                        <li>Click Start to begin the shuffled session.</li>
                        <li>Use the speaker button to hear the French pronunciation.</li>
                        <li>Check Remove when you know a card and want it out of the active study list.</li>
                    </ol>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">Manage Progress</h2>
                    <ul class="mb-0">
                        <li>Completed cards stay out of future sessions until they are reset.</li>
                        <li>Reset Selected in Admin returns checked rows to the study list.</li>
                        <li>Reset Completed returns every completed card to the study list.</li>
                        <li>Deactivate Selected keeps checked cards saved but removes them from study.</li>
                    </ul>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold">Pronunciation</h2>
                    <ul class="mb-0">
                        <li>The speaker always plays the French word or phrase, even in E-F mode.</li>
                        <li>If pronunciation is unavailable, ask an admin to enable TTS in Config.</li>
                        <li>French text can be edited in Admin when a translation needs correction.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>