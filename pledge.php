<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';

startStudentSession();

$account = $_GET['account'] ?? $_POST['account'] ?? 'student';
if (!is_string($account) || !in_array($account, ['student', 'child'], true)) {
    http_response_code(400);
    exit('نوع الحساب غير صالح.');
}

$isChild = $account === 'child';
$idKey = $isChild ? 'child_id' : 'student_id';
$csrfKey = $isChild ? 'child_csrf_token' : 'student_csrf_token';
$detailsTable = $isChild ? 'child_details' : 'student_details';
$pledgesTable = $isChild ? 'child_pledges' : 'student_pledges';
$personColumn = $isChild ? 'child_name' : 'student_name';
$loginPage = $isChild ? './child-login.php' : './login.php';
$dashboardPage = $isChild ? './child-home.php' : './user-dashboard.php';
$personLabel = $isChild ? 'الطفل' : 'الطالب';
$guardianLabel = $isChild ? 'ولي الطفل' : 'ولي الطالب';

if (!isset($_SESSION[$idKey]) || !is_int($_SESSION[$idKey])) {
    header('Location: ' . $loginPage);
    exit;
}

$accountId = $_SESSION[$idKey];
$error = '';
$success = '';
$signatureValue = '';

if (!isset($_SESSION[$csrfKey]) || !is_string($_SESSION[$csrfKey])) {
    $_SESSION[$csrfKey] = bin2hex(random_bytes(32));
}
$csrfTokenValue = $_SESSION[$csrfKey];

try {
    $pdo = registrationDatabase();
    if ($isChild) {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS child_pledges (
                user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                guardian_name VARCHAR(255) NOT NULL,
                student_name VARCHAR(255) NOT NULL,
                relationship VARCHAR(120) NOT NULL,
                pledge_date DATE NOT NULL,
                accepted_rules TINYINT(1) NOT NULL DEFAULT 1,
                signature_png MEDIUMBLOB NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_child_pledges_child
                    FOREIGN KEY (user_id) REFERENCES child_details(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } else {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS student_pledges (
            user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
            guardian_name VARCHAR(255) NOT NULL,
            student_name VARCHAR(255) NOT NULL,
            relationship VARCHAR(120) NOT NULL,
            pledge_date DATE NOT NULL,
            accepted_rules TINYINT(1) NOT NULL DEFAULT 1,
            signature_png MEDIUMBLOB NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_student_pledges_student
                FOREIGN KEY (user_id) REFERENCES student_details(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    $profileStatement = $pdo->prepare(
        'SELECT guardian_name, ' . $personColumn . ' AS person_name
         FROM ' . $detailsTable . ' WHERE id = :id LIMIT 1'
    );
    $profileStatement->execute(['id' => $accountId]);
    $profile = $profileStatement->fetch();
    if (!$profile) {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . $loginPage);
        exit;
    }

    $pledgeStatement = $pdo->prepare(
        'SELECT guardian_name, student_name, relationship, pledge_date, accepted_rules, signature_png
         FROM ' . $pledgesTable . ' WHERE user_id = :user_id LIMIT 1'
    );
    $pledgeStatement->execute(['user_id' => $accountId]);
    $pledge = $pledgeStatement->fetch();
} catch (PDOException $exception) {
    error_log('Pledge database error: ' . $exception->getMessage());
    http_response_code(500);
    exit('تعذر تحميل استمارة التعهد. تحقق من قاعدة البيانات.');
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    exit('إعدادات قاعدة البيانات غير مكتملة على الخادم.');
}

$guardianName = $pledge['guardian_name'] ?? $profile['guardian_name'];
$studentName = $pledge['student_name'] ?? $profile['person_name'];
$relationship = $pledge['relationship'] ?? '';
$pledgeDate = $pledge['pledge_date'] ?? date('Y-m-d');
$acceptedRules = isset($pledge['accepted_rules']) && (int) $pledge['accepted_rules'] === 1;

if (isset($pledge['signature_png'])) {
    $storedSignature = $pledge['signature_png'];
    if (is_resource($storedSignature)) {
        $storedSignature = stream_get_contents($storedSignature);
    }
    if (is_string($storedSignature) && $storedSignature !== '') {
        $signatureValue = 'data:image/png;base64,' . base64_encode($storedSignature);
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (($_POST['account'] ?? null) !== $account) {
        http_response_code(400);
        $error = 'نوع الحساب غير صالح.';
    }

    $submittedToken = $_POST['csrf_token'] ?? '';
    if ($error === '' && (!is_string($submittedToken) || !hash_equals($csrfTokenValue, $submittedToken))) {
        http_response_code(403);
        $error = 'انتهت صلاحية الاستمارة. حدّث الصفحة ثم حاول مرة أخرى.';
    } elseif ($error === '') {
        $postedGuardian = $_POST['guardian_name'] ?? '';
        $postedStudent = $_POST['student_name'] ?? '';
        $postedRelationship = $_POST['relationship'] ?? '';
        $postedDate = $_POST['pledge_date'] ?? '';
        $postedSignature = $_POST['signature_png'] ?? '';
        $rulesAccepted = ($_POST['accepted_rules'] ?? '') === 'yes';

        if (!is_string($postedGuardian) || !is_string($postedStudent) ||
            !is_string($postedRelationship) || !is_string($postedDate) ||
            !is_string($postedSignature)) {
            http_response_code(400);
            $error = 'تعذر قراءة بيانات الاستمارة.';
        } else {
            $guardianName = trim($postedGuardian);
            $studentName = trim($postedStudent);
            $relationship = trim($postedRelationship);
            $pledgeDate = $postedDate;
            $signatureValue = $postedSignature;
            $acceptedRules = $rulesAccepted;

            $date = DateTime::createFromFormat('!Y-m-d', $pledgeDate);
            if ($guardianName === '' || strlen($guardianName) > 1020 ||
                $studentName === '' || strlen($studentName) > 1020 ||
                $relationship === '' || strlen($relationship) > 480) {
                http_response_code(400);
                $error = 'يرجى ملء اسم الولي واسم ' . $personLabel . ' ودرجة القرابة.';
            } elseif (!$date || $date->format('Y-m-d') !== $pledgeDate || $date > new DateTime('today')) {
                http_response_code(400);
                $error = 'تاريخ التعهد غير صالح.';
            } elseif (!$rulesAccepted) {
                http_response_code(400);
                $error = 'يرجى الموافقة على النظام الداخلي قبل حفظ التعهد.';
            } elseif (!preg_match('/\Adata:image\/png;base64,([A-Za-z0-9+\/]+={0,2})\z/', $postedSignature, $signatureMatch)) {
                http_response_code(400);
                $error = 'يرجى إضافة توقيع ولي الأمر.';
            } else {
                $signatureBytes = base64_decode($signatureMatch[1], true);
                if ($signatureBytes === false || strlen($signatureBytes) > 1048576 ||
                    substr($signatureBytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
                    http_response_code(400);
                    $error = 'التوقيع الإلكتروني غير صالح.';
                } else {
                    try {
                        $saveStatement = $pdo->prepare(
                            'INSERT INTO ' . $pledgesTable . ' (
                                user_id, guardian_name, student_name, relationship, pledge_date,
                                accepted_rules, signature_png
                            ) VALUES (
                                :user_id, :guardian_name, :student_name, :relationship, :pledge_date,
                                1, :signature_png
                            )
                            ON DUPLICATE KEY UPDATE
                                guardian_name = VALUES(guardian_name),
                                student_name = VALUES(student_name),
                                relationship = VALUES(relationship),
                                pledge_date = VALUES(pledge_date),
                                accepted_rules = VALUES(accepted_rules),
                                signature_png = VALUES(signature_png)'
                        );
                        $saveStatement->bindValue(':user_id', $accountId, PDO::PARAM_INT);
                        $saveStatement->bindValue(':guardian_name', $guardianName);
                        $saveStatement->bindValue(':student_name', $studentName);
                        $saveStatement->bindValue(':relationship', $relationship);
                        $saveStatement->bindValue(':pledge_date', $pledgeDate);
                        $saveStatement->bindValue(':signature_png', $signatureBytes, PDO::PARAM_LOB);
                        $saveStatement->execute();
                        $signatureValue = $postedSignature;
                        $success = 'تم حفظ استمارة التعهد بنجاح.';
                    } catch (PDOException $exception) {
                        error_log('Pledge save error: ' . $exception->getMessage());
                        http_response_code(500);
                        $error = 'تعذر حفظ التعهد. حاول مرة أخرى لاحقًا.';
                    }
                }
            }
        }
    }
}

function escapePledgeValue($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$csrfToken = escapePledgeValue($csrfTokenValue);
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>استمارة التعهد</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&display=swap">
    <style>
        :root { --forest: #174b36; --gold: #caa84a; }
        body { min-height: 100vh; background: #f3f7f2; font-family: "Amiri", serif; }
        .pledge-header { color: #fff; background: linear-gradient(135deg, #103b2a, #24704e); }
        .pledge-card { border: 0; border-radius: 1.25rem; box-shadow: 0 .75rem 2rem rgba(23,75,54,.09); }
        .brand-logo { width: 88px; height: 88px; object-fit: contain; border: 3px solid #fff; border-radius: 50%; background: #fff; box-shadow: 0 0 0 2px var(--gold); }
        .section-title { color: var(--forest); font-weight: 700; }
        .rule-list { padding-right: 1.5rem; }
        .rule-list li { padding: .45rem .25rem; line-height: 1.8; }
        .signature-pad { width: 100%; height: 180px; border: 2px dashed #9bb5a1; border-radius: .8rem; background: #fff; touch-action: none; }
        .signature-pad.is-invalid { border-color: #dc3545; }
        .save-button { border: 0; background: linear-gradient(135deg, #174b36, #103b2a); font-weight: 700; }
        .save-button:hover { background: #103b2a; }
        .print-brand { display: none; }
        @media print {
            @page { size: A4 portrait; margin: 8mm; }
            html, body { width: 100% !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; color: #17251c !important; background: #fff !important; }
            body { display: block !important; }
            .no-print, .pledge-header, .alert { display: none !important; }
            main.container { width: 100% !important; max-width: none !important; margin: 0 !important; padding: 0 !important; }
            .pledge-card { margin: 0 !important; overflow: hidden; border: 1px solid #d5e0d6 !important; border-radius: 4mm !important; box-shadow: none !important; }
            .pledge-card > .card-body { padding: 5mm !important; }
            .print-brand { display: flex; align-items: center; gap: 4mm; padding-bottom: 3mm; border-bottom: 1.2mm solid var(--forest); }
            .print-brand img { width: 18mm; height: 18mm; object-fit: contain; }
            .print-brand h1 { margin: 0; color: var(--forest); font-size: 15pt; font-weight: 700; }
            .print-brand p { margin: 1mm 0 0; color: #526459; font-size: 8pt; }
            .print-brand span { margin-inline-start: auto; padding: 2mm 3mm; border: 1px solid #bed3c2; border-radius: 999px; color: var(--forest); font-size: 8pt; white-space: nowrap; }
            .section-title { color: var(--forest) !important; }
            .pledge-card h2.section-title { margin: 3mm 0 !important; font-size: 13pt; }
            .pledge-card section { margin: 0 0 3mm !important; }
            .pledge-card section h3 { margin: 0 0 1.5mm !important; font-size: 10pt; }
            .rule-list { padding-right: 5mm; }
            .rule-list li { padding: .5mm 0; font-size: 8pt; line-height: 1.3; }
            #pledgeForm .row { --bs-gutter-x: 3mm; --bs-gutter-y: 1mm; }
            #pledgeForm .form-label { margin-bottom: .5mm; color: #526459; font-size: 8pt; font-weight: 700; }
            #pledgeForm .form-control { min-height: 0; height: 8mm; padding: 1mm 2mm; border: 1px solid #cbd8ce; border-radius: 1.5mm; color: #17251c; background: #fff; font-size: 9pt; }
            #pledgeForm > p { margin: 3mm 0 2mm !important; font-size: 9pt; }
            #pledgeForm .form-check { margin: 0 0 2mm !important; font-size: 8pt; }
            #pledgeForm .form-check-input { border-color: #829589; }
            #pledgeForm > div.mb-4 { margin: 0 !important; }
            #pledgeForm > div.mb-4 .form-label { margin-bottom: 1mm; font-size: 9pt; }
            #signatureCanvas { display: block; width: 100%; height: auto !important; max-height: 32mm; border: 1px solid #aebfb2; border-radius: 2mm; background: #fff !important; }
            #pledgeForm, #pledgeForm section, #signatureCanvas { break-inside: avoid; page-break-inside: avoid; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        }
    </style>
</head>
<body>
    <header class="pledge-header py-4 mb-5">
        <div class="container text-center">
            <img class="brand-logo mb-3" src="./imges/images (2).jpg" alt="شعار الجمعية">
            <h1 class="h2 mb-1">الجمعية الوطنية اللآلئ الزكية</h1>
            <p class="mb-1">المكتب الولائي بالجلفة · النادي العلمي يزيد</p>
            <p class="mb-0">لتعليم القرآن</p>
        </div>
    </header>

    <main class="container pb-5">
        <div class="card pledge-card mb-4">
            <div class="card-body p-4 p-md-5">
                <header class="print-brand">
                    <img src="./imges/images (2).jpg" alt="">
                    <div>
                        <h1>الجمعية الوطنية اللآلئ الزكية</h1>
                        <p>المكتب الولائي بالجلفة · النادي العلمي يزيد · لتعليم القرآن</p>
                    </div>
                    <span>استمارة تعهّد</span>
                </header>
                <h2 class="section-title text-center mb-4"><i class="fas fa-file-signature me-2" aria-hidden="true"></i>استمارة تعهد</h2>

                <section class="mb-5">
                    <h3 class="h4 section-title">النظام الداخلي للمدرسة القرآنية</h3>
                    <ol class="rule-list mb-0">
                        <li>تقوم العلاقة داخل المدرسة القرآنية على أسس من الأدب الإسلامي الرفيع، ومكارم الأخلاق والسلوك الحسن مع الجميع داخل المدرسة وخارجها.</li>
                        <li>يُعدّ الطالب أو الطفل مسجلًا رسميًا بعد إيداع جميع الوثائق وأداء حقوق التسجيل لدى إدارة المدرسة القرآنية.</li>
                        <li>يلتزم الطالب بالآداب الإسلامية في المظهر والملبس.</li>
                        <li>يلتزم الطالب بالحضور والانصراف حسب المواعيد المحددة.</li>
                        <li>يلتزم الطالب بحفظ المقدار المحدد يوميًا، وتسميعه للمعلم ومراجعته.</li>
                        <li>تتم متابعة حضور الطالب ومواظبته بصفة دائمة.</li>
                        <li>في حالة الغياب غير المبرر أو السلوك غير المقبول، توجّه للتلميذ ملاحظة مكتوبة تُحفظ في ملفه ويُبلّغ بها ولي أمره.</li>
                        <li>لا يقبل المعلم تلميذًا تغيب عن الحصة السابقة إلا بعد تقديم التبرير.</li>
                        <li>يُشطب الطالب من قوائم المدرسة القرآنية عند تكرار الغياب خمس مرات في الشهر.</li>
                        <li>يلتزم الطالب بالمحافظة على مرافق المدرسة القرآنية وتجهيزاتها.</li>
                        <li>يلتزم ولي الطالب بإخبار إدارة المدرسة بكل تغيير يطرأ على عنوانه أو أرقام هواتفه.</li>
                        <li>يشارك الطالب، بترخيص من وليه، في النشاطات التكميلية المبرمجة.</li>
                    </ol>
                </section>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?= escapePledgeValue($error) ?></div>
                <?php endif; ?>
                <?php if ($success !== ''): ?>
                    <div class="alert alert-success" role="status"><?= escapePledgeValue($success) ?></div>
                <?php endif; ?>

                <form id="pledgeForm" action="./pledge.php?account=<?= escapePledgeValue($account) ?>" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                    <input type="hidden" name="account" value="<?= escapePledgeValue($account) ?>">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="guardianName" class="form-label">أنا الممضي أسفله السيد/السيدة</label>
                            <input class="form-control" id="guardianName" name="guardian_name" maxlength="255" value="<?= escapePledgeValue($guardianName) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="studentName" class="form-label">اسم <?= escapePledgeValue($personLabel) ?></label>
                            <input class="form-control" id="studentName" name="student_name" maxlength="255" value="<?= escapePledgeValue($studentName) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="relationship" class="form-label">درجة القرابة</label>
                            <input class="form-control" id="relationship" name="relationship" maxlength="120" placeholder="مثال: الأب، الأم، الجد" value="<?= escapePledgeValue($relationship) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="pledgeDate" class="form-label">التاريخ</label>
                            <input class="form-control" type="date" id="pledgeDate" name="pledge_date" value="<?= escapePledgeValue($pledgeDate) ?>" required>
                        </div>
                    </div>

                    <p class="mt-4">أتعهد بمتابعة <?= escapePledgeValue($personLabel) ?> والعمل على احترامه للنظام الداخلي للمدرسة القرآنية.</p>

                    <div class="form-check mb-4">
                        <input class="form-check-input" type="checkbox" id="acceptedRules" name="accepted_rules" value="yes" <?= $acceptedRules ? 'checked' : '' ?> required>
                        <label class="form-check-label" for="acceptedRules">أقرّ بقراءة النظام الداخلي وأتعهد بالالتزام به.</label>
                    </div>

                    <div class="mb-4">
                        <label for="signatureCanvas" class="form-label section-title">إمضاء <?= escapePledgeValue($guardianLabel) ?> إلكترونيًا</label>
                        <p class="form-text no-print">ارسم الإمضاء داخل المربع باستخدام الماوس أو شاشة اللمس.</p>
                        <canvas class="signature-pad" id="signatureCanvas" width="700" height="180" tabindex="0" aria-label="مساحة رسم إمضاء ولي الأمر"></canvas>
                        <input type="hidden" id="signatureData" name="signature_png" value="<?= escapePledgeValue($signatureValue) ?>">
                        <div id="signatureFeedback" class="invalid-feedback">يرجى إضافة الإمضاء قبل الحفظ.</div>
                        <button class="btn btn-outline-secondary btn-sm mt-2 no-print" id="clearSignature" type="button">مسح الإمضاء</button>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between gap-2 no-print">
                        <a class="btn btn-outline-secondary" href="<?= escapePledgeValue($dashboardPage) ?>"><i class="fas fa-arrow-right me-1" aria-hidden="true"></i>العودة إلى الحساب</a>
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-success" type="button" onclick="window.print()"><i class="fas fa-print me-1" aria-hidden="true"></i>طباعة / حفظ PDF (صفحة واحدة)</button>
                            <button class="btn btn-success save-button" type="submit"><i class="fas fa-floppy-disk me-1" aria-hidden="true"></i>حفظ التعهد</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <script>
        const canvas = document.getElementById('signatureCanvas');
        const context = canvas.getContext('2d');
        const signatureInput = document.getElementById('signatureData');
        const feedback = document.getElementById('signatureFeedback');
        let isDrawing = false;
        let hasSignature = signatureInput.value !== '';

        context.lineWidth = 3;
        context.lineCap = 'round';
        context.strokeStyle = '#174b36';
        context.fillStyle = '#174b36';

        if (hasSignature) {
            const savedSignature = new Image();
            savedSignature.onload = () => context.drawImage(savedSignature, 0, 0, canvas.width, canvas.height);
            savedSignature.src = signatureInput.value;
        }

        function canvasPosition(event) {
            const bounds = canvas.getBoundingClientRect();
            return {
                x: (event.clientX - bounds.left) * canvas.width / bounds.width,
                y: (event.clientY - bounds.top) * canvas.height / bounds.height
            };
        }

        function saveSignature() {
            signatureInput.value = canvas.toDataURL('image/png');
            hasSignature = true;
            canvas.classList.remove('is-invalid');
            feedback.classList.remove('d-block');
        }

        canvas.addEventListener('pointerdown', (event) => {
            isDrawing = true;
            canvas.setPointerCapture(event.pointerId);
            const position = canvasPosition(event);
            context.beginPath();
            context.arc(position.x, position.y, context.lineWidth / 2, 0, Math.PI * 2);
            context.fill();
            context.beginPath();
            context.moveTo(position.x, position.y);
        });

        canvas.addEventListener('pointermove', (event) => {
            if (!isDrawing) return;
            const position = canvasPosition(event);
            context.lineTo(position.x, position.y);
            context.stroke();
        });

        canvas.addEventListener('pointerup', () => {
            if (!isDrawing) return;
            isDrawing = false;
            saveSignature();
        });

        canvas.addEventListener('pointercancel', () => {
            isDrawing = false;
            if (hasSignature) saveSignature();
        });

        document.getElementById('clearSignature').addEventListener('click', () => {
            context.clearRect(0, 0, canvas.width, canvas.height);
            signatureInput.value = '';
            hasSignature = false;
            canvas.classList.remove('is-invalid');
            feedback.classList.remove('d-block');
        });

        document.getElementById('pledgeForm').addEventListener('submit', (event) => {
            if (hasSignature) return;
            event.preventDefault();
            canvas.classList.add('is-invalid');
            feedback.classList.add('d-block');
            canvas.focus();
        });
    </script>
</body>
</html>
