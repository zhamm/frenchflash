<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function flash_toast(string $message, string $type = 'info'): void
{
    $_SESSION['toasts'][] = ['message' => $message, 'type' => $type];
}

function consume_toasts(): array
{
    $toasts = $_SESSION['toasts'] ?? [];
    unset($_SESSION['toasts']);
    return $toasts;
}
