<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    header('Location: ' . app_url('flashcards.php'));
} else {
    header('Location: ' . app_url('login.php'));
}
exit;
