<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';
startStudentSession();

if (!isset($_SESSION['child_id']) || !is_int($_SESSION['child_id'])) {
    header('Location: ./child-login.php');
    exit;
}

if (!isset($_SESSION['child_csrf_token']) || !is_string($_SESSION['child_csrf_token'])) {
    $_SESSION['child_csrf_token'] = bin2hex(random_bytes(32));
}

$childName = is_string($_SESSION['child_name'] ?? null) ? $_SESSION['child_name'] : '';
$childEmail = is_string($_SESSION['child_email'] ?? null) ? $_SESSION['child_email'] : '';
$csrfToken = htmlspecialchars($_SESSION['child_csrf_token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$dashboardNotice = $_SESSION['child_dashboard_notice'] ?? '';
unset($_SESSION['child_dashboard_notice']);

try {
    $pdo = registrationDatabase();
    $statement = $pdo->prepare(
        'SELECT guardian_name, email, phone, address, child_name, birth_date, wilaya, gender,
                father_name, mother_name, child_health, medical_conditions, parents_status,
                emergency_contacts, child_photo_path, birth_certificate_path,
                guardian_signature, created_at
         FROM child_details
         WHERE id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => $_SESSION['child_id']]);
    $child = $statement->fetch();
    $academicResults = [];
    if ($child) {
        $resultStatement = $pdo->prepare(
            'SELECT subject, evaluation, notes, term, school_year, created_at
             FROM academic_results
             WHERE child_detail_id = :id
             ORDER BY school_year DESC, term DESC, created_at DESC'
        );
        $resultStatement->execute(['id' => $_SESSION['child_id']]);
        $academicResults = $resultStatement->fetchAll();
    }
} catch (PDOException $exception) {
    error_log('Child dashboard database error: ' . $exception->getMessage());
    http_response_code(500);
    exit('تعذر تحميل لوحة حساب الطفل. تحقق من قاعدة البيانات.');
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    exit('إعدادات قاعدة البيانات غير مكتملة على الخادم.');
}

if (!$child) {
    $_SESSION = [];
    session_destroy();
    header('Location: ./child-login.php');
    exit;
}

$wilayaNames = [
    '01' => 'أدرار', '02' => 'الشلف', '03' => 'الأغواط', '04' => 'أم البواقي',
    '05' => 'باتنة', '06' => 'بجاية', '07' => 'بسكرة', '08' => 'بشار',
    '09' => 'البليدة', '10' => 'البويرة', '11' => 'تمنراست', '12' => 'تبسة',
    '13' => 'تلمسان', '14' => 'تيارت', '15' => 'تيزي وزو', '16' => 'الجزائر',
    '17' => 'الجلفة', '18' => 'جيجل', '19' => 'سطيف', '20' => 'سعيدة',
    '21' => 'سكيكدة', '22' => 'سيدي بلعباس', '23' => 'عنابة', '24' => 'قالمة',
    '25' => 'قسنطينة', '26' => 'المدية', '27' => 'مستغانم', '28' => 'المسيلة',
    '29' => 'معسكر', '30' => 'ورقلة', '31' => 'وهران', '32' => 'البيض',
    '33' => 'إليزي', '34' => 'برج بوعريريج', '35' => 'بومرداس', '36' => 'الطارف',
    '37' => 'تندوف', '38' => 'تيسمسيلت', '39' => 'الوادي', '40' => 'خنشلة',
    '41' => 'سوق أهراس', '42' => 'تيبازة', '43' => 'ميلة', '44' => 'عين الدفلى',
    '45' => 'النعامة', '46' => 'عين تموشنت', '47' => 'غرداية', '48' => 'غليزان',
    '49' => 'تيميمون', '50' => 'برج باجي مختار', '51' => 'أولاد جلال',
    '52' => 'بني عباس', '53' => 'عين صالح', '54' => 'عين قزام', '55' => 'تقرت',
    '56' => 'جانت', '57' => 'المغير', '58' => 'المنيعة',
];
$healthNames = ['good' => 'جيدة', 'average' => 'متوسطة', 'needs_attention' => 'تحتاج إلى متابعة'];
$familyNames = ['together' => 'يعيشان معا', 'separated' => 'منفصلان'];
$evaluationNames = [
    'excellent' => 'ممتاز',
    'very_good' => 'جيد جدًا',
    'good' => 'جيد',
    'average' => 'متوسط',
    'needs_follow_up' => 'يحتاج إلى متابعة',
];
$termNames = ['first' => 'الفصل الأول', 'second' => 'الفصل الثاني', 'third' => 'الفصل الثالث'];
$genderName = $child['gender'] === 'male' ? 'ذكر' : 'أنثى';

$signatureBytes = $child['guardian_signature'];
if (is_resource($signatureBytes)) {
    $signatureBytes = stream_get_contents($signatureBytes);
}
$signatureSource = is_string($signatureBytes) && $signatureBytes !== ''
    ? 'data:image/png;base64,' . base64_encode($signatureBytes)
    : '';
$hasChildPhoto = is_string($child['child_photo_path']) &&
    preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/i', $child['child_photo_path']) === 1;
$hasBirthCertificate = is_string($child['birth_certificate_path']) &&
    preg_match('/\A[a-f0-9]{32}\.(pdf|jpg|png)\z/i', $child['birth_certificate_path']) === 1;

function escapeChildValue($value): string
{
    return htmlspecialchars((string) ($value ?? 'غير محدد'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function escapeChildPrintValue($value, int $limit = 70): string
{
    $text = trim((string) ($value ?? 'غير محدد'));
    $characterCount = preg_match_all('/./us', $text, $characters);
    if ($characterCount !== false && $characterCount > $limit) {
        $text = implode('', array_slice($characters[0], 0, $limit)) . '…';
    }

    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function escapeChildInput($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>حساب الطفل</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&display=swap">
    <style>
        :root { color-scheme: light; }
        body {
            min-height: 100vh;
            display: grid;
            place-items: start center;
            padding: clamp(1rem, 3vw, 2.5rem);
            overflow-x: hidden;
            color: #203b30;
            background:
                radial-gradient(ellipse at 8% 12%, #f7d98580 0, transparent 26rem),
                radial-gradient(ellipse at 92% 78%, #a9d8bd80 0, transparent 30rem),
                linear-gradient(135deg, #edf5ef, #f8f6ec 55%, #e8f2ed);
            font-family: "Amiri", serif;
        }
        .account-card {
            width: min(100%, 1120px);
            min-width: 0;
            position: relative;
            overflow: hidden;
            border: 1px solid #ffffffc9;
            border-radius: 2rem;
            background: rgba(255, 255, 255, .88);
            box-shadow: 0 2rem 5rem #174b3626, 0 .4rem 1rem #174b3610;
            backdrop-filter: blur(12px);
        }
        .dashboard-hero {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            padding: clamp(2rem, 5vw, 3.5rem) 1.25rem;
            border: 1px solid #ffffff35;
            border-radius: 1.6rem;
            color: #fff;
            background: linear-gradient(135deg, #103d2c, #176342 58%, #278058);
            box-shadow: 0 1.2rem 2.5rem #123f2c38, inset 0 1px #ffffff40;
        }
        .dashboard-hero::before,
        .dashboard-hero::after {
            position: absolute;
            z-index: -1;
            content: "";
            border: 1px solid #ffffff20;
            border-radius: 50%;
            pointer-events: none;
        }
        .dashboard-hero::before { width: 20rem; height: 20rem; top: -12rem; right: -3rem; box-shadow: 0 0 0 2rem #ffffff08, 0 0 0 4rem #ffffff06; }
        .dashboard-hero::after { width: 13rem; height: 13rem; bottom: -10rem; left: 8%; box-shadow: 0 0 0 1.5rem #ffffff08; }
        .hero-badge {
            display: inline-block;
            padding: .3rem 1rem;
            margin-bottom: 1rem;
            border: 1px solid #ffffff45;
            border-radius: 999px;
            color: #fff4c6;
            background: #ffffff12;
            box-shadow: inset 0 1px #ffffff35;
        }
        .brand-logo {
            width: 92px;
            height: 92px;
            object-fit: contain;
            border: 4px solid #fff;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 0 0 4px #d5b95c, 0 1rem 1.8rem #09291955;
            transition: transform .35s ease;
        }
        .brand-logo:hover { transform: translateY(-4px) rotate(-5deg); }
        .page-title { color: #fff; font-weight: 700; text-shadow: 0 3px 12px #09291955; }
        .dashboard-hero .lead { color: #fff; font-size: 1.35rem; }
        .dashboard-hero .text-secondary { color: #d7ecdf !important; }
        .dashboard-hero p { overflow-wrap: anywhere; }
        .submit-button { border: 1px solid #ffffff4d; background: #ffffff16; font-weight: 700; box-shadow: inset 0 1px #ffffff40, 0 .5rem 1rem #09291925; }
        .submit-button:hover { border-color: #fff; background: #ffffff2b; transform: translateY(-2px); }
        .dashboard-toolbar { display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; }
        .dashboard-actions .btn { border-radius: .9rem; font-weight: 700; box-shadow: 0 .4rem 1rem #174b3610; transition: transform .2s ease, box-shadow .2s ease; }
        .dashboard-actions .btn:hover { transform: translateY(-3px); box-shadow: 0 .7rem 1.2rem #174b3620; }
        .dashboard-card {
            position: relative;
            height: 100%;
            border: 1px solid #e7eee6;
            border-radius: 1.35rem;
            background: linear-gradient(145deg, #fff, #fbfdf9);
            box-shadow: 0 .8rem 1.5rem #174b3610, 0 .2rem .4rem #174b3608, inset 0 1px #fff;
            transition: transform .25s ease, box-shadow .25s ease;
        }
        .dashboard-card:hover { transform: translateY(-6px) rotateX(1deg); box-shadow: 0 1.2rem 2rem #174b361b, 0 .3rem .6rem #174b360b; }
        .dashboard-card h2 { padding-bottom: .8rem; border-bottom: 1px solid #e7eee6; color: #174b36; font-weight: 700; }
        .dashboard-card p { line-height: 1.9; overflow-wrap: anywhere; }
        .detail-label { display: inline-block; min-width: 130px; color: #60756a; font-weight: 700; }
        .child-photo { width: min(180px, 100%); aspect-ratio: 1; height: auto; object-fit: cover; border: 5px solid #fff; border-radius: 1.25rem; box-shadow: 0 0 0 2px #d5bd79, 0 .8rem 1.5rem #174b3624; }
        .signature-image { max-width: 100%; max-height: 180px; border: 1px solid #e0e6dd; border-radius: .9rem; background: #fff; box-shadow: 0 .5rem 1rem #174b360c; }
        .edit-panel { overflow: hidden; border: 1px solid #e5ece4; border-radius: 1.25rem; background: #fff; box-shadow: 0 .8rem 1.6rem #174b3614; }
        .edit-panel summary { display: flex; align-items: center; justify-content: space-between; cursor: pointer; padding: 1.25rem 1.5rem; color: #174b36; font-weight: 700; list-style: none; }
        .edit-panel summary::-webkit-details-marker { display: none; }
        .edit-panel summary::after { content: "+"; display: grid; width: 2rem; height: 2rem; place-items: center; border-radius: 50%; color: #174b36; background: #eaf3ec; font: 700 1.3rem sans-serif; }
        .edit-panel[open] summary { border-bottom: 1px solid #e8ebdf; }
        .edit-panel[open] summary::after { content: "−"; }
        .form-control, .form-select { border-color: #dce7dc; border-radius: .75rem; }
        .form-control:focus, .form-select:focus { border-color: #4b9b70; box-shadow: 0 0 0 .2rem #4b9b7025; }
        .table { --bs-table-bg: transparent; }
        .table thead th { color: #174b36; background: #edf5ef; white-space: nowrap; }
        .alert { border: 1px solid #cce5d2; border-radius: 1rem; box-shadow: 0 .5rem 1rem #174b360c; }
        .print-only { display: none; }
        .print-sheet { display: none; color: #17251c; }
        .print-brand { display: flex; align-items: center; gap: 5mm; padding-bottom: 4mm; border-bottom: 1.2mm solid #174b36; }
        .print-brand img { width: 19mm; height: 19mm; object-fit: contain; }
        .print-brand h1 { margin: 0; color: #174b36; font-size: 17pt; font-weight: 700; }
        .print-brand p { margin: 1mm 0 0; color: #526459; font-size: 9pt; }
        .print-chip { margin-inline-start: auto; padding: 2mm 3mm; border: 1px solid #bed3c2; border-radius: 999px; color: #174b36; font-size: 8pt; white-space: nowrap; }
        .print-columns { display: grid; grid-template-columns: 1fr 1fr; gap: 4mm; margin-top: 4mm; }
        .print-panel { min-width: 0; padding: 3.5mm; border: 1px solid #d5e0d6; border-radius: 3mm; }
        .print-panel h2 { margin: 0 0 2.5mm; padding-bottom: 2mm; border-bottom: 1px solid #e3ebe2; color: #174b36; font-size: 11pt; font-weight: 700; }
        .print-fields { display: grid; grid-template-columns: 1fr 1fr; gap: 2mm 4mm; }
        .print-field { min-width: 0; line-height: 1.35; }
        .print-field strong { display: block; color: #637368; font-size: 7.5pt; font-weight: 700; }
        .print-field span { display: block; overflow-wrap: anywhere; font-size: 9pt; }
        .print-wide { grid-column: 1 / -1; }
        .print-child-head { display: flex; align-items: flex-start; gap: 3mm; }
        .print-child-head .print-fields { flex: 1; }
        .print-photo { width: 23mm; height: 27mm; flex: none; object-fit: cover; border: 1px solid #d5bd79; border-radius: 2mm; }
        .print-signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 8mm; margin-top: 4mm; }
        .print-signature-box { min-height: 23mm; padding-top: 2mm; border-top: 1px solid #85948a; text-align: center; font-size: 8pt; }
        .print-signature-box img { display: block; width: 40mm; height: 15mm; object-fit: contain; margin: 0 auto 1mm; }
        .print-footnote { margin: 3mm 0 0; color: #68776c; font-size: 7pt; text-align: center; }
        @media (max-width: 767.98px) {
            .account-card { padding: 1.25rem !important; }
            .dashboard-card { transform: none; }
            .dashboard-card:hover { transform: translateY(-3px); }
        }
        @media (max-width: 575.98px) {
            body { padding: .75rem; }
            .account-card { padding: .85rem !important; border-radius: 1.15rem; }
            .dashboard-hero { border-radius: 1.1rem; }
            .dashboard-hero { padding: 1.5rem .75rem; }
            .brand-logo { width: 76px; height: 76px; }
            .page-title { font-size: 1.5rem; }
            .dashboard-hero .lead { font-size: 1.15rem; }
            .hero-badge { max-width: 100%; padding-inline: .75rem; }
            .dashboard-actions .btn { flex: 1 1 100%; margin: 0 !important; }
            .detail-label { min-width: 0; margin-inline-end: .35rem; }
            .dashboard-card { padding: 1rem !important; border-radius: 1rem; }
            .edit-panel summary { gap: .75rem; padding: 1rem; }
            .edit-panel .card-body { padding: 1rem !important; }
            .edit-panel form .d-flex { flex-wrap: wrap; }
            .edit-panel form .d-flex .btn { flex: 1 1 100%; }
            .dashboard-card h2 { font-size: 1.2rem; }
            .table { font-size: .9rem; }
        }
        @media (max-width: 360px) {
            body { padding: .5rem; }
            .account-card { padding: .65rem !important; }
            .dashboard-card { padding: .85rem !important; }
            .hero-badge { font-size: .9rem; }
        }
        @media (max-width: 767.98px) and (orientation: landscape) {
            .dashboard-hero { padding-block: 1.25rem; }
            .brand-logo { width: 68px; height: 68px; }
        }
        @media (hover: none) {
            .dashboard-card:hover, .dashboard-actions .btn:hover { transform: none; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; animation-duration: .01ms !important; }
        }
        @media print {
            @page { size: A4 portrait; margin: 7mm; }
            html, body { width: 100% !important; height: 283mm !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; background: #fff !important; }
            body { display: block !important; }
            main.account-card { display: block !important; width: 100% !important; height: 283mm !important; margin: 0 !important; padding: 0 !important; border: 0 !important; border-radius: 0 !important; box-shadow: none !important; }
            main.account-card > :not(.print-sheet) { display: none !important; }
            .print-sheet { display: block !important; width: 100%; height: 283mm; max-height: 283mm; overflow: hidden; box-sizing: border-box; break-after: avoid-page; page-break-after: avoid; }
            .print-columns, .print-signatures, .print-panel { break-inside: avoid; }
            .print-sheet, .print-sheet * { transform: none !important; animation: none !important; box-shadow: none !important; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        }
    </style>
</head>
<body>
    <main class="account-card p-4 p-md-5">
        <header class="dashboard-hero text-center">
        <img class="brand-logo mb-3" src="./imges/images (2).jpg" alt="شعار الجمعية">
        <div><span class="hero-badge">رحلتك نحو التعلّم والتميّز</span></div>
        <h1 class="page-title h2 mb-2">حساب الطفل</h1>
        <p class="lead mb-1">مرحبًا، <?= escapeChildValue($childName) ?></p>
        <p class="text-secondary mb-4"><?= escapeChildValue($childEmail) ?></p>
        <form id="childLogoutForm" class="no-print" action="./logut.php" method="post">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="account" value="child">
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
            <button class="btn btn-primary submit-button px-4" type="submit">تسجيل الخروج</button>
        </form>
        </header>
        <article class="print-sheet" aria-label="استمارة معلومات الطفل للطباعة">
            <header class="print-brand">
                <img src="./imges/images (2).jpg" alt="">
                <div>
                    <h1>استمارة معلومات الطفل</h1>
                    <p>الجمعية الوطنية اللآلئ الزكية · المكتب الولائي بالجلفة</p>
                </div>
                <span class="print-chip">بيانات التسجيل</span>
            </header>
            <div class="print-columns">
                <section class="print-panel">
                    <h2>معلومات ولي الأمر</h2>
                    <div class="print-fields">
                        <div class="print-field"><strong>الاسم الكامل</strong><span><?= escapeChildPrintValue($child['guardian_name']) ?></span></div>
                        <div class="print-field"><strong>رقم الهاتف</strong><span><?= escapeChildPrintValue($child['phone'], 25) ?></span></div>
                        <div class="print-field print-wide"><strong>البريد الإلكتروني</strong><span><?= escapeChildPrintValue($child['email'], 55) ?></span></div>
                        <div class="print-field print-wide"><strong>العنوان</strong><span><?= escapeChildPrintValue($child['address'], 75) ?></span></div>
                    </div>
                </section>
                <section class="print-panel">
                    <h2>معلومات الطفل</h2>
                    <div class="print-child-head">
                        <?php if ($hasChildPhoto): ?>
                            <img class="print-photo" src="./registration-file.php?kind=child-photo" alt="صورة الطفل">
                        <?php endif; ?>
                        <div class="print-fields">
                            <div class="print-field print-wide"><strong>الاسم الكامل</strong><span><?= escapeChildPrintValue($child['child_name']) ?></span></div>
                            <div class="print-field"><strong>تاريخ الميلاد</strong><span><?= escapeChildPrintValue($child['birth_date']) ?></span></div>
                            <div class="print-field"><strong>ولاية الميلاد</strong><span><?= escapeChildPrintValue($wilayaNames[$child['wilaya']] ?? null) ?></span></div>
                            <div class="print-field"><strong>الجنس</strong><span><?= escapeChildPrintValue($genderName) ?></span></div>
                            <div class="print-field"><strong>الحالة الصحية</strong><span><?= escapeChildPrintValue($healthNames[$child['child_health'] ?? ''] ?? null) ?></span></div>
                            <div class="print-field"><strong>اسم الأب</strong><span><?= escapeChildPrintValue($child['father_name']) ?></span></div>
                            <div class="print-field"><strong>اسم الأم</strong><span><?= escapeChildPrintValue($child['mother_name']) ?></span></div>
                        </div>
                    </div>
                </section>
                <section class="print-panel print-wide">
                    <h2>معلومات صحية وإضافية</h2>
                    <div class="print-fields">
                        <div class="print-field"><strong>الحالة العائلية</strong><span><?= escapeChildPrintValue($familyNames[$child['parents_status'] ?? ''] ?? null) ?></span></div>
                        <div class="print-field"><strong>تاريخ التسجيل</strong><span><?= escapeChildPrintValue($child['created_at']) ?></span></div>
                        <div class="print-field"><strong>شهادة الميلاد</strong><span><?= $hasBirthCertificate ? 'مرفقة' : 'غير مرفقة' ?></span></div>
                        <div class="print-field print-wide"><strong>الحالة المرضية</strong><span><?= escapeChildPrintValue($child['medical_conditions'], 130) ?></span></div>
                        <div class="print-field print-wide"><strong>جهات اتصال الطوارئ</strong><span><?= escapeChildPrintValue($child['emergency_contacts'], 100) ?></span></div>
                    </div>
                </section>
            </div>
            <div class="print-signatures">
                <div class="print-signature-box">
                    <?php if ($signatureSource !== ''): ?>
                        <img src="<?= escapeChildValue($signatureSource) ?>" alt="توقيع ولي الأمر">
                    <?php endif; ?>
                    توقيع ولي الأمر
                </div>
                <div class="print-signature-box">ختم الإدارة</div>
            </div>
            <p class="print-footnote">تم استخراج هذه الاستمارة من حساب الطفل.</p>
        </article>
        <div class="dashboard-actions dashboard-toolbar mt-4">
            <button class="btn btn-outline-success px-4 py-2 me-2" type="button" onclick="window.print()">طباعة أو حفظ PDF (صفحة واحدة)</button>
            <button class="btn btn-outline-primary px-4 py-2" type="button" onclick="document.getElementById('editChildInfo').open = !document.getElementById('editChildInfo').open">تعديل المعلومات</button>
            <a class="btn btn-success ms-2" href="./pledge.php?account=child">استمارة التعهد والنظام الداخلي</a>
        </div>
        <?php if (is_string($dashboardNotice) && $dashboardNotice !== ''): ?>
            <div class="alert alert-info no-print mt-4" role="status"><?= escapeChildValue($dashboardNotice) ?></div>
        <?php endif; ?>
        <details id="editChildInfo" class="card edit-panel dashboard-actions mt-4">
            <summary>تصحيح معلومات الطفل وولي الأمر</summary>
            <form class="card-body p-4" action="./child-update.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="editGuardianName">اسم ولي الأمر</label><input class="form-control" id="editGuardianName" name="guardian_name" maxlength="255" value="<?= escapeChildInput($child['guardian_name']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="editEmail">البريد الإلكتروني</label><input class="form-control" type="email" id="editEmail" name="email" maxlength="254" value="<?= escapeChildInput($child['email']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="editPhone">الهاتف</label><input class="form-control" id="editPhone" name="phone" maxlength="50" value="<?= escapeChildInput($child['phone']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="editAddress">العنوان</label><input class="form-control" id="editAddress" name="address" maxlength="500" value="<?= escapeChildInput($child['address']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="editChildName">اسم الطفل</label><input class="form-control" id="editChildName" name="child_name" maxlength="255" value="<?= escapeChildInput($child['child_name']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="editBirthDate">تاريخ الميلاد</label><input class="form-control" type="date" id="editBirthDate" name="birth_date" value="<?= escapeChildInput($child['birth_date']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="editWilaya">ولاية الميلاد</label><select class="form-select" id="editWilaya" name="wilaya" required><?php foreach ($wilayaNames as $code => $name): ?><option value="<?= escapeChildInput($code) ?>"<?= $child['wilaya'] === $code ? ' selected' : '' ?>><?= escapeChildValue($name) ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-6"><label class="form-label" for="editGender">الجنس</label><select class="form-select" id="editGender" name="gender" required><option value="male"<?= $child['gender'] === 'male' ? ' selected' : '' ?>>ذكر</option><option value="female"<?= $child['gender'] === 'female' ? ' selected' : '' ?>>أنثى</option></select></div>
                    <div class="col-md-6"><label class="form-label" for="editFatherName">اسم الأب</label><input class="form-control" id="editFatherName" name="father_name" maxlength="255" value="<?= escapeChildInput($child['father_name']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="editMotherName">اسم الأم</label><input class="form-control" id="editMotherName" name="mother_name" maxlength="255" value="<?= escapeChildInput($child['mother_name']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="editHealth">الحالة الصحية</label><select class="form-select" id="editHealth" name="child_health"><option value="">غير محددة</option><option value="good"<?= $child['child_health'] === 'good' ? ' selected' : '' ?>>جيدة</option><option value="average"<?= $child['child_health'] === 'average' ? ' selected' : '' ?>>متوسطة</option><option value="needs_attention"<?= $child['child_health'] === 'needs_attention' ? ' selected' : '' ?>>تحتاج إلى متابعة</option></select></div>
                    <div class="col-md-6"><label class="form-label" for="editParentsStatus">الحالة العائلية للوالدين</label><select class="form-select" id="editParentsStatus" name="parents_status"><option value="">غير محددة</option><option value="together"<?= $child['parents_status'] === 'together' ? ' selected' : '' ?>>يعيشان معًا</option><option value="separated"<?= $child['parents_status'] === 'separated' ? ' selected' : '' ?>>منفصلان</option></select></div>
                    <div class="col-12"><label class="form-label" for="editMedicalConditions">الحالة المرضية</label><textarea class="form-control" id="editMedicalConditions" name="medical_conditions" rows="3"><?= escapeChildInput($child['medical_conditions']) ?></textarea></div>
                    <div class="col-12"><label class="form-label" for="editEmergencyContacts">جهات اتصال الطوارئ</label><textarea class="form-control" id="editEmergencyContacts" name="emergency_contacts" rows="3"><?= escapeChildInput($child['emergency_contacts']) ?></textarea></div>
                </div>
                <div class="d-flex gap-2 mt-4"><button class="btn btn-success" type="submit">حفظ التعديلات</button><button class="btn btn-outline-secondary" type="button" onclick="document.getElementById('editChildInfo').open = false">إلغاء</button></div>
            </form>
        </details>
        <h1 class="print-only h3 text-center mt-4">معلومات الطفل وولي الأمر</h1>
        <div class="row g-4 mt-3 text-start">
            <section class="col-lg-6">
                <div class="dashboard-card p-4 h-100">
                    <h2 class="h4 mb-4">معلومات ولي الأمر</h2>
                    <p><span class="detail-label">الاسم:</span> <?= escapeChildValue($child['guardian_name']) ?></p>
                    <p><span class="detail-label">البريد الإلكتروني:</span> <?= escapeChildValue($child['email']) ?></p>
                    <p><span class="detail-label">الهاتف:</span> <?= escapeChildValue($child['phone']) ?></p>
                    <p class="mb-0"><span class="detail-label">العنوان:</span> <?= escapeChildValue($child['address']) ?></p>
                </div>
            </section>
            <section class="col-lg-6">
                <div class="dashboard-card p-4 h-100">
                    <h2 class="h4 mb-4">معلومات الطفل</h2>
                    <?php if ($hasChildPhoto): ?>
                        <img class="child-photo mb-4" src="./registration-file.php?kind=child-photo" alt="صورة الطفل">
                    <?php endif; ?>
                    <p><span class="detail-label">الاسم:</span> <?= escapeChildValue($child['child_name']) ?></p>
                    <p><span class="detail-label">تاريخ الميلاد:</span> <?= escapeChildValue($child['birth_date']) ?></p>
                    <p><span class="detail-label">ولاية الميلاد:</span> <?= escapeChildValue($wilayaNames[$child['wilaya']] ?? null) ?></p>
                    <p><span class="detail-label">الجنس:</span> <?= escapeChildValue($genderName) ?></p>
                    <p><span class="detail-label">اسم الأب:</span> <?= escapeChildValue($child['father_name']) ?></p>
                    <p><span class="detail-label">اسم الأم:</span> <?= escapeChildValue($child['mother_name']) ?></p>
                    <?php if ($hasBirthCertificate): ?>
                        <a class="text-success fw-bold" href="./registration-file.php?kind=child-certificate" target="_blank" rel="noopener">عرض شهادة الميلاد</a>
                    <?php endif; ?>
                </div>
            </section>
            <section class="col-12">
                <div class="dashboard-card p-4">
                    <h2 class="h4 mb-4">معلومات إضافية</h2>
                    <p><span class="detail-label">الحالة الصحية:</span> <?= escapeChildValue($healthNames[$child['child_health'] ?? ''] ?? null) ?></p>
                    <p><span class="detail-label">الحالة العائلية:</span> <?= escapeChildValue($familyNames[$child['parents_status'] ?? ''] ?? null) ?></p>
                    <p><span class="detail-label">الحالة المرضية:</span><br><?= nl2br(escapeChildValue($child['medical_conditions'])) ?></p>
                    <p><span class="detail-label">جهات اتصال الطوارئ:</span><br><?= nl2br(escapeChildValue($child['emergency_contacts'])) ?></p>
                    <p><span class="detail-label">تاريخ التسجيل:</span> <?= escapeChildValue($child['created_at']) ?></p>
                    <?php if ($signatureSource !== ''): ?>
                        <span class="detail-label d-block mb-2">التوقيع الإلكتروني لولي الأمر:</span>
                        <img class="signature-image p-2" src="<?= escapeChildValue($signatureSource) ?>" alt="التوقيع الإلكتروني لولي الأمر">
                    <?php endif; ?>
                </div>
            </section>
            <section class="col-12">
                <div class="dashboard-card p-4">
                    <h2 class="h4 mb-4">النتائج الدراسية</h2>
                    <?php if (!$academicResults): ?>
                        <p class="text-secondary mb-0">لا توجد نتائج دراسية مسجلة حاليًا.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>المادة</th><th>التقييم</th><th>الفصل والسنة</th><th>ملاحظات</th></tr></thead>
                                <tbody><?php foreach ($academicResults as $result): ?>
                                    <tr>
                                        <td><?= escapeChildValue($result['subject']) ?></td>
                                        <td><?= escapeChildValue($evaluationNames[$result['evaluation']] ?? $result['evaluation']) ?></td>
                                        <td><?= escapeChildValue($termNames[$result['term']] ?? $result['term']) ?><br><small class="text-secondary"><?= escapeChildValue($result['school_year']) ?></small></td>
                                        <td><?= nl2br(escapeChildValue($result['notes'])) ?></td>
                                    </tr>
                                <?php endforeach; ?></tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
