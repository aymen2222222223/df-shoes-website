<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';

startStudentSession();

$kind = $_GET['kind'] ?? '';
$fileColumns = [
    'photo' => 'student_photo_path',
    'certificate' => 'birth_certificate_path',
];
$accountType = 'student';
$accountId = null;

if (isset($_SESSION['student_id']) && is_int($_SESSION['student_id'])) {
    $accountId = $_SESSION['student_id'];
} elseif (isset($_SESSION['child_id']) && is_int($_SESSION['child_id']) &&
    is_string($kind) && in_array($kind, ['child-photo', 'child-certificate'], true)) {
    $accountType = 'child';
    $accountId = $_SESSION['child_id'];
    $fileColumns = [
        'child-photo' => 'child_photo_path',
        'child-certificate' => 'birth_certificate_path',
    ];
}

if ($accountId === null) {
    http_response_code(401);
    exit('يجب تسجيل الدخول أولًا.');
}
if (!is_string($kind) || !isset($fileColumns[$kind])) {
    http_response_code(404);
    exit('الملف غير موجود.');
}

try {
    $pdo = registrationDatabase();
    $column = $fileColumns[$kind];
    $table = $accountType === 'child' ? 'child_details' : 'student_details';
    $statement = $pdo->prepare(
        'SELECT ' . $column . ' FROM ' . $table . ' WHERE id = :id LIMIT 1'
    );
    $statement->execute(['id' => $accountId]);
    $fileName = $statement->fetchColumn();
} catch (PDOException $exception) {
    error_log('Registration file lookup error: ' . $exception->getMessage());
    http_response_code(500);
    exit('تعذر تحميل الملف.');
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    exit('إعدادات قاعدة البيانات غير مكتملة.');
}

if (!is_string($fileName) || basename($fileName) !== $fileName ||
    preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp|pdf)\z/i', $fileName) !== 1) {
    http_response_code(404);
    exit('الملف غير موجود.');
}

$uploadDirectory = registrationUploadDirectory();
$filePath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
if (!is_file($filePath)) {
    http_response_code(404);
    exit('الملف غير موجود.');
}

$fileInfo = finfo_open(FILEINFO_MIME_TYPE);
if ($fileInfo === false) {
    http_response_code(500);
    exit('تعذر التحقق من نوع الملف.');
}
$mimeType = finfo_file($fileInfo, $filePath);
finfo_close($fileInfo);

$allowedTypes = in_array($kind, ['photo', 'child-photo'], true)
    ? ['image/jpeg', 'image/png', 'image/webp']
    : ['application/pdf', 'image/jpeg', 'image/png'];
if (!is_string($mimeType) || !in_array($mimeType, $allowedTypes, true)) {
    http_response_code(404);
    exit('الملف غير موجود.');
}

header('Content-Type: ' . $mimeType);
header('Content-Disposition: inline; filename="' . $fileName . '"');
header('Content-Length: ' . (string) filesize($filePath));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;
