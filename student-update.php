<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';
startStudentSession();

if (!isset($_SESSION['student_id']) || !is_int($_SESSION['student_id'])) {
    header('Location: ./login.php');
    exit;
}

function redirectStudentUpdate(string $message): void
{
    $_SESSION['student_dashboard_notice'] = $message;
    header('Location: ./user-dashboard.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirectStudentUpdate('طريقة الطلب غير مسموح بها.');
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken) || !hash_equals(studentCsrfToken(), $submittedToken)) {
    redirectStudentUpdate('انتهت صلاحية النموذج. حدّث الصفحة ثم حاول مرة أخرى.');
}

$fieldLimits = [
    'guardian_name' => 255,
    'email' => 254,
    'phone' => 50,
    'address' => 500,
    'student_name' => 255,
    'father_name' => 255,
    'mother_name' => 255,
];
$textByteLimits = [
    'medical_conditions' => 65535,
    'emergency_contacts' => 65535,
];
$requiredFields = [
    'guardian_name', 'email', 'phone', 'address', 'student_name',
    'birth_date', 'wilaya', 'gender', 'father_name', 'mother_name',
];
$optionalFields = [
    'student_health', 'parents_status', 'medical_conditions', 'emergency_contacts',
];
$values = [];

foreach (array_merge($requiredFields, $optionalFields) as $field) {
    $value = $_POST[$field] ?? '';
    if (!is_string($value)) {
        redirectStudentUpdate('تحقق من البيانات المدخلة ثم حاول مرة أخرى.');
    }

    $values[$field] = trim($value);
    if (in_array($field, $requiredFields, true) && $values[$field] === '') {
        redirectStudentUpdate('يرجى ملء جميع المعلومات المطلوبة.');
    }

    if (isset($fieldLimits[$field])) {
        $characterCount = preg_match_all('/./us', $values[$field], $matches);
        $characterCount = $characterCount === false ? strlen($values[$field]) : $characterCount;
        if ($characterCount > $fieldLimits[$field]) {
            redirectStudentUpdate('أحد الحقول يتجاوز الحد المسموح به.');
        }
    }

    if (isset($textByteLimits[$field]) && strlen($values[$field]) > $textByteLimits[$field]) {
        redirectStudentUpdate('أحد الحقول النصية طويل جدًا.');
    }
}

if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
    redirectStudentUpdate('البريد الإلكتروني غير صالح.');
}

$birthDate = DateTime::createFromFormat('!Y-m-d', $values['birth_date']);
if (!$birthDate || $birthDate->format('Y-m-d') !== $values['birth_date'] ||
    $birthDate > new DateTime('today')) {
    redirectStudentUpdate('تاريخ الميلاد غير صالح.');
}

$wilayaCodes = array_map(static function (int $number): string {
    return sprintf('%02d', $number);
}, range(1, 58));
if (!in_array($values['wilaya'], $wilayaCodes, true) ||
    !in_array($values['gender'], ['male', 'female'], true) ||
    !in_array($values['student_health'], ['', 'good', 'average', 'needs_attention'], true) ||
    !in_array($values['parents_status'], ['', 'together', 'separated'], true)) {
    redirectStudentUpdate('أحد الاختيارات غير صالح.');
}

$values['student_health'] = $values['student_health'] === '' ? null : $values['student_health'];
$values['parents_status'] = $values['parents_status'] === '' ? null : $values['parents_status'];
$values['medical_conditions'] = $values['medical_conditions'] === '' ? null : $values['medical_conditions'];
$values['emergency_contacts'] = $values['emergency_contacts'] === '' ? null : $values['emergency_contacts'];

try {
    $pdo = registrationDatabase();
    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        'UPDATE student_details
         SET guardian_name = :guardian_name,
             email = :email,
             phone = :phone,
             address = :address,
             student_name = :student_name,
             birth_date = :birth_date,
             wilaya = :wilaya,
             gender = :gender,
             father_name = :father_name,
             mother_name = :mother_name,
             student_health = :student_health,
             medical_conditions = :medical_conditions,
             parents_status = :parents_status,
             emergency_contacts = :emergency_contacts
         WHERE id = :id'
    );
    $statement->execute($values + ['id' => $_SESSION['student_id']]);

    $registrationStatement = $pdo->prepare(
        'UPDATE student_registrations
         SET student_name = :student_name, email = :email
         WHERE student_detail_id = :id'
    );
    $registrationStatement->execute([
        'student_name' => $values['student_name'],
        'email' => $values['email'],
        'id' => $_SESSION['student_id'],
    ]);

    $pdo->commit();
    $_SESSION['student_name'] = $values['student_name'];
    $_SESSION['student_email'] = $values['email'];
    redirectStudentUpdate('تم حفظ التعديلات بنجاح.');
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
        redirectStudentUpdate('هذا البريد الإلكتروني مسجل لحساب آخر.');
    }
    error_log('Student profile update error: ' . $exception->getMessage());
    redirectStudentUpdate('تعذر حفظ المعلومات. تحقق من قاعدة البيانات ثم حاول مرة أخرى.');
} catch (RuntimeException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($exception->getMessage());
    redirectStudentUpdate('إعدادات قاعدة البيانات غير مكتملة على الخادم.');
}
