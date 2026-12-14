<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';
startStudentSession();

function respondStudentAuth(int $status, array $response): void
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $wantsHtml = is_string($accept) && strpos($accept, 'text/html') !== false;
    if ($wantsHtml) {
        if ($status >= 400) {
            $_SESSION['student_login_error'] = $response['message'] ?? 'تعذر تسجيل الدخول.';
            http_response_code(303);
            header('Location: ./login.php');
            exit;
        }
        if (isset($response['redirect']) && is_string($response['redirect'])) {
            http_response_code(303);
            header('Location: ' . $response['redirect']);
            exit;
        }
    }

    header('Content-Type: application/json; charset=utf-8');
    http_response_code($status);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['token'])) {
    respondStudentAuth(200, [
        'authenticated' => isset($_SESSION['student_id']) && is_int($_SESSION['student_id']),
        'csrfToken' => studentCsrfToken(),
    ]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respondStudentAuth(405, ['message' => 'طريقة الطلب غير مسموح بها.']);
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken) || !hash_equals(studentCsrfToken(), $submittedToken)) {
    respondStudentAuth(403, ['message' => 'انتهت صلاحية النموذج. حدّث الصفحة ثم حاول مرة أخرى.']);
}

$action = $_POST['action'] ?? '';
if (!is_string($action)) {
    respondStudentAuth(400, ['message' => 'الطلب غير صالح.']);
}

if ($action === 'logout') {
    unset(
        $_SESSION['student_id'],
        $_SESSION['student_name'],
        $_SESSION['student_email'],
        $_SESSION['student_csrf_token']
    );
    session_regenerate_id(true);
    respondStudentAuth(200, ['redirect' => './login.php']);
}

if ($action !== 'login') {
    respondStudentAuth(400, ['message' => 'العملية المطلوبة غير معروفة.']);
}

try {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    if (!is_string($email) || !is_string($password) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
        respondStudentAuth(401, ['message' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.']);
    }

    $pdo = registrationDatabase();
    $statement = $pdo->prepare(
        'SELECT id, student_name, email, password_hash
         FROM student_details
         WHERE email = :email
         LIMIT 1'
    );
    $statement->execute(['email' => trim($email)]);
    $student = $statement->fetch();
    if (!$student || !password_verify($password, $student['password_hash'])) {
        respondStudentAuth(401, ['message' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.']);
    }

    session_regenerate_id(true);
    $_SESSION['student_id'] = (int) $student['id'];
    $_SESSION['student_name'] = $student['student_name'];
    $_SESSION['student_email'] = $student['email'];
    unset($_SESSION['student_login_error']);
    $_SESSION['student_csrf_token'] = bin2hex(random_bytes(32));
    respondStudentAuth(200, [
        'message' => 'تم تسجيل الدخول بنجاح.',
        'csrfToken' => $_SESSION['student_csrf_token'],
        'redirect' => './user-dashboard.php',
    ]);
} catch (PDOException $exception) {
    error_log('Student authentication database error: ' . $exception->getMessage());
    respondStudentAuth(500, ['message' => 'تعذر الاتصال بقاعدة البيانات. حاول مرة أخرى لاحقًا.']);
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    respondStudentAuth(500, ['message' => 'إعدادات قاعدة بيانات الطلاب غير مكتملة على الخادم.']);
}

