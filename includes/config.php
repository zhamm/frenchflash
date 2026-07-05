<?php
declare(strict_types=1);

const APP_NAME = 'French Flash Cards';
const DB_HOST = 'localhost';
const DB_NAME = 'frenchflash';
const DB_USER = 'apache';
const DB_PASS = 'apache';
const DB_CHARSET = 'utf8mb4';
const SESSION_NAME = 'french_flash_session';
const STORAGE_PATH = __DIR__ . '/../storage';
const TTS_STORAGE_PATH = STORAGE_PATH . '/tts';
const TTS_PUBLIC_PATH = 'storage/tts';

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? null) === '443');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name(SESSION_NAME);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_url(string $path = ''): string
{
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    if (str_ends_with($base, '/api')) {
        $base = substr($base, 0, -4);
    }
    if ($base === '' || $base === '.') {
        $base = '';
    }

    return $base . '/' . ltrim($path, '/');
}

function wants_json(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    return str_contains($accept, 'application/json') || str_contains($uri, '/api/');
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}
