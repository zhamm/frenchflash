<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function generate_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function request_csrf_token(): ?string
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    foreach ($headers as $name => $value) {
        if (strtolower((string) $name) === 'x-csrf-token') {
            return (string) $value;
        }
    }

    return $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? null;
}

function validate_csrf_token(?string $token = null): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $token = $token ?? request_csrf_token();

    return is_string($token) && $sessionToken !== '' && hash_equals($sessionToken, $token);
}

function require_csrf(): void
{
    if (!validate_csrf_token()) {
        json_response(['success' => false, 'message' => 'Security token expired. Refresh the page and try again.'], 419);
    }
}

function csrf_input(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(generate_csrf_token()) . '">';
}
