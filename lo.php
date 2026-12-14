<?php
declare(strict_types=1);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require __DIR__ . '/student-auth.php';
    exit;
}

$mode = $_GET['mode'] ?? '';
$destination = is_string($mode) && $mode === 'register'
    ? './registrations.html'
    : './login.php';

header('Location: ' . $destination);
exit;