<?php
declare(strict_types=1);

require_once __DIR__ . '/staff-support.php';
startStaffSession();

$message = $_SESSION['staff_notice'] ?? '';
unset($_SESSION['staff_notice']);
$error = '';
$pdo = null;
$students = [];
$results = [];
$staffUsers = [];
$registrationAccounts = [];
$counts = ['students' => 0, 'children' => 0];

try {
    $pdo = registrationDatabase();
    $isStaff = isset($_SESSION['staff_id']) && is_int($_SESSION['staff_id']);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals(staffCsrfToken(), $token)) {
            throw new RuntimeException('انتهت صلاحية النموذج. حدّث الصفحة ثم حاول مرة أخرى.');
        }

        $action = $_POST['action'] ?? '';
        if (!is_string($action)) {
            throw new RuntimeException('الطلب غير صالح.');
        }

        if ($action === 'login') {
            $email = $_POST['email'] ?? '';
            $password = $_POST['password'] ?? '';
            if (!is_string($email) || !is_string($password) ||
                !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('البريد الإلكتروني أو كلمة المرور غير صحيحة.');
            }
            $statement = $pdo->prepare(
                'SELECT id, full_name, email, password_hash, role
                 FROM staff_users
                 WHERE email = :email AND is_active = 1
                 LIMIT 1'
            );
            $statement->execute(['email' => trim($email)]);
            $staff = $statement->fetch();
            if (!$staff || !password_verify($password, $staff['password_hash'])) {
                throw new RuntimeException('البريد الإلكتروني أو كلمة المرور غير صحيحة.');
            }
            session_regenerate_id(true);
            $_SESSION['staff_id'] = (int) $staff['id'];
            $_SESSION['staff_name'] = $staff['full_name'];
            $_SESSION['staff_role'] = $staff['role'];
            $_SESSION['staff_csrf_token'] = bin2hex(random_bytes(32));
            header('Location: ./admin.php');
            exit;
        }

        if (!$isStaff) {
            http_response_code(403);
            throw new RuntimeException('يرجى تسجيل الدخول بحساب الإدارة أو الأستاذ.');
        }

        if ($action === 'logout') {
            unset($_SESSION['staff_id'], $_SESSION['staff_name'], $_SESSION['staff_role'], $_SESSION['staff_csrf_token']);
            session_regenerate_id(true);
            header('Location: ./admin.php');
            exit;
        }

        if ($action === 'create_teacher') {
            if (($_SESSION['staff_role'] ?? '') !== 'admin') {
                http_response_code(403);
                throw new RuntimeException('إنشاء حسابات الأساتذة متاح للمدير فقط.');
            }
            $name = $_POST['full_name'] ?? '';
            $email = $_POST['email'] ?? '';
            $password = $_POST['password'] ?? '';
            if (!is_string($name) || !is_string($email) || !is_string($password) ||
                trim($name) === '' || strlen(trim($name)) > 255 ||
                !filter_var(trim($email), FILTER_VALIDATE_EMAIL) ||
                strlen($password) < 8 || strlen($password) > 4096) {
                throw new RuntimeException('أدخل اسمًا وبريدًا صالحًا وكلمة مرور من 8 أحرف على الأقل.');
            }
            $statement = $pdo->prepare(
                'INSERT INTO staff_users (full_name, email, password_hash, role)
                 VALUES (:full_name, :email, :password_hash, "teacher")'
            );
            $statement->execute([
                'full_name' => trim($name),
                'email' => trim($email),
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $_SESSION['staff_notice'] = 'تم إنشاء حساب الأستاذ بنجاح.';
            header('Location: ./admin.php');
            exit;
        }

        if (in_array($action, ['update_registration_account', 'delete_registration_account'], true)) {
            if (($_SESSION['staff_role'] ?? '') !== 'admin') {
                http_response_code(403);
                throw new RuntimeException('إدارة حسابات المسجلين متاحة للمدير فقط.');
            }

            $accountType = $_POST['account_type'] ?? '';
            $accountId = filter_var($_POST['account_id'] ?? null, FILTER_VALIDATE_INT);
            if (!is_string($accountType) || !in_array($accountType, ['student', 'child'], true) ||
                !is_int($accountId) || $accountId < 1) {
                throw new RuntimeException('الحساب المحدد غير صالح.');
            }
            $table = $accountType === 'child' ? 'child_details' : 'student_details';

            if ($action === 'delete_registration_account') {
                $photoColumn = $accountType === 'child' ? 'child_photo_path' : 'student_photo_path';
                $pdo->beginTransaction();
                $fileStatement = $pdo->prepare(
                    'SELECT ' . $photoColumn . ', birth_certificate_path FROM ' . $table . ' WHERE id = :id LIMIT 1'
                );
                $fileStatement->execute(['id' => $accountId]);
                $accountFiles = $fileStatement->fetch();
                if (!$accountFiles) {
                    $pdo->rollBack();
                    throw new RuntimeException('الحساب المحدد غير موجود.');
                }
                $statement = $pdo->prepare('DELETE FROM ' . $table . ' WHERE id = :id');
                $statement->execute(['id' => $accountId]);
                if ($statement->rowCount() !== 1) {
                    $pdo->rollBack();
                    throw new RuntimeException('الحساب المحدد غير موجود.');
                }
                $pdo->commit();

                $fileDeletionFailed = false;
                $uploadDirectory = registrationUploadDirectory();
                foreach ($accountFiles as $fileName) {
                    if (!is_string($fileName) || basename($fileName) !== $fileName ||
                        preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp|pdf)\z/i', $fileName) !== 1) {
                        error_log('Skipped deleting an invalid registration file name.');
                        $fileDeletionFailed = true;
                        continue;
                    }
                    $filePath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
                    if (is_file($filePath) && !unlink($filePath)) {
                        error_log('Could not delete registration upload: ' . $filePath);
                        $fileDeletionFailed = true;
                    }
                }
                $_SESSION['staff_notice'] = $fileDeletionFailed
                    ? 'تم حذف الحساب، لكن تعذر حذف أحد ملفاته. يرجى مراجعة سجل الخادم.'
                    : 'تم حذف الحساب وملفاته بنجاح.';
                header('Location: ./admin.php');
                exit;
            }

            $personName = $_POST['person_name'] ?? '';
            $guardianName = $_POST['guardian_name'] ?? '';
            $email = $_POST['email'] ?? '';
            $phone = $_POST['phone'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            if (!is_string($personName) || !is_string($guardianName) ||
                !is_string($email) || !is_string($phone) || !is_string($newPassword) ||
                trim($personName) === '' || strlen(trim($personName)) > 255 ||
                trim($guardianName) === '' || strlen(trim($guardianName)) > 255 ||
                !filter_var(trim($email), FILTER_VALIDATE_EMAIL) || strlen(trim($email)) > 254 ||
                trim($phone) === '' || strlen(trim($phone)) > 50 ||
                ($newPassword !== '' && (strlen($newPassword) < 8 || strlen($newPassword) > 4096))) {
                throw new RuntimeException('تحقق من الاسم والبريد ورقم الهاتف وكلمة المرور الجديدة.');
            }

            $nameColumn = $accountType === 'child' ? 'child_name' : 'student_name';
            $pdo->beginTransaction();
            $statement = $pdo->prepare(
                'SELECT id FROM ' . $table . ' WHERE id = :id LIMIT 1'
            );
            $statement->execute(['id' => $accountId]);
            if (!$statement->fetchColumn()) {
                $pdo->rollBack();
                throw new RuntimeException('الحساب المحدد غير موجود.');
            }
            $updateSql = 'UPDATE ' . $table . '
                          SET ' . $nameColumn . ' = :person_name,
                              guardian_name = :guardian_name,
                              email = :email,
                              phone = :phone';
            if ($newPassword !== '') {
                $updateSql .= ', password_hash = :password_hash';
            }
            $updateSql .= ' WHERE id = :id';
            $parameters = [
                'person_name' => trim($personName),
                'guardian_name' => trim($guardianName),
                'email' => trim($email),
                'phone' => trim($phone),
                'id' => $accountId,
            ];
            if ($newPassword !== '') {
                $parameters['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }
            $statement = $pdo->prepare($updateSql);
            $statement->execute($parameters);

            if ($accountType === 'student') {
                $registrationStatement = $pdo->prepare(
                    'UPDATE student_registrations
                     SET student_name = :student_name, email = :email
                     WHERE student_detail_id = :id'
                );
                $registrationStatement->execute([
                    'student_name' => trim($personName),
                    'email' => trim($email),
                    'id' => $accountId,
                ]);
            }
            $pdo->commit();
            $_SESSION['staff_notice'] = 'تم تعديل بيانات الحساب بنجاح.';
            header('Location: ./admin.php');
            exit;
        }

        if ($action === 'add_result') {
            $accountType = $_POST['account_type'] ?? '';
            $accountId = filter_var($_POST['account_id'] ?? null, FILTER_VALIDATE_INT);
            $subject = $_POST['subject'] ?? '';
            $evaluation = $_POST['evaluation'] ?? '';
            $notes = $_POST['notes'] ?? '';
            $term = $_POST['term'] ?? '';
            $schoolYear = $_POST['school_year'] ?? '';
            $evaluations = ['excellent', 'very_good', 'good', 'average', 'needs_follow_up'];
            $terms = ['first', 'second', 'third'];
            if (!is_string($accountType) || !in_array($accountType, ['student', 'child'], true) ||
                !is_int($accountId) || $accountId < 1 ||
                !is_string($subject) || trim($subject) === '' || strlen(trim($subject)) > 120 ||
                !is_string($evaluation) || !in_array($evaluation, $evaluations, true) ||
                !is_string($notes) || strlen($notes) > 65535 ||
                !is_string($term) || !in_array($term, $terms, true) ||
                !is_string($schoolYear) ||
                !preg_match('/\A\d{4}-\d{4}\z/', $schoolYear) ||
                (int) substr($schoolYear, 5, 4) !== (int) substr($schoolYear, 0, 4) + 1) {
                throw new RuntimeException('تحقق من بيانات النتيجة وأعد المحاولة.');
            }

            $table = $accountType === 'child' ? 'child_details' : 'student_details';
            $statement = $pdo->prepare('SELECT id FROM ' . $table . ' WHERE id = :id LIMIT 1');
            $statement->execute(['id' => $accountId]);
            if (!$statement->fetchColumn()) {
                throw new RuntimeException('الحساب المحدد غير موجود.');
            }

            $statement = $pdo->prepare(
                'INSERT INTO academic_results
                    (student_detail_id, child_detail_id, staff_user_id, subject, evaluation, notes, term, school_year)
                 VALUES
                    (:student_id, :child_id, :staff_id, :subject, :evaluation, :notes, :term, :school_year)'
            );
            $statement->execute([
                'student_id' => $accountType === 'student' ? $accountId : null,
                'child_id' => $accountType === 'child' ? $accountId : null,
                'staff_id' => $_SESSION['staff_id'],
                'subject' => trim($subject),
                'evaluation' => $evaluation,
                'notes' => trim($notes) === '' ? null : trim($notes),
                'term' => $term,
                'school_year' => $schoolYear,
            ]);
            $_SESSION['staff_notice'] = 'تم حفظ النتيجة في حساب الطالب.';
            header('Location: ./admin.php');
            exit;
        }

        throw new RuntimeException('العملية المطلوبة غير معروفة.');
    }

    if ($isStaff) {
        $studentStatement = $pdo->query(
            "SELECT id, student_name AS person_name, email, 'student' AS account_type FROM student_details
             UNION ALL
             SELECT id, child_name AS person_name, email, 'child' AS account_type FROM child_details
             ORDER BY person_name"
        );
        $students = $studentStatement->fetchAll();
        $countStatement = $pdo->query(
            'SELECT
                (SELECT COUNT(*) FROM student_details) AS students,
                (SELECT COUNT(*) FROM child_details) AS children'
        );
        $counts = $countStatement->fetch() ?: $counts;
        $resultStatement = $pdo->query(
            "SELECT r.subject, r.evaluation, r.notes, r.term, r.school_year, r.created_at,
                    COALESCE(s.student_name, c.child_name) AS person_name,
                    COALESCE(s.email, c.email) AS person_email,
                    COALESCE(s.id, c.id) AS account_id,
                    CASE WHEN r.child_detail_id IS NULL THEN 'student' ELSE 'child' END AS account_type,
                    u.full_name AS entered_by
             FROM academic_results r
             LEFT JOIN student_details s ON s.id = r.student_detail_id
             LEFT JOIN child_details c ON c.id = r.child_detail_id
             INNER JOIN staff_users u ON u.id = r.staff_user_id
             ORDER BY r.created_at DESC
             LIMIT 100"
        );
        $results = $resultStatement->fetchAll();
        if (($_SESSION['staff_role'] ?? '') === 'admin') {
            $staffUsers = $pdo->query(
                "SELECT full_name, email, role, is_active FROM staff_users ORDER BY role, full_name"
            )->fetchAll();
            $registrationAccounts = $pdo->query(
                "SELECT id, student_name AS person_name, guardian_name, email, phone,
                        created_at, 'student' AS account_type
                 FROM student_details
                 UNION ALL
                 SELECT id, child_name AS person_name, guardian_name, email, phone,
                        created_at, 'child' AS account_type
                 FROM child_details
                 ORDER BY created_at DESC"
            )->fetchAll();
        }
    }
} catch (PDOException $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
        http_response_code(400);
        $error = 'هذا البريد الإلكتروني مسجل لحساب من قبل.';
    } else {
        error_log('Staff dashboard database error: ' . $exception->getMessage());
        http_response_code(500);
        $error = 'تعذر تحميل لوحة الإدارة أو حفظ البيانات. تحقق من قاعدة البيانات.';
    }
} catch (RuntimeException $exception) {
    if (http_response_code() < 400) {
        http_response_code(400);
    }
    $error = $exception->getMessage();
}

$isStaff = isset($_SESSION['staff_id']) && is_int($_SESSION['staff_id']);
$csrfToken = escapeStaffValue(staffCsrfToken());
$role = $_SESSION['staff_role'] ?? '';
$evaluationNames = [
    'excellent' => 'ممتاز',
    'very_good' => 'جيد جدًا',
    'good' => 'جيد',
    'average' => 'متوسط',
    'needs_follow_up' => 'يحتاج إلى متابعة',
];
$termNames = ['first' => 'الفصل الأول', 'second' => 'الفصل الثاني', 'third' => 'الفصل الثالث'];
$currentYear = (int) date('Y');
$schoolYearDefault = date('n') >= 9 ? $currentYear . '-' . ($currentYear + 1) : ($currentYear - 1) . '-' . $currentYear;
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $isStaff ? 'لوحة الإدارة' : 'دخول الإدارة' ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&display=swap">
    <style>
        :root { color-scheme: light; }
        body { min-height: 100vh; color: #25382d; background: radial-gradient(ellipse at 10% 0, #e1efe5, transparent 34rem), linear-gradient(145deg, #f3f7f2, #faf8ef); font-family: "Amiri", serif; }
        .hero { position: relative; overflow: hidden; color: #fff; background: linear-gradient(120deg, #103b2a, #174b36 58%, #39805b); box-shadow: 0 1rem 2.5rem #174b3626; }
        .hero::after { position: absolute; top: -150px; left: 8%; width: 280px; height: 280px; border: 1px solid #ffffff24; border-radius: 50%; box-shadow: 0 0 0 28px #ffffff08, 0 0 0 56px #ffffff05; content: ""; pointer-events: none; }
        .hero .container { position: relative; z-index: 1; }
        .admin-brand-lockup { display: flex; align-items: center; gap: 1rem; min-width: 0; }
        .admin-logo { width: 58px; height: 58px; flex: none; padding: 3px; border: 2px solid #ffffff9c; border-radius: 50%; background: #fff; object-fit: contain; }
        .admin-brand-lockup h1 { font-weight: 700; }
        .admin-eyebrow { display: block; margin-bottom: .2rem; color: #c8e5d1; font-size: .9rem; }
        .panel { border: 1px solid #e3ebe2; border-radius: 1.15rem; background: #fff; box-shadow: 0 .75rem 1.8rem #174b3612; }
        .login { width: min(100% - 2rem, 480px); margin: clamp(2rem, 9vh, 5rem) auto; }
        .login .admin-logo { width: 78px; height: 78px; border-color: #caa84a; }
        .stats-panel { position: relative; overflow: hidden; min-height: 132px; border-top: 3px solid #4f9568; }
        .stats-panel > i { position: absolute; top: 1rem; left: 1.1rem; color: #d7e9dc; font-size: 2rem; }
        .stats-panel strong { display: block; margin-top: .35rem; color: #174b36; font-size: clamp(1.8rem, 4vw, 2.5rem); line-height: 1.1; }
        .panel h2 { color: #174b36; font-weight: 700; }
        .form-label { color: #40594a; font-weight: 700; }
        .form-control, .form-select { min-height: 44px; border-color: #d7e2d9; border-radius: .7rem; }
        .form-control:focus, .form-select:focus { border-color: #6b9b7a; box-shadow: 0 0 0 .2rem #174b3618; }
        .btn { border-radius: .7rem; font-weight: 700; }
        .btn-success { border-color: #174b36; background: #174b36; }
        .btn-success:hover, .btn-success:focus-visible { border-color: #103b2a; background: #103b2a; }
        .table { --bs-table-bg: transparent; }
        .table thead th { color: #174b36; background: #edf5ef; white-space: nowrap; }
        .table tbody tr:hover { --bs-table-bg: #f7faf7; }
        .alert { border: 1px solid #d5e7d8; border-radius: .9rem; }
        a:focus-visible, button:focus-visible { outline: 3px solid #caa84a; outline-offset: 3px; }
        @media (max-width: 575.98px) {
            .hero .container { align-items: flex-start !important; flex-direction: column; }
            .admin-brand-lockup { gap: .75rem; }
            .admin-logo { width: 48px; height: 48px; }
            .admin-brand-lockup h1 { font-size: 1.2rem; }
            main.container { padding-inline: 1rem; }
            .panel { padding: 1.15rem !important; }
            .stats-panel { min-height: 112px; }
            .table { font-size: .9rem; }
        }
    </style>
</head>
<body>
<?php if (!$isStaff): ?>
    <main class="panel login p-4 p-md-5 bg-white">
        <div class="text-center mb-3">
            <img class="admin-logo" src="./imges/images (2).jpg" alt="شعار الجمعية">
        </div>
        <h1 class="h3 text-success text-center mb-2">دخول الإدارة والأستاذة</h1>
        <p class="text-secondary text-center mb-4">لوحة متابعة التسجيلات والنتائج الدراسية</p>
        <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= escapeStaffValue($error) ?></div><?php endif; ?>
        <?php if (!getenv('REGISTRATION_ADMIN_EMAIL') || !getenv('REGISTRATION_ADMIN_PASSWORD_HASH')): ?>
            <div class="alert alert-warning">يلزم إعداد REGISTRATION_ADMIN_EMAIL وREGISTRATION_ADMIN_PASSWORD_HASH في إعدادات الخادم لإنشاء حساب المدير الأول.</div>
        <?php endif; ?>
        <form method="post" action="./admin.php">
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
            <label class="form-label" for="email">البريد الإلكتروني</label>
            <input class="form-control mb-3" type="email" name="email" id="email" autocomplete="username" required>
            <label class="form-label" for="password">كلمة المرور</label>
            <input class="form-control mb-4" type="password" name="password" id="password" autocomplete="current-password" required>
            <button class="btn btn-success w-100" type="submit">تسجيل الدخول</button>
        </form>
        <p class="text-center mt-4 mb-0"><a href="./index.html">العودة إلى الرئيسية</a></p>
    </main>
<?php else: ?>
    <header class="hero py-4">
        <div class="container d-flex justify-content-between align-items-center gap-3">
            <div class="admin-brand-lockup">
                <img class="admin-logo" src="./imges/images (2).jpg" alt="">
                <div>
                <span class="admin-eyebrow">بوابة الطاقم المدرسي</span>
                <h1 class="h3 mb-1">لوحة الإدارة المدرسية</h1>
                <p class="mb-0">مرحبًا <?= escapeStaffValue($_SESSION['staff_name'] ?? '') ?> · <?= $role === 'admin' ? 'مدير' : 'أستاذ' ?></p>
                </div>
            </div>
            <form method="post" action="./admin.php">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <button class="btn btn-outline-light" type="submit"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>تسجيل الخروج</button>
            </form>
        </div>
    </header>
    <main class="container py-4">
        <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= escapeStaffValue($error) ?></div><?php endif; ?>
        <?php if (is_string($message) && $message !== ''): ?><div class="alert alert-success" role="status"><?= escapeStaffValue($message) ?></div><?php endif; ?>
        <?php if ($error === ''): ?>
        <div class="row g-3 mb-4">
            <div class="col-md-4"><section class="panel stats-panel bg-white p-4"><i class="bi bi-people-fill" aria-hidden="true"></i><div class="text-secondary">مجموع الحسابات المسجلة</div><strong><?= (int) $counts['students'] + (int) $counts['children'] ?></strong></section></div>
            <div class="col-md-4"><section class="panel stats-panel bg-white p-4"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i><div class="text-secondary">حسابات الطلاب</div><strong><?= (int) $counts['students'] ?></strong></section></div>
            <div class="col-md-4"><section class="panel stats-panel bg-white p-4"><i class="bi bi-person-hearts" aria-hidden="true"></i><div class="text-secondary">حسابات الأطفال</div><strong><?= (int) $counts['children'] ?></strong></section></div>
        </div>
        <div class="row g-4">
            <div class="col-lg-5">
                <section class="panel bg-white p-4 mb-4">
                    <h2 class="h4 mb-3">إضافة نتيجة دراسية</h2>
                    <form method="post" action="./admin.php">
                        <input type="hidden" name="action" value="add_result">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                        <label class="form-label" for="account">الطفل أو الطالب</label>
                        <select class="form-select mb-3" id="account" name="account_id" required>
                            <option value="">اختر الحساب</option>
                            <?php foreach ($students as $student): ?>
                                <option value="<?= (int) $student['id'] ?>" data-type="<?= escapeStaffValue($student['account_type']) ?>">
                                    <?= escapeStaffValue($student['person_name']) ?> — <?= $student['account_type'] === 'child' ? 'طفل' : 'طالب' ?> (<?= escapeStaffValue($student['email']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="account_type" id="accountType" value="">
                        <label class="form-label" for="subject">المادة / المجال</label>
                        <input class="form-control mb-3" id="subject" name="subject" maxlength="120" required>
                        <label class="form-label" for="evaluation">التقييم</label>
                        <select class="form-select mb-3" id="evaluation" name="evaluation" required>
                            <?php foreach ($evaluationNames as $value => $label): ?>
                                <option value="<?= escapeStaffValue($value) ?>"><?= escapeStaffValue($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label class="form-label" for="notes">ملاحظات</label>
                        <textarea class="form-control mb-3" id="notes" name="notes" rows="3" maxlength="65535"></textarea>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label" for="term">الفصل</label>
                                <select class="form-select" id="term" name="term" required>
                                    <?php foreach ($termNames as $value => $label): ?>
                                        <option value="<?= escapeStaffValue($value) ?>"><?= escapeStaffValue($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="schoolYear">السنة الدراسية</label>
                                <input class="form-control" id="schoolYear" name="school_year" pattern="\d{4}-\d{4}" value="<?= escapeStaffValue($schoolYearDefault) ?>" required>
                            </div>
                        </div>
                        <button class="btn btn-success mt-3" type="submit">حفظ النتيجة</button>
                    </form>
                </section>
                <?php if ($role === 'admin'): ?>
                    <section class="panel bg-white p-4">
                        <h2 class="h4 mb-3">إضافة حساب أستاذ</h2>
                        <form method="post" action="./admin.php">
                            <input type="hidden" name="action" value="create_teacher">
                            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                            <label class="form-label" for="teacherName">اسم الأستاذ</label>
                            <input class="form-control mb-3" id="teacherName" name="full_name" maxlength="255" required>
                            <label class="form-label" for="teacherEmail">البريد الإلكتروني</label>
                            <input class="form-control mb-3" type="email" id="teacherEmail" name="email" required>
                            <label class="form-label" for="teacherPassword">كلمة المرور (8 أحرف على الأقل)</label>
                            <input class="form-control mb-3" type="password" id="teacherPassword" name="password" minlength="8" required>
                            <button class="btn btn-outline-success" type="submit">إنشاء حساب الأستاذ</button>
                        </form>
                    </section>
                <?php endif; ?>
            </div>
            <div class="col-lg-7">
                <?php if ($role === 'admin'): ?>
                    <section class="panel bg-white p-4 mb-4">
                        <h2 class="h4 mb-3">حسابات الطاقم</h2>
                        <div class="table-responsive"><table class="table align-middle mb-0">
                            <thead><tr><th>الاسم</th><th>البريد</th><th>الصلاحية</th><th>الحالة</th></tr></thead>
                            <tbody><?php foreach ($staffUsers as $member): ?>
                                <tr><td><?= escapeStaffValue($member['full_name']) ?></td><td><?= escapeStaffValue($member['email']) ?></td><td><?= $member['role'] === 'admin' ? 'مدير' : 'أستاذ' ?></td><td><?= (int) $member['is_active'] === 1 ? 'نشط' : 'موقوف' ?></td></tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                    </section>
                    <section class="panel bg-white p-4 mb-4">
                        <h2 class="h4 mb-3">حسابات المسجلين</h2>
                        <p class="text-secondary">عدد الحسابات: <?= (int) $counts['students'] + (int) $counts['children'] ?></p>
                        <?php if (!$registrationAccounts): ?>
                            <p class="text-secondary mb-0">لا توجد حسابات مسجلة بعد.</p>
                        <?php else: ?>
                            <div class="table-responsive"><table class="table align-middle">
                                <thead><tr><th>نوع الحساب</th><th>الاسم</th><th>ولي الأمر</th><th>البريد</th><th>الهاتف</th><th>تاريخ التسجيل</th><th>الإجراءات</th></tr></thead>
                                <tbody><?php foreach ($registrationAccounts as $account): ?>
                                    <?php $accountFormId = 'update-' . $account['account_type'] . '-' . (int) $account['id']; ?>
                                    <tr>
                                        <td><?= $account['account_type'] === 'child' ? 'طفل' : 'طالب' ?></td>
                                        <td><input class="form-control form-control-sm" form="<?= escapeStaffValue($accountFormId) ?>" name="person_name" aria-label="اسم الطالب أو الطفل" value="<?= escapeStaffValue($account['person_name']) ?>" maxlength="255" required></td>
                                        <td><input class="form-control form-control-sm" form="<?= escapeStaffValue($accountFormId) ?>" name="guardian_name" aria-label="اسم ولي الأمر" value="<?= escapeStaffValue($account['guardian_name']) ?>" maxlength="255" required></td>
                                        <td><input class="form-control form-control-sm" type="email" form="<?= escapeStaffValue($accountFormId) ?>" name="email" aria-label="البريد الإلكتروني" value="<?= escapeStaffValue($account['email']) ?>" maxlength="254" required><input class="form-control form-control-sm mt-2" type="password" form="<?= escapeStaffValue($accountFormId) ?>" name="new_password" aria-label="كلمة مرور جديدة اختيارية" placeholder="كلمة مرور جديدة (اختياري)" minlength="8" maxlength="4096" autocomplete="new-password"></td>
                                        <td><input class="form-control form-control-sm" form="<?= escapeStaffValue($accountFormId) ?>" name="phone" aria-label="رقم الهاتف" value="<?= escapeStaffValue($account['phone']) ?>" maxlength="50" required></td>
                                        <td class="small text-secondary"><?= escapeStaffValue($account['created_at']) ?></td>
                                        <td>
                                            <form id="<?= escapeStaffValue($accountFormId) ?>" method="post" action="./admin.php">
                                                <input type="hidden" name="action" value="update_registration_account">
                                                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                                <input type="hidden" name="account_type" value="<?= escapeStaffValue($account['account_type']) ?>">
                                                <input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
                                                <button class="btn btn-sm btn-outline-success mb-2" type="submit">حفظ</button>
                                            </form>
                                            <form method="post" action="./admin.php" onsubmit="return confirm('هل تريد حذف هذا الحساب نهائيًا؟');">
                                                <input type="hidden" name="action" value="delete_registration_account">
                                                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                                <input type="hidden" name="account_type" value="<?= escapeStaffValue($account['account_type']) ?>">
                                                <input type="hidden" name="account_id" value="<?= (int) $account['id'] ?>">
                                                <button class="btn btn-sm btn-outline-danger" type="submit">حذف الحساب</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?></tbody>
                            </table></div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <section class="panel bg-white p-4">
                    <h2 class="h4 mb-3">النتائج المضافة مؤخرًا</h2>
                    <?php if (!$results): ?>
                        <p class="text-secondary mb-0">لا توجد نتائج مسجلة بعد.</p>
                    <?php else: ?>
                        <div class="table-responsive"><table class="table align-middle">
                            <thead><tr><th>الاسم</th><th>المادة</th><th>التقييم</th><th>الفصل / السنة</th><th>ملاحظات</th></tr></thead>
                            <tbody><?php foreach ($results as $result): ?>
                                <tr>
                                    <td><?= escapeStaffValue($result['person_name']) ?><small class="d-block text-secondary"><?= $result['account_type'] === 'child' ? 'طفل' : 'طالب' ?> · <?= escapeStaffValue($result['person_email']) ?></small></td>
                                    <td><?= escapeStaffValue($result['subject']) ?></td>
                                    <td><?= escapeStaffValue($evaluationNames[$result['evaluation']] ?? $result['evaluation']) ?></td>
                                    <td><?= escapeStaffValue($termNames[$result['term']] ?? $result['term']) ?><small class="d-block text-secondary"><?= escapeStaffValue($result['school_year']) ?></small></td>
                                    <td><?= nl2br(escapeStaffValue($result['notes'])) ?></td>
                                </tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
        <?php endif; ?>
    </main>
    <script>
        const accountSelect = document.getElementById('account');
        const accountType = document.getElementById('accountType');
        if (accountSelect && accountType) {
            accountSelect.addEventListener('change', () => {
                accountType.value = accountSelect.selectedOptions[0].dataset.type || '';
            });
        }
    </script>
<?php endif; ?>
</body>
</html>
