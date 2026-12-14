<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';
startStudentSession();

if (!isset($_SESSION['child_id']) || !is_int($_SESSION['child_id'])) {
    header('Location: ./child-login.php');
    exit;
}

function redirectChildUpdate(string $message): void
{
    $_SESSION['child_dashboard_notice'] = $message;
    header('Location: ./child-home.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirectChildUpdate('طريقة الطلب غير مسموح بها.');
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken) ||
    !isset($_SESSION['child_csrf_token']) ||
    !is_string($_SESSION['child_csrf_token']) ||
    !hash_equals($_SESSION['child_csrf_token'], $submittedToken)) {
    redirectChildUpdate('انتهت صلاحية النموذج. حدّث الصفحة ثم حاول مرة أخرى.');
}

$fieldLimits = [
    'guardian_name' => 255,
    'email' => 254,
    'phone' => 50,
    'address' => 500,
    'child_name' => 255,
    'father_name' => 255,
    'mother_name' => 255,
];
$textByteLimits = [
    'medical_conditions' => 65535,
    'emergency_contacts' => 65535,
];
$requiredFields = [
    'guardian_name', 'email', 'phone', 'address', 'child_name',
    'birth_date', 'wilaya', 'gender', 'father_name', 'mother_name',
];
$optionalFields = [
    'child_health', 'parents_status', 'medical_conditions', 'emergency_contacts',
];
$values = [];

foreach (array_merge($requiredFields, $optionalFields) as $field) {
    $value = $_POST[$field] ?? '';
    if (!is_string($value)) {
        redirectChildUpdate('تحقق من البيانات المدخلة ثم حاول مرة أخرى.');
    }

    $values[$field] = trim($value);
    if (in_array($field, $requiredFields, true) && $values[$field] === '') {
        redirectChildUpdate('يرجى ملء جميع المعلومات المطلوبة.');
    }

    if (isset($fieldLimits[$field])) {
        $characterCount = preg_match_all('/./us', $values[$field], $matches);
        $characterCount = $characterCount === false ? strlen($values[$field]) : $characterCount;
        if ($characterCount > $fieldLimits[$field]) {
            redirectChildUpdate('أحد الحقول يتجاوز الحد المسموح به.');
        }
    }

    if (isset($textByteLimits[$field]) && strlen($values[$field]) > $textByteLimits[$field]) {
        redirectChildUpdate('أحد الحقول النصية طويل جدًا.');
    }
}

if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
    redirectChildUpdate('البريد الإلكتروني غير صالح.');
}

$birthDate = DateTime::createFromFormat('!Y-m-d', $values['birth_date']);
if (!$birthDate || $birthDate->format('Y-m-d') !== $values['birth_date'] ||
    $birthDate > new DateTime('today')) {
    redirectChildUpdate('تاريخ الميلاد غير صالح.');
}

$wilayaCodes = array_map(static function (int $number): string {
    return sprintf('%02d', $number);
}, range(1, 58));
if (!in_array($values['wilaya'], $wilayaCodes, true) ||
    !in_array($values['gender'], ['male', 'female'], true) ||
    !in_array($values['child_health'], ['', 'good', 'average', 'needs_attention'], true) ||
    !in_array($values['parents_status'], ['', 'together', 'separated'], true)) {
    redirectChildUpdate('أحد الاختيارات غير صالح.');
}

$values['child_health'] = $values['child_health'] === '' ? null : $values['child_health'];
$values['parents_status'] = $values['parents_status'] === '' ? null : $values['parents_status'];
$values['medical_conditions'] = $values['medical_conditions'] === '' ? null : $values['medical_conditions'];
$values['emergency_contacts'] = $values['emergency_contacts'] === '' ? null : $values['emergency_contacts'];

try {
    $pdo = registrationDatabase();
    $statement = $pdo->prepare(
        'UPDATE child_details
         SET guardian_name = :guardian_name,
             email = :email,
             phone = :phone,
             address = :address,
             child_name = :child_name,
             birth_date = :birth_date,
             wilaya = :wilaya,
             gender = :gender,
             father_name = :father_name,
             mother_name = :mother_name,
             child_health = :child_health,
             medical_conditions = :medical_conditions,
             parents_status = :parents_status,
             emergency_contacts = :emergency_contacts
         WHERE id = :id'
    );
    $statement->execute($values + ['id' => $_SESSION['child_id']]);

    $_SESSION['child_name'] = $values['child_name'];
    $_SESSION['child_email'] = $values['email'];
    redirectChildUpdate('تم حفظ التعديلات بنجاح.');
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
        redirectChildUpdate('هذا البريد الإلكتروني مسجل لحساب آخر.');
    }
    error_log('Child profile update error: ' . $exception->getMessage());
    redirectChildUpdate('تعذر حفظ المعلومات. تحقق من قاعدة البيانات ثم حاول مرة أخرى.');
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    redirectChildUpdate('إعدادات قاعدة البيانات غير مكتملة على الخادم.');
}
