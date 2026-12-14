<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';
startStudentSession();

$isStudent = isset($_SESSION['student_id']) && is_int($_SESSION['student_id']);
$studentName = $isStudent && is_string($_SESSION['student_name'] ?? null)
    ? $_SESSION['student_name']
    : '';
$studentEmail = $isStudent && is_string($_SESSION['student_email'] ?? null)
    ? $_SESSION['student_email']
    : '';
$csrfToken = $isStudent
    ? htmlspecialchars(studentCsrfToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
    : '';
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>صفحة الطالب</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&display=swap">
    <style>
        :root { --forest: #174b36; --forest-dark: #103b2a; --gold: #caa84a; }
        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 2rem 1rem;
            background: radial-gradient(circle at 12% 18%, #dcebdd 0, transparent 27rem),
                radial-gradient(circle at 90% 85%, #f2e8c9 0, transparent 24rem), #f7f8f3;
            font-family: "Amiri", serif;
        }
        .student-card {
            width: min(100%, 860px);
            padding: clamp(1.5rem, 5vw, 3.5rem);
            border: 1px solid #e8ebdf;
            border-radius: 1.5rem;
            background: rgba(255, 255, 255, 0.97);
            box-shadow: 0 1.5rem 4rem rgba(23, 75, 54, 0.14);
        }
        .brand-logo {
            width: 92px;
            height: 92px;
            object-fit: contain;
            border-radius: 50%;
            box-shadow: 0 0 0 2px var(--gold);
        }
        .page-title { color: var(--forest); font-weight: 700; }
        .option-card {
            height: 100%;
            border: 1px solid #e5eade;
            border-radius: 1rem;
            background: #fff;
        }
        .option-card h2 { color: var(--forest); font-weight: 700; }
        .option-card p, .student-email { color: #66756c; }
        .student-action {
            border: 0;
            background: linear-gradient(135deg, var(--forest), var(--forest-dark));
            font-weight: 700;
        }
        .student-action:hover { background: var(--forest-dark); }
    </style>
</head>
<body>
    <main class="student-card text-center">
        <img class="brand-logo mb-3" src="./imges/images (2).jpg" alt="شعار الجمعية">
        <p class="small fw-bold mb-2" style="color: var(--gold);">بوابة الطالب</p>
        <h1 class="page-title mb-3">صفحة الطالب</h1>

        <?php if ($isStudent): ?>
            <p class="lead mb-1">مرحبًا، <?= escapeStudentValue($studentName) ?></p>
            <p class="student-email mb-4"><?= escapeStudentValue($studentEmail) ?></p>
            <p class="text-secondary mb-4">تم تسجيل دخولك إلى حساب الطالب.</p>
            <a class="btn btn-primary student-action px-4 me-2" href="./user-dashboard.php">لوحة المستخدم</a>
            <form id="studentLogoutForm" action="./logut.php" method="post">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="account" value="student">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <button class="btn btn-primary student-action px-4" type="submit">تسجيل الخروج</button>
            </form>
        <?php else: ?>
            <p class="text-secondary mb-4">أنشئ حسابًا خاصًا بك أو سجّل الدخول إلى حساب الطالب.</p>
            <div class="row g-3 justify-content-center">
                <div class="col-md-6">
                    <section class="option-card p-4">
                        <h2 class="h4 mb-3">طالب جديد</h2>
                        <p>أنشئ حساب الطالب من خلال استمارة التسجيل.</p>
                        <a class="btn btn-primary student-action px-4" href="./lo.php?mode=register">إنشاء حساب طالب</a>
                    </section>
                </div>
                <div class="col-md-6">
                    <section class="option-card p-4">
                        <h2 class="h4 mb-3">لديك حساب؟</h2>
                        <p>سجّل الدخول للعودة إلى صفحتك.</p>
                        <a class="btn btn-primary student-action px-4" href="./lo.php">تسجيل الدخول</a>
                    </section>
                </div>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>