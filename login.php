<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';
startStudentSession();

if (isset($_SESSION['student_id']) && is_int($_SESSION['student_id'])) {
    header('Location: ./user-dashboard.php');
    exit;
}

$csrfToken = htmlspecialchars(studentCsrfToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$loginError = $_SESSION['student_login_error'] ?? '';
unset($_SESSION['student_login_error']);
$loginError = is_string($loginError)
    ? htmlspecialchars($loginError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    : '';
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>دخول الطالب</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&display=swap">
    <style>
        body { min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; background: #f7f8f3; font-family: "Amiri", serif; }
        .account-card { width: min(100%, 480px); border: 1px solid #e8ebdf; border-radius: 1.5rem; background: #fff; box-shadow: 0 1.5rem 4rem #174b3624; }
        .brand-logo { width: 84px; height: 84px; object-fit: contain; border-radius: 50%; box-shadow: 0 0 0 2px #caa84a; }
        .page-title { color: #174b36; font-weight: 700; }
        .submit-button { min-height: 48px; border: 0; background: #174b36; font-weight: 700; }
        .submit-button:hover { background: #103b2a; }
        .account-link { color: #174b36; font-weight: 700; }
    </style>
</head>
<body>
    <main class="account-card p-4 p-md-5">
        <header class="text-center mb-4">
            <img class="brand-logo mb-3" src="./imges/images (2).jpg" alt="شعار الجمعية">
            <h1 class="page-title h2 mb-2">دخول الطالب</h1>
            <p class="text-secondary mb-0">استخدم البريد الإلكتروني وكلمة المرور المسجلين في استمارة الطالب.</p>
        </header>
        <?php if ($loginError !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= $loginError ?></div>
        <?php endif; ?>
        <form action="./student-auth.php" method="post">
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
            <div class="mb-3">
                <label class="form-label" for="loginEmail">البريد الإلكتروني</label>
                <input class="form-control" type="email" id="loginEmail" name="email" autocomplete="email" required>
            </div>
            <div class="mb-4">
                <label class="form-label" for="loginPassword">كلمة المرور</label>
                <input class="form-control" type="password" id="loginPassword" name="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary submit-button w-100" type="submit">دخول إلى صفحة الطالب</button>
        </form>
        <p class="text-center mt-4 mb-2">ليس لديك حساب؟ <a class="account-link" href="./registrations.html">تسجيل طالب جديد</a></p>
        <p class="text-center mb-0"><a class="account-link" href="./home.php">العودة إلى الرئيسية</a></p>
    </main>
</body>
</html>
