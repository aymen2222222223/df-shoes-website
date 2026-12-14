<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';
startStudentSession();

$account = $_POST['account'] ?? '';
$action = $_POST['action'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
    $action !== 'logout' ||
    !is_string($account) ||
    !in_array($account, ['student', 'child'], true) ||
    !is_string($submittedToken)) {
    header('Location: ./index.html');
    exit;
}

$sessionTokenKey = $account === 'student'
    ? 'student_csrf_token'
    : 'child_csrf_token';
$sessionIdKey = $account === 'student'
    ? 'student_id'
    : 'child_id';

if (!isset($_SESSION[$sessionIdKey]) ||
    !is_int($_SESSION[$sessionIdKey]) ||
    !isset($_SESSION[$sessionTokenKey]) ||
    !is_string($_SESSION[$sessionTokenKey]) ||
    !hash_equals($_SESSION[$sessionTokenKey], $submittedToken)) {
    $loginPage = $account === 'student'
        ? './login.php'
        : './child-login.php';
    header('Location: ' . $loginPage);
    exit;
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 3600,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]
    );
}
session_destroy();

$loginPage = $account === 'student'
    ? './login.php'
    : './child-login.php';
header('Location: ' . $loginPage);
exit;