<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/settings.php';
require_login();
require_password_current();
$user = current_user();
$ttsEnabled = is_tts_enabled((int) $user['id']);
$pageTitle = 'Flash Cards';
require __DIR__ . '/includes/header.php';
?>
<section class="mx-auto flashcard-shell" data-tts-enabled="<?= $ttsEnabled ? '1' : '0' ?>">
    <div class="d-flex flex-column flex-md-row justify-content-between gap-3 align-items-md-center mb-3">
        <div>
            <h1 class="h3 fw-bold mb-1">Flash Cards</h1>
            <p class="text-secondary mb-0">Study active, incomplete vocabulary in a randomized session.</p>
        </div>
        <div class="study-toolbar d-flex flex-column flex-sm-row align-items-stretch align-items-sm-center gap-2">
            <div class="direction-toggle" aria-label="Flash card direction">
                <span>F-E</span>
                <div class="form-check form-switch m-0">
                    <input id="directionToggle" class="form-check-input" type="checkbox" role="switch" aria-label="Toggle English to French mode">
                </div>
                <span>E-F</span>
            </div>
            <div class="btn-group" role="group" aria-label="Study controls">
                <button id="startSession" class="btn btn-primary" type="button"><span class="spinner-border spinner-border-sm me-2 d-none" aria-hidden="true"></span><span class="start-label">Start</span></button>
                <button id="stopSession" class="btn btn-outline-secondary" type="button" disabled>Stop</button>
                <button id="nextCard" class="btn btn-outline-primary" type="button" disabled>Next</button>
            </div>
        </div>
    </div>
    <div class="row g-3 mb-4">
        <div class="col-4"><div class="metric"><span>Progress</span><strong id="progressCount">0 / 0</strong></div></div>
        <div class="col-4"><div class="metric"><span>Completed</span><strong id="completedCount">0</strong></div></div>
        <div class="col-4"><div class="metric"><span>Remaining</span><strong id="remainingCount">0</strong></div></div>
    </div>
    <div id="emptyState" class="card border-0 shadow-sm d-none">
        <div class="card-body text-center p-5">
            <h2 class="h4 fw-bold">No cards are ready</h2>
            <p class="text-secondary">Add active vocabulary or reset completed cards to begin a new session.</p>
            <div class="d-flex flex-column flex-sm-row justify-content-center gap-2">
                <button id="resetCompletedFromEmpty" class="btn btn-outline-primary" type="button">Reset Completed</button>
                <a class="btn btn-primary" href="<?= e(app_url('admin.php')) ?>">Go to Admin</a>
            </div>
        </div>
    </div>
    <article id="cardPanel" class="flashcard card border-0 shadow-sm d-none">
        <div class="card-body p-4 p-md-5 position-relative text-center">
            <button id="speakCard" class="btn btn-light icon-btn position-absolute top-0 start-0 m-3 d-none" type="button" aria-label="Play French pronunciation">&#128266;</button>
            <div class="form-check position-absolute top-0 end-0 m-3 d-flex align-items-center gap-2">
                <input id="completeCard" class="form-check-input complete-check" type="checkbox" aria-label="Mark card completed">
                <label class="form-check-label text-secondary small" for="completeCard">Remove</label>
            </div>
            <button id="previousCardArrow" class="btn btn-light card-arrow card-arrow-left" type="button" aria-label="Previous card">&#8249;</button>
            <button id="nextCardArrow" class="btn btn-light card-arrow card-arrow-right" type="button" aria-label="Next card">&#8250;</button>
            <div id="frenchText" class="flashcard-word my-5"></div>
            <button id="revealEnglish" class="btn btn-outline-primary" type="button">Reveal English</button>
            <div id="englishText" class="flashcard-answer mt-4 d-none"></div>
        </div>
    </article>
</section>
<script src="assets/js/flashcards.js?v=20260529-7"></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
