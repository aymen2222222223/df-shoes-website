<?php
declare(strict_types=1);

require_once __DIR__ . '/database-connection.php';

function startStaffSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
    session_name('SCHOOLSTAFFSESSID');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isSecure,
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function staffCsrfToken(): string
{
    if (!isset($_SESSION['staff_csrf_token']) || !is_string($_SESSION['staff_csrf_token'])) {
        $_SESSION['staff_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['staff_csrf_token'];
}

function escapeStaffValue($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
