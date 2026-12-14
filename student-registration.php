<?php
declare(strict_types=1);

function respond(int $status, string $message): void
{
    $isChildRegistration = ($_POST['registration_type'] ?? '') === 'child';
    $loginPage = $isChildRegistration ? 'child-login.php' : 'login.php';
    $registrationPage = $isChildRegistration ? 'resgi.html' : 'registrations.html';
    http_response_code($status);
    $safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1"><title>تعذر إتمام التسجيل</title>';
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">';
    echo '<style>
        *{box-sizing:border-box}
        body{min-height:100vh;margin:0;display:grid;place-items:center;padding:1.5rem;background:radial-gradient(circle at 15% 20%,#fbe4d4 0,transparent 24rem),radial-gradient(circle at 85% 80%,#f5e8b7 0,transparent 24rem),#faf8f2;font-family:Amiri,Arial,sans-serif}
        .error-card{width:min(100%,560px);padding:2.5rem 2rem;text-align:center;background:rgba(255,255,255,.97);border:1px solid #f0ddd1;border-radius:1.5rem;box-shadow:0 1.5rem 4rem rgba(92,52,36,.14);animation:error-in .45s ease-out both}
        .error-icon{width:76px;height:76px;margin:0 auto 1rem;display:grid;place-items:center;border-radius:50%;background:#fff1ed;color:#b54a3c;font-size:2rem;box-shadow:0 0 0 8px #fff7f3}
        h1{margin:.75rem 0 .5rem;color:#663b32;font-size:2rem}
        p{margin:.25rem 0 1.5rem;color:#7d685f;font-size:1.15rem;line-height:1.8}
        .actions{display:flex;justify-content:center;gap:.75rem;flex-wrap:wrap}
        .action{display:inline-flex;align-items:center;gap:.45rem;padding:.75rem 1.15rem;border:1px solid #174b36;border-radius:999px;text-decoration:none;font-weight:700}
        .action.primary{background:#174b36;color:#fff}
        .action.secondary{background:#fff;color:#174b36}
        @keyframes error-in{from{opacity:0;transform:translateY(14px) scale(.98)}to{opacity:1;transform:none}}
        @media(max-width:480px){.error-card{padding:2rem 1.25rem}.actions{flex-direction:column}.action{justify-content:center}}
    </style></head><body>';
    echo '<main class="error-card" role="alert"><div class="error-icon"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i></div>';
    echo '<h1>تعذر إتمام التسجيل</h1><p>' . $safeMessage . '</p>';
    echo '<div class="actions"><a class="action primary" href="./' . $registrationPage . '"><i class="fa-solid fa-arrow-rotate-left"></i>العودة وتصحيح البيانات</a>';
    echo '<a class="action secondary" href="./' . $loginPage . '"><i class="fa-solid fa-right-to-bracket"></i>تسجيل الدخول</a></div>';
    echo '</main></body></html>';
    exit;
}

function respondSuccess(): void
{
    $isChildRegistration = ($_POST['registration_type'] ?? '') === 'child';
    $dashboardPage = $isChildRegistration ? 'child-home.php' : 'user-dashboard.php';
    $loginPage = $isChildRegistration ? 'child-login.php' : 'login.php';
    http_response_code(200);
    echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1"><title>تم التسجيل بنجاح</title>';
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">';
    echo '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&display=swap">';
    echo '<style>
        *{box-sizing:border-box}
        body{min-height:100vh;margin:0;display:grid;place-items:center;padding:1.5rem;background:radial-gradient(circle at 12% 18%,#dcebdd 0,transparent 27rem),radial-gradient(circle at 90% 85%,#f2e8c9 0,transparent 24rem),#f7f8f3;font-family:Amiri,serif}
        body:before,body:after{content:"";position:fixed;width:9px;height:9px;border-radius:50%;box-shadow:30px 20px #caa84a,70px -40px #174b36,120px 35px #e89f78,-40px 70px #91b09a,160px 90px #caa84a;animation:float 4s ease-in-out infinite}
        body:before{top:12%;left:8%}body:after{right:12%;bottom:18%;transform:rotate(180deg)}
        .success-card{width:min(100%,520px);padding:2.5rem 2rem;text-align:center;background:#fff;border:1px solid #e8ebdf;border-radius:1.5rem;box-shadow:0 1.5rem 4rem rgba(23,75,54,.14);animation:appear .5s ease-out both}
        .success-logo{width:96px;height:96px;object-fit:contain;padding:4px;border:3px solid #fff;border-radius:50%;box-shadow:0 0 0 2px #caa84a,0 8px 20px rgba(23,75,54,.12)}
        .success-icon{width:64px;height:64px;margin:1.25rem auto .5rem;display:grid;place-items:center;border-radius:50%;background:#e8f4ec;color:#174b36;font-size:1.8rem}
        h1{margin:.5rem 0;color:#174b36;font-size:2rem;font-weight:700}
        p{color:#60756a;font-size:1.2rem}
        .countdown{color:#174b36;font-weight:700}
        .progress{height:7px;margin:1.25rem 0 1.5rem;overflow:hidden;border-radius:99px;background:#edf2ed}
        .progress span{display:block;width:100%;height:100%;border-radius:inherit;background:linear-gradient(90deg,#174b36,#caa84a);transform-origin:right;animation:shrink 4s linear forwards}
        .login-link{display:inline-block;padding:.65rem 1.25rem;border-radius:999px;background:#174b36;color:#fff;text-decoration:none;transition:background .2s,transform .2s}
        .login-link:hover{transform:translateY(-2px);background:#103b2a;color:#fff}
        @keyframes shrink{to{transform:scaleX(0)}}
        @keyframes appear{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
        @keyframes float{50%{transform:translateY(-12px) rotate(8deg)}}
        @media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;transition-duration:.01ms!important}}
    </style></head><body>';
    echo '<main class="success-card">';
    echo '<img class="success-logo" src="./imges/images (2).jpg" alt="شعار الجمعية">';
    echo '<div class="success-icon"><i class="fa-solid fa-check" aria-hidden="true"></i></div>';
    echo '<h1>شكرًا لكم!</h1><p>تم استلام طلب التسجيل بنجاح.</p>';
    echo '<p>سيتم تحويلك إلى لوحتك الخاصة خلال <span class="countdown" id="countdown">4</span> ثوانٍ.</p>';
    echo '<div class="progress" aria-hidden="true"><span></span></div>';
    echo '<a class="login-link" href="./' . $dashboardPage . '">الدخول إلى اللوحة الآن</a>';
    echo '</main><script>
        let seconds = 4;
        const countdown = document.getElementById("countdown");
        const timer = window.setInterval(() => {
            seconds -= 1;
            countdown.textContent = String(seconds);
            if (seconds <= 0) {
                window.clearInterval(timer);
                window.location.replace("./' . $dashboardPage . '");
            }
        }, 1000);
    </script></body></html>';
    exit;
}

function uploadedFile(string $field, array $allowedTypes): array
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        respond(400, 'يرجى تحميل الملفات المطلوبة.');
    }

    $file = $_FILES[$field];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)) {
        respond(400, 'تعذر تحميل أحد الملفات. تحقق من الملف وحاول مرة أخرى.');
    }
    if (!is_uploaded_file($file['tmp_name']) || !is_int($file['size'] ?? null) || $file['size'] > 3145728) {
        respond(400, 'حجم الملف غير مسموح به. الحد الأقصى لكل ملف هو 3 ميغابايت.');
    }

    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($fileInfo === false) {
        respond(500, 'تعذر التحقق من نوع الملف على الخادم.');
    }
    $mimeType = finfo_file($fileInfo, $file['tmp_name']);
    finfo_close($fileInfo);

    if (!is_string($mimeType) || !isset($allowedTypes[$mimeType])) {
        respond(400, 'نوع الملف غير مسموح به.');
    }

    return [
        'tmp_name' => $file['tmp_name'],
        'extension' => $allowedTypes[$mimeType],
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, 'طريقة الطلب غير مسموح بها.');
}

$registrationType = $_POST['registration_type'] ?? 'student';
if (!is_string($registrationType) || !in_array($registrationType, ['student', 'child'], true)) {
    respond(400, 'نوع التسجيل غير صالح.');
}
$isChildRegistration = $registrationType === 'child';
if ($isChildRegistration) {
    $_POST['studentName'] = $_POST['childName'] ?? null;
    $_POST['studentHealth'] = $_POST['childHealth'] ?? '';
}

$requiredFields = [
    'name' => 'الاسم الكامل',
    'email' => 'البريد الإلكتروني',
    'password' => 'كلمة المرور',
    'phone' => 'رقم الهاتف',
    'address' => 'العنوان',
    'studentName' => $isChildRegistration ? 'اسم الطفل' : 'اسم الطالب',
    'birthDate' => 'تاريخ الميلاد',
    'wilaya' => 'الولاية',
    'gender' => 'الجنس',
    'fatherName' => 'اسم الأب',
    'motherName' => 'اسم الأم',
];

$values = [];
foreach ($requiredFields as $field => $label) {
    $value = $_POST[$field] ?? null;
    if (!is_string($value)) {
        respond(400, 'بيانات النموذج غير مكتملة أو غير صحيحة.');
    }
    $values[$field] = $field === 'password' ? $value : trim($value);
    if ($values[$field] === '') {
        respond(400, 'يرجى إدخال ' . $label . '.');
    }
}

if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
    respond(400, 'البريد الإلكتروني غير صالح.');
}
if (strlen($values['password']) < 8 || strlen($values['password']) > 4096) {
    respond(400, 'يجب أن تتكون كلمة المرور من 8 أحرف على الأقل.');
}
if (!in_array($values['gender'], ['male', 'female'], true)) {
    respond(400, 'اختيار الجنس غير صالح.');
}
if (!in_array($values['wilaya'], array_map(static function (int $number): string {
    return sprintf('%02d', $number);
}, range(1, 58)), true)) {
    respond(400, 'اختيار الولاية غير صالح.');
}

$birthDate = DateTime::createFromFormat('!Y-m-d', $values['birthDate']);
if (!$birthDate || $birthDate->format('Y-m-d') !== $values['birthDate'] || $birthDate > new DateTime('today')) {
    respond(400, 'تاريخ الميلاد غير صالح.');
}

$allowedHealth = ['', 'good', 'average', 'needs_attention'];
$allowedParentsStatus = ['', 'together', 'separated'];
$values['studentHealth'] = $_POST['studentHealth'] ?? '';
$values['parentsStatus'] = $_POST['parentsStatus'] ?? '';
$values['medicalConditions'] = $_POST['medicalConditions'] ?? '';
$values['emergencyContacts'] = $_POST['emergencyContacts'] ?? '';
foreach (['studentHealth', 'parentsStatus', 'medicalConditions', 'emergencyContacts'] as $field) {
    if (!is_string($values[$field])) {
        respond(400, 'بيانات النموذج غير صحيحة.');
    }
}
if (!in_array($values['studentHealth'], $allowedHealth, true) ||
    !in_array($values['parentsStatus'], $allowedParentsStatus, true)) {
    respond(400, 'أحد الاختيارات غير صالح.');
}

$signatureData = $_POST['guardianSignature'] ?? null;
if (!is_string($signatureData) ||
    !preg_match('/\Adata:image\/png;base64,([A-Za-z0-9+\/]+={0,2})\z/', $signatureData, $signatureMatch)) {
    respond(400, 'يرجى إضافة توقيع ولي الأمر.');
}
$signature = base64_decode($signatureMatch[1], true);
if ($signature === false || strlen($signature) > 1048576 || substr($signature, 0, 8) !== "\x89PNG\r\n\x1a\n") {
    respond(400, 'التوقيع الإلكتروني غير صالح.');
}

$personPhoto = uploadedFile($isChildRegistration ? 'childPhoto' : 'studentPhoto', [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
]);
$birthCertificate = uploadedFile('birthCertificate', [
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
]);

require_once __DIR__ . '/database-connection.php';

try {
    $pdo = registrationDatabase();
} catch (PDOException $exception) {
    error_log('Registration database connection/schema error: ' . $exception->getMessage());
    respond(500, 'تعذر الاتصال بقاعدة البيانات. تحقق من إعدادات MySQL ووجود قاعدة البيانات.');
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    respond(500, 'إعدادات قاعدة البيانات غير مكتملة على الخادم.');
}

$uploadDirectory = registrationUploadDirectory();
if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0700, true) && !is_dir($uploadDirectory)) {
    respond(500, 'تعذر إنشاء مجلد حفظ الملفات على الخادم.');
}

$detailsTable = $isChildRegistration ? 'child_details' : 'student_details';
$personNameColumn = $isChildRegistration ? 'child_name' : 'student_name';
$personPhotoColumn = $isChildRegistration ? 'child_photo_path' : 'student_photo_path';
$personHealthColumn = $isChildRegistration ? 'child_health' : 'student_health';
$storedFiles = [];
foreach ([
    $personPhotoColumn => $personPhoto,
    'birth_certificate_path' => $birthCertificate,
] as $field => $upload) {
    $fileName = bin2hex(random_bytes(16)) . '.' . $upload['extension'];
    $targetPath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($upload['tmp_name'], $targetPath)) {
        foreach ($storedFiles as $storedFile) {
            if (is_file($storedFile)) {
                unlink($storedFile);
            }
        }
        respond(500, 'تعذر حفظ الملفات المرفقة على الخادم.');
    }
    $storedFiles[$field] = $targetPath;
    $values[$field] = $fileName;
}

$values['password_hash'] = password_hash($values['password'], PASSWORD_DEFAULT);
unset($values['password']);

try {
    $pdo->beginTransaction();
    $statement = $pdo->prepare(
        'INSERT INTO ' . $detailsTable . ' (
            guardian_name, email, password_hash, phone, address, ' . $personNameColumn . ', birth_date, wilaya, gender,
            ' . $personPhotoColumn . ', birth_certificate_path, father_name, mother_name, ' . $personHealthColumn . ',
            medical_conditions, parents_status, emergency_contacts, guardian_signature
        ) VALUES (
            :name, :email, :password_hash, :phone, :address, :personName, :birthDate, :wilaya, :gender,
            :personPhoto, :birth_certificate_path, :fatherName, :motherName, :personHealth,
            :medicalConditions, :parentsStatus, :emergencyContacts, :guardianSignature
        )'
    );
    $statement->bindValue(':name', $values['name']);
    $statement->bindValue(':email', $values['email']);
    $statement->bindValue(':password_hash', $values['password_hash']);
    $statement->bindValue(':phone', $values['phone']);
    $statement->bindValue(':address', $values['address']);
    $statement->bindValue(':personName', $values['studentName']);
    $statement->bindValue(':birthDate', $values['birthDate']);
    $statement->bindValue(':wilaya', $values['wilaya']);
    $statement->bindValue(':gender', $values['gender']);
    $statement->bindValue(':personPhoto', $values[$personPhotoColumn]);
    $statement->bindValue(':birth_certificate_path', $values['birth_certificate_path']);
    $statement->bindValue(':fatherName', $values['fatherName']);
    $statement->bindValue(':motherName', $values['motherName']);
    $statement->bindValue(':personHealth', $values['studentHealth'] === '' ? null : $values['studentHealth']);
    $statement->bindValue(':medicalConditions', $values['medicalConditions'] === '' ? null : $values['medicalConditions']);
    $statement->bindValue(':parentsStatus', $values['parentsStatus'] === '' ? null : $values['parentsStatus']);
    $statement->bindValue(':emergencyContacts', $values['emergencyContacts'] === '' ? null : $values['emergencyContacts']);
    $statement->bindValue(':guardianSignature', $signature, PDO::PARAM_LOB);
    $statement->execute();
    $detailId = (int) $pdo->lastInsertId();

    if (!$isChildRegistration) {
        $studentStatement = $pdo->prepare(
            'INSERT INTO student_registrations (student_detail_id, student_name, email)
             VALUES (:student_detail_id, :student_name, :email)'
        );
        $studentStatement->execute([
            'student_detail_id' => $detailId,
            'student_name' => $values['studentName'],
            'email' => $values['email'],
        ]);
    }
    $pdo->commit();
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($storedFiles as $storedFile) {
        if (is_file($storedFile)) {
            unlink($storedFile);
        }
    }
    if ($exception->getCode() === '23000' && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
        respond(409, 'هذا البريد الإلكتروني مسجل من قبل.');
    }
    error_log('Registration insert error: ' . $exception->getMessage());
    respond(500, 'تعذر حفظ التسجيل. حاول مرة أخرى لاحقًا.');
}

require_once __DIR__ . '/student-support.php';
startStudentSession();

session_regenerate_id(true);
if ($isChildRegistration) {
    $_SESSION['child_id'] = $detailId;
    $_SESSION['child_name'] = $values['studentName'];
    $_SESSION['child_email'] = $values['email'];
    $_SESSION['child_csrf_token'] = bin2hex(random_bytes(32));
} else {
    $_SESSION['student_id'] = $detailId;
    $_SESSION['student_name'] = $values['studentName'];
    $_SESSION['student_email'] = $values['email'];
    $_SESSION['student_csrf_token'] = bin2hex(random_bytes(32));
}

respondSuccess();