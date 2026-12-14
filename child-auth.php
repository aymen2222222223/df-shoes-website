<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';
startStudentSession();
header('Content-Type: application/json; charset=utf-8');

function respondChildAuth(int $status, array $response): void
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $wantsHtml = is_string($accept) && strpos($accept, 'text/html') !== false;
    if ($wantsHtml) {
        if ($status >= 400) {
            $_SESSION['child_login_error'] = $response['message'] ?? 'تعذر تسجيل الدخول.';
            http_response_code(303);
            header('Location: ./child-login.php');
            exit;
        }
        if (isset($response['redirect']) && is_string($response['redirect'])) {
            http_response_code(303);
            header('Location: ' . $response['redirect']);
            exit;
        }
    }

    http_response_code($status);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function childCsrfToken(): string
{
    if (!isset($_SESSION['child_csrf_token']) || !is_string($_SESSION['child_csrf_token'])) {
        $_SESSION['child_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['child_csrf_token'];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['token'])) {
    respondChildAuth(200, [
        'authenticated' => isset($_SESSION['child_id']) && is_int($_SESSION['child_id']),
        'csrfToken' => childCsrfToken(),
    ]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respondChildAuth(405, ['message' => 'طريقة الطلب غير مسموح بها.']);
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken) || !hash_equals(childCsrfToken(), $submittedToken)) {
    respondChildAuth(403, ['message' => 'انتهت صلاحية النموذج. حدّث الصفحة ثم حاول مرة أخرى.']);
}

$action = $_POST['action'] ?? '';
if (!is_string($action)) {
    respondChildAuth(400, ['message' => 'الطلب غير صالح.']);
}

if ($action === 'logout') {
    unset($_SESSION['child_id'], $_SESSION['child_name'], $_SESSION['child_email'], $_SESSION['child_csrf_token']);
    session_regenerate_id(true);
    respondChildAuth(200, ['redirect' => './child-login.php']);
}

if ($action !== 'login') {
    respondChildAuth(400, ['message' => 'العملية المطلوبة غير معروفة.']);
}

try {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    if (!is_string($email) || !is_string($password) ||
        !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
        respondChildAuth(401, ['message' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.']);
    }

    $pdo = registrationDatabase();
    $statement = $pdo->prepare(
        'SELECT id, child_name, email, password_hash
         FROM child_details
         WHERE email = :email
         LIMIT 1'
    );
    $statement->execute(['email' => trim($email)]);
    $child = $statement->fetch();
    if (!$child || !password_verify($password, $child['password_hash'])) {
        respondChildAuth(401, ['message' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.']);
    }

    session_regenerate_id(true);
    $_SESSION['child_id'] = (int) $child['id'];
    $_SESSION['child_name'] = $child['child_name'];
    $_SESSION['child_email'] = $child['email'];
    $_SESSION['child_csrf_token'] = bin2hex(random_bytes(32));
    respondChildAuth(200, [
        'message' => 'تم تسجيل الدخول بنجاح.',
        'redirect' => './child-home.php',
    ]);
} catch (PDOException $exception) {
    error_log('Child authentication database error: ' . $exception->getMessage());
    respondChildAuth(500, ['message' => 'تعذر الاتصال بقاعدة البيانات. حاول مرة أخرى لاحقًا.']);
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    respondChildAuth(500, ['message' => 'إعدادات قاعدة البيانات غير مكتملة على الخادم.']);
}
