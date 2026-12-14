<?php
declare(strict_types=1);

require_once __DIR__ . '/student-support.php';

startStudentSession();

if (!isset($_SESSION['student_id']) || !is_int($_SESSION['student_id'])) {
    header('Location: ./login.php');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? '';
    $submittedToken = $_POST['csrf_token'] ?? '';
    if ($action !== 'logout' || !is_string($submittedToken) ||
        !hash_equals(studentCsrfToken(), $submittedToken)) {
        http_response_code(403);
        exit('طلب غير صالح.');
    }

    unset($_SESSION['student_id'], $_SESSION['student_name'], $_SESSION['student_email'], $_SESSION['student_csrf_token']);
    session_regenerate_id(true);
    header('Location: ./login.php');
    exit;
}

$dashboardNotice = $_SESSION['student_dashboard_notice'] ?? '';
unset($_SESSION['student_dashboard_notice']);

try {
    $pdo = registrationDatabase();
    $statement = $pdo->prepare(
        'SELECT guardian_name, email, phone, address, student_name, birth_date, wilaya, gender,
                father_name, mother_name, student_health, medical_conditions, parents_status,
                emergency_contacts, student_photo_path, birth_certificate_path,
                guardian_signature, created_at
         FROM student_details
         WHERE id = :id
         LIMIT 1'
    );
    $statement->execute(['id' => $_SESSION['student_id']]);
    $user = $statement->fetch();
    $academicResults = [];
    if ($user) {
        $resultStatement = $pdo->prepare(
            'SELECT subject, evaluation, notes, term, school_year, created_at
             FROM academic_results
             WHERE student_detail_id = :id
             ORDER BY school_year DESC, term DESC, created_at DESC'
        );
        $resultStatement->execute(['id' => $_SESSION['student_id']]);
        $academicResults = $resultStatement->fetchAll();
    }
} catch (PDOException $exception) {
    error_log('Dashboard database error: ' . $exception->getMessage());
    http_response_code(500);
    exit('تعذر تحميل لوحة المستخدم. تحقق من قاعدة البيانات.');
} catch (RuntimeException $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    exit('إعدادات قاعدة البيانات غير مكتملة على الخادم.');
}

if (!$user) {
    $_SESSION = [];
    session_destroy();
    header('Location: ./login.php');
    exit;
}

$signatureBytes = $user['guardian_signature'];
if (is_resource($signatureBytes)) {
    $signatureBytes = stream_get_contents($signatureBytes);
}
$signatureSource = is_string($signatureBytes) && $signatureBytes !== ''
    ? 'data:image/png;base64,' . base64_encode($signatureBytes)
    : '';
$hasStudentPhoto = is_string($user['student_photo_path']) &&
    preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/i', $user['student_photo_path']) === 1;
$hasBirthCertificate = is_string($user['birth_certificate_path']) &&
    preg_match('/\A[a-f0-9]{32}\.(pdf|jpg|png)\z/i', $user['birth_certificate_path']) === 1;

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
$genderName = $user['gender'] === 'male' ? 'ذكر' : 'أنثى';
$healthNames = [
    'good' => 'جيدة',
    'average' => 'متوسطة',
    'needs_attention' => 'تحتاج إلى متابعة',
];
$familyNames = [
    'together' => 'يعيشان معًا',
    'separated' => 'منفصلان',
];
$evaluationNames = [
    'excellent' => 'ممتاز',
    'very_good' => 'جيد جدًا',
    'good' => 'جيد',
    'average' => 'متوسط',
    'needs_follow_up' => 'يحتاج إلى متابعة',
];
$termNames = ['first' => 'الفصل الأول', 'second' => 'الفصل الثاني', 'third' => 'الفصل الثالث'];
$csrfToken = htmlspecialchars(studentCsrfToken(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

function escapeDashboardValue($value): string
{
    return htmlspecialchars((string) ($value ?? 'غير محدد'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function escapeDashboardInput($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function escapeDashboardPrintValue($value, int $limit = 70): string
{
    $text = trim((string) ($value ?? 'غير محدد'));
    $characterCount = preg_match_all('/./us', $text, $characters);
    if ($characterCount !== false && $characterCount > $limit) {
        $text = implode('', array_slice($characters[0], 0, $limit)) . '…';
    }

    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>لوحة الطالب</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.3.1/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&display=swap">
    <style>
        :root { --forest:#174b36; --forest-dark:#103b2a; --mint:#e8f3eb; --gold:#caa84a; --ink:#23352b; }
        body { position:relative;min-height:100vh;overflow-x:hidden;background:radial-gradient(ellipse at 10% 0,#e0f0e5 0,transparent 34rem),linear-gradient(145deg,#f3f7f2,#faf8ef);font-family:"Amiri",serif;color:var(--ink); }
        body:before { content:"";position:absolute;z-index:-1;width:34rem;height:34rem;top:-17rem;left:-12rem;border-radius:50%;background:#80c79a22;filter:blur(10px);box-shadow:70rem 32rem 0 #caa84a12;pointer-events:none; }
        .ambient-orb { position:fixed;z-index:-1;width:220px;height:220px;border-radius:50%;filter:blur(18px);opacity:.34;pointer-events:none;animation:orb-drift 12s ease-in-out infinite; }
        .ambient-orb.one { right:-100px;top:18%;background:#69b88a; }
        .ambient-orb.two { left:-130px;bottom:8%;background:#e0c878;animation-delay:-6s; }
        @keyframes orb-drift { 0%,100% { transform:translate3d(0,0,0) scale(1); } 50% { transform:translate3d(18px,-28px,0) scale(1.12); } }
        .dashboard-header { position:relative;overflow:hidden;color:#fff;background:linear-gradient(120deg,#103b2a 0%,#174b36 52%,#39805b 100%);box-shadow:0 1rem 3rem #174b3628;perspective:1200px;transform-style:preserve-3d; }
        .dashboard-header:before,.dashboard-header:after { content:"";position:absolute;border:1px solid #ffffff20;border-radius:50%;pointer-events:none;transform-style:preserve-3d; }
        .dashboard-header:before { width:360px;height:360px;inset:-190px auto auto 8%;transform:rotateX(58deg) rotateZ(-24deg) translateZ(-45px); }
        .dashboard-header:after { width:250px;height:250px;inset:auto 16% -190px auto;background:#ffffff09;transform:rotateX(62deg) rotateZ(18deg) translateZ(-25px); }
        .dashboard-header .container { position:relative;z-index:1; }
        .brand-lockup { display:flex;align-items:center;gap:1rem;transform-style:preserve-3d; }
        .brand-logo { width:68px;height:68px;object-fit:contain;border:2px solid #ffffffad;border-radius:50%;background:#fff;box-shadow:0 12px 24px #071d1250,0 0 0 4px #ffffff18;transform:translateZ(24px) rotateY(-8deg);transition:transform .55s cubic-bezier(.2,.8,.2,1);animation:logo-float 5s ease-in-out infinite; }
        .brand-lockup:hover .brand-logo { animation:none;transform:translateZ(38px) rotateY(8deg) rotateX(5deg) scale(1.04); }
        .welcome-copy { transform:translateZ(14px); }
        .welcome-copy small { color:#c8e5d1;letter-spacing:.08em; }
        .welcome-copy h1 { font-weight:700;letter-spacing:.01em; }
        .welcome-copy p { color:#e4f2e8; }
        .header-status { display:flex;align-items:center;gap:.45rem;padding:.55rem .85rem;border:1px solid #ffffff38;border-radius:999px;background:#ffffff12;box-shadow:inset 0 1px 0 #ffffff24,0 10px 24px #071d1226;backdrop-filter:blur(10px);font-size:.88rem; }
        .header-status i { color:#d7edca; }
        .logout-button { border-color:#ffffff75;border-radius:999px;padding:.65rem 1.1rem; }
        main.container { max-width:1160px; }
        .overview-grid { display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem;margin-bottom:1.5rem;perspective:1200px; }
        .overview-card { position:relative;display:flex;align-items:center;gap:.9rem;min-height:104px;padding:1rem 1.1rem;border:1px solid #e1eae2;border-radius:1.25rem;background:linear-gradient(145deg,#ffffffee,#f7fbf7);box-shadow:0 12px 28px #174b3614,0 4px 0 #e4ece5;transform-style:preserve-3d;transition:.28s ease; }
        .overview-card:hover { transform:perspective(900px) translateY(-5px) rotateX(4deg) rotateY(-2deg) translateZ(12px);box-shadow:0 20px 38px #174b3622,0 7px 0 #dde7df; }
        .overview-icon { display:grid;place-items:center;width:56px;height:56px;flex:none;border-radius:1rem;color:#fff;background:linear-gradient(145deg,#286d4a,#174b36);box-shadow:0 10px 18px #174b3638,inset 0 1px 0 #ffffff55;transform:translateZ(18px); }
        .overview-card.gold .overview-icon { background:linear-gradient(145deg,#d6b95d,#ad8730); }
        .overview-card.blue .overview-icon { background:linear-gradient(145deg,#6ca7b1,#39717d); }
        .overview-card strong { display:block;color:var(--forest);font-size:1.45rem;line-height:1;transform:translateZ(10px); }
        .overview-card span { display:block;margin-top:.35rem;color:#6b7b71;font-size:.9rem; }
        .dashboard-actions { display:flex;justify-content:center;align-items:center;gap:.75rem;flex-wrap:wrap; }
        .dashboard-actions .btn { min-height:46px;border-radius:999px;padding-inline:1.25rem;font-weight:700;box-shadow:0 5px 0 #dce8dd,0 9px 18px #174b3615;transition:transform .22s cubic-bezier(.2,.8,.2,1),box-shadow .22s;transform-style:preserve-3d; }
        .dashboard-actions .btn:hover { transform:perspective(700px) translateY(-4px) rotateX(7deg) translateZ(8px);box-shadow:0 8px 0 #dce8dd,0 16px 24px #174b3625; }
        .dashboard-actions .btn:active { transform:translateY(2px);box-shadow:0 2px 0 #dce8dd,0 4px 10px #174b3615; }
        .pledge-link { border:0;background:linear-gradient(135deg,#174b36,#103b2a);box-shadow:0 5px 0 #0c3022,0 9px 18px #174b3626!important; }
        .pledge-link:hover { background:#103b2a; }
        .dashboard-card { position:relative;overflow:hidden;border:1px solid #e3ebe2;border-radius:1.35rem;background:linear-gradient(145deg,#fff,#fbfdfb);box-shadow:0 1rem 2rem #174b3610,0 3px 0 #e7efe8;transition:transform .3s cubic-bezier(.2,.8,.2,1),box-shadow .3s;transform-style:preserve-3d;backface-visibility:hidden; }
        .dashboard-card:before { content:"";position:absolute;inset:0;z-index:0;pointer-events:none;background:linear-gradient(118deg,transparent 25%,#ffffffb8 48%,transparent 68%);opacity:0;transform:translateX(-70%) translateZ(2px);transition:transform .7s ease,opacity .35s ease; }
        .dashboard-card:hover { transform:perspective(1100px) rotateX(1.2deg) rotateY(-1.3deg) translateY(-7px) translateZ(10px);box-shadow:0 1.6rem 2.8rem #174b3625,0 6px 0 #e4eee5; }
        .dashboard-card:hover:before { opacity:.8;transform:translateX(70%) translateZ(2px); }
        .dashboard-card .card-body { position:relative;z-index:1;padding:clamp(1.25rem,3vw,2rem)!important;transform:translateZ(12px); }
        .dashboard-card h2 { display:flex;align-items:center;gap:.65rem;color:var(--forest);font-weight:700; }
        .dashboard-card h2 i { display:grid;place-items:center;width:2.4rem;height:2.4rem;border-radius:.85rem;background:var(--mint);font-size:1rem; }
        .detail-label { display:inline-block;min-width:130px;color:#60756a;font-weight:700; }
        .detail-label i { width:1.25rem;color:var(--forest);text-align:center; }
        .student-photo { width:150px;height:150px;object-fit:cover;border:4px solid #fff;border-radius:1.1rem;box-shadow:0 0 0 1px #d5bd79,0 .6rem 1.4rem #174b361c; }
        .signature-image { display:block;max-width:100%;width:320px;min-height:90px;object-fit:contain;border:1px solid #e0e6dd;border-radius:.75rem;background:#fff; }
        .document-link { color:var(--forest);font-weight:700; }
        .edit-panel { overflow:hidden;border:1px solid #e3ebe2;border-radius:1.25rem;box-shadow:0 .75rem 2rem #174b3610; }
        .edit-panel summary { cursor:pointer;padding:1.2rem 1.5rem;color:var(--forest);font-weight:700;list-style:none; }
        .edit-panel summary::-webkit-details-marker { display:none; }
        .edit-panel[open] summary { border-bottom:1px solid #e8ebdf; }
        .edit-panel .form-control,.edit-panel .form-select { min-height:45px;border-color:#dbe5dc;border-radius:.75rem; }
        .edit-panel .form-control:focus,.edit-panel .form-select:focus { border-color:#80aa8d;box-shadow:0 0 0 .2rem #174b3618; }
        .print-only,.print-sheet { display:none; }
        .print-sheet { color:#17251c; }
        .print-brand { display:flex;align-items:center;gap:5mm;padding-bottom:4mm;border-bottom:1.2mm solid var(--forest); }
        .print-brand img { width:19mm;height:19mm;object-fit:contain; }
        .print-brand h1 { margin:0;font-size:17pt;font-weight:700;color:var(--forest); }
        .print-brand p { margin:1mm 0 0;color:#526459;font-size:9pt; }
        .print-chip { margin-inline-start:auto;padding:2mm 3mm;border:1px solid #bed3c2;border-radius:999px;color:var(--forest);font-size:8pt;white-space:nowrap; }
        .print-columns { display:grid;grid-template-columns:1fr 1fr;gap:4mm;margin-top:4mm; }
        .print-panel { min-width:0;padding:3.5mm;border:1px solid #d5e0d6;border-radius:3mm; }
        .print-panel h2 { margin:0 0 2.5mm;padding-bottom:2mm;border-bottom:1px solid #e3ebe2;color:var(--forest);font-size:11pt;font-weight:700; }
        .print-fields { display:grid;grid-template-columns:1fr 1fr;gap:2mm 4mm; }
        .print-field { min-width:0;line-height:1.35; }
        .print-field strong { display:block;color:#637368;font-size:7.5pt;font-weight:700; }
        .print-field span { display:block;overflow-wrap:anywhere;font-size:9pt; }
        .print-student-head { display:flex;align-items:flex-start;gap:3mm; }
        .print-student-head .print-fields { flex:1; }
        .print-photo { width:23mm;height:27mm;flex:none;object-fit:cover;border:1px solid #d5bd79;border-radius:2mm; }
        .print-wide { grid-column:1/-1; }
        .print-signatures { display:grid;grid-template-columns:1fr 1fr;gap:8mm;margin-top:4mm; }
        .print-signature-box { min-height:23mm;padding-top:2mm;border-top:1px solid #85948a;text-align:center;font-size:8pt; }
        .print-signature-box img { display:block;width:40mm;height:15mm;object-fit:contain;margin:0 auto 1mm; }
        .print-footnote { margin:3mm 0 0;text-align:center;color:#68776c;font-size:7pt; }
        @keyframes logo-float {
            0%,100% { transform:translateY(0) translateZ(24px) rotateY(-8deg); }
            50% { transform:translateY(-5px) translateZ(30px) rotateY(8deg); }
        }
        @media (max-width:600px) {
            .dashboard-header .container { align-items:flex-start!important;flex-direction:column; }
            .brand-lockup { gap:.7rem; }
            .brand-logo { width:54px;height:54px; }
            .welcome-copy h1 { font-size:1.35rem; }
            .welcome-copy p { font-size:.95rem; }
            .header-status { align-self:stretch;justify-content:center; }
            .overview-grid { grid-template-columns:1fr; }
            .dashboard-actions { align-items:stretch; }
            .dashboard-actions .btn { flex:1 1 100%; }
        }
        @media print {
            @page { size:A4 portrait;margin:7mm; }
            html,body { width:100%!important;height:283mm!important;min-height:0!important;margin:0!important;padding:0!important;background:#fff!important; }
            body { display:block!important; }
            body > .dashboard-header,main.container > :not(.print-sheet) { display:none!important; }
            main.container { display:block!important;width:100%!important;max-width:none!important;height:283mm!important;margin:0!important;padding:0!important; }
            .print-sheet { display:block!important;width:100%;height:283mm;max-height:283mm;overflow:hidden;box-sizing:border-box;break-after:avoid-page;page-break-after:avoid; }
            .print-columns,.print-signatures { break-inside:avoid; }
            .print-panel { break-inside:avoid; }
            .print-sheet,.print-sheet * { transform:none!important;animation:none!important;box-shadow:none!important; }
            * { -webkit-print-color-adjust:exact!important;print-color-adjust:exact!important; }
        }
        @media (prefers-reduced-motion:reduce) {
            *,*::before,*::after { scroll-behavior:auto!important;animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important; }
        }
    </style>
</head>
<body>
    <div class="ambient-orb one" aria-hidden="true"></div>
    <div class="ambient-orb two" aria-hidden="true"></div>
    <header class="dashboard-header py-4">
        <div class="container d-flex justify-content-between align-items-center gap-3">
            <div class="brand-lockup">
                <img class="brand-logo" src="./imges/images (2).jpg" alt="شعار الجمعية">
                <div class="welcome-copy">
                    <small class="d-block mb-1">بوابة الطالب · حسابك في مكان واحد</small>
                    <h1 class="h3 mb-1">لوحة الطالب</h1>
                    <p class="mb-0">أهلًا <?= escapeDashboardValue($user['student_name']) ?>، يسعدنا وجودك معنا</p>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 no-print">
                <span class="header-status"><i class="fas fa-circle-check" aria-hidden="true"></i> الحساب نشط</span>
                <form action="./logut.php" method="post">
                    <input type="hidden" name="action" value="logout">
                    <input type="hidden" name="account" value="student">
                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                    <button class="btn btn-outline-light logout-button" type="submit"><i class="fas fa-arrow-right-from-bracket me-2" aria-hidden="true"></i>تسجيل الخروج</button>
                </form>
            </div>
        </div>
    </header>
    <main class="container py-5">
        <section class="overview-grid no-print" aria-label="ملخص حساب الطالب">
            <article class="overview-card">
                <div class="overview-icon"><i class="fas fa-graduation-cap" aria-hidden="true"></i></div>
                <div><strong><?= escapeDashboardValue(count($academicResults)) ?></strong><span>نتيجة دراسية مسجلة</span></div>
            </article>
            <article class="overview-card gold">
                <div class="overview-icon"><i class="fas fa-user-check" aria-hidden="true"></i></div>
                <div><strong>مكتمل</strong><span>بيانات الحساب الحالية</span></div>
            </article>
            <article class="overview-card blue">
                <div class="overview-icon"><i class="fas fa-shield-halved" aria-hidden="true"></i></div>
                <div><strong>آمن</strong><span>حماية الوصول والبيانات</span></div>
            </article>
        </section>
        <article class="print-sheet" aria-label="استمارة معلومات الطالب للطباعة">
            <header class="print-brand">
                <img src="./imges/images (2).jpg" alt="">
                <div>
                    <h1>استمارة معلومات الطالب</h1>
                    <p>الجمعية الوطنية اللآلئ الزكية · المكتب الولائي بالجلفة</p>
                </div>
                <span class="print-chip">بيانات التسجيل</span>
            </header>
            <div class="print-columns">
                <section class="print-panel">
                    <h2>معلومات ولي الأمر</h2>
                    <div class="print-fields">
                        <div class="print-field"><strong>الاسم الكامل</strong><span><?= escapeDashboardPrintValue($user['guardian_name']) ?></span></div>
                        <div class="print-field"><strong>رقم الهاتف</strong><span><?= escapeDashboardPrintValue($user['phone']) ?></span></div>
                        <div class="print-field print-wide"><strong>البريد الإلكتروني</strong><span><?= escapeDashboardPrintValue($user['email'], 75) ?></span></div>
                        <div class="print-field print-wide"><strong>العنوان</strong><span><?= escapeDashboardPrintValue($user['address'], 90) ?></span></div>
                    </div>
                </section>
                <section class="print-panel">
                    <h2>معلومات الطالب</h2>
                    <div class="print-student-head">
                        <?php if ($hasStudentPhoto): ?>
                            <img class="print-photo" src="./registration-file.php?kind=photo" alt="صورة الطالب">
                        <?php endif; ?>
                        <div class="print-fields">
                            <div class="print-field print-wide"><strong>الاسم الكامل</strong><span><?= escapeDashboardPrintValue($user['student_name']) ?></span></div>
                            <div class="print-field"><strong>تاريخ الميلاد</strong><span><?= escapeDashboardPrintValue($user['birth_date']) ?></span></div>
                            <div class="print-field"><strong>ولاية الميلاد</strong><span><?= escapeDashboardPrintValue($wilayaNames[$user['wilaya']] ?? null) ?></span></div>
                            <div class="print-field"><strong>الجنس</strong><span><?= escapeDashboardPrintValue($genderName) ?></span></div>
                            <div class="print-field"><strong>الحالة الصحية</strong><span><?= escapeDashboardPrintValue($healthNames[$user['student_health'] ?? ''] ?? null) ?></span></div>
                            <div class="print-field"><strong>اسم الأب</strong><span><?= escapeDashboardPrintValue($user['father_name']) ?></span></div>
                            <div class="print-field"><strong>اسم الأم</strong><span><?= escapeDashboardPrintValue($user['mother_name']) ?></span></div>
                        </div>
                    </div>
                </section>
                <section class="print-panel print-wide">
                    <h2>معلومات صحية وإضافية</h2>
                    <div class="print-fields">
                        <div class="print-field"><strong>الحالة العائلية</strong><span><?= escapeDashboardPrintValue($familyNames[$user['parents_status'] ?? ''] ?? null) ?></span></div>
                        <div class="print-field"><strong>تاريخ التسجيل</strong><span><?= escapeDashboardPrintValue($user['created_at']) ?></span></div>
                        <div class="print-field"><strong>شهادة الميلاد</strong><span><?= $hasBirthCertificate ? 'مرفقة' : 'غير مرفقة' ?></span></div>
                        <div class="print-field print-wide"><strong>الحالة المرضية</strong><span><?= escapeDashboardPrintValue($user['medical_conditions'], 150) ?></span></div>
                        <div class="print-field print-wide"><strong>جهات اتصال الطوارئ</strong><span><?= escapeDashboardPrintValue($user['emergency_contacts'], 120) ?></span></div>
                    </div>
                </section>
            </div>
            <div class="print-signatures">
                <div class="print-signature-box">
                    <?php if ($signatureSource !== ''): ?>
                        <img src="<?= escapeDashboardValue($signatureSource) ?>" alt="توقيع ولي الأمر">
                    <?php endif; ?>
                    توقيع ولي الأمر
                </div>
                <div class="print-signature-box">ختم الإدارة</div>
            </div>
            <p class="print-footnote">تم استخراج هذه الاستمارة من حساب الطالب.</p>
        </article>
        <div class="dashboard-actions text-center mb-4">
            <button class="btn btn-outline-success px-4 py-2 me-2" type="button" onclick="window.print()">
                <i class="fas fa-print me-2" aria-hidden="true"></i>طباعة استمارة صفحة واحدة / حفظ PDF
            </button>
            <button class="btn btn-outline-primary px-4 py-2 me-2" type="button" onclick="document.getElementById('editStudentInfo').open = !document.getElementById('editStudentInfo').open">
                <i class="fas fa-pen-to-square me-2" aria-hidden="true"></i>تعديل المعلومات
            </button>
            <a class="btn btn-success pledge-link px-4 py-2" href="./pledge.php">
                <i class="fas fa-file-signature me-2" aria-hidden="true"></i>استمارة التعهد والنظام الداخلي
            </a>
        </div>
        <?php if (is_string($dashboardNotice) && $dashboardNotice !== ''): ?>
            <div class="alert alert-info no-print" role="status"><?= escapeDashboardValue($dashboardNotice) ?></div>
        <?php endif; ?>
        <details id="editStudentInfo" class="card edit-panel dashboard-actions mb-4">
            <summary><i class="fas fa-pen-to-square me-2" aria-hidden="true"></i>تصحيح معلومات الطالب وولي الأمر</summary>
            <form class="card-body p-4" action="./student-update.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="editGuardianName">اسم ولي الأمر</label>
                        <input class="form-control" id="editGuardianName" name="guardian_name" maxlength="255" value="<?= escapeDashboardInput($user['guardian_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editEmail">البريد الإلكتروني</label>
                        <input class="form-control" type="email" id="editEmail" name="email" maxlength="254" value="<?= escapeDashboardInput($user['email']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editPhone">الهاتف</label>
                        <input class="form-control" id="editPhone" name="phone" maxlength="50" value="<?= escapeDashboardInput($user['phone']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editAddress">العنوان</label>
                        <input class="form-control" id="editAddress" name="address" maxlength="500" value="<?= escapeDashboardInput($user['address']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editStudentName">اسم الطالب</label>
                        <input class="form-control" id="editStudentName" name="student_name" maxlength="255" value="<?= escapeDashboardInput($user['student_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editBirthDate">تاريخ الميلاد</label>
                        <input class="form-control" type="date" id="editBirthDate" name="birth_date" value="<?= escapeDashboardInput($user['birth_date']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editWilaya">ولاية الميلاد</label>
                        <select class="form-select" id="editWilaya" name="wilaya" required>
                            <?php foreach ($wilayaNames as $code => $name): ?>
                                <option value="<?= escapeDashboardInput($code) ?>"<?= $user['wilaya'] === $code ? ' selected' : '' ?>><?= escapeDashboardValue($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editGender">الجنس</label>
                        <select class="form-select" id="editGender" name="gender" required>
                            <option value="male"<?= $user['gender'] === 'male' ? ' selected' : '' ?>>ذكر</option>
                            <option value="female"<?= $user['gender'] === 'female' ? ' selected' : '' ?>>أنثى</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editFatherName">اسم الأب</label>
                        <input class="form-control" id="editFatherName" name="father_name" maxlength="255" value="<?= escapeDashboardInput($user['father_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editMotherName">اسم الأم</label>
                        <input class="form-control" id="editMotherName" name="mother_name" maxlength="255" value="<?= escapeDashboardInput($user['mother_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editHealth">الحالة الصحية</label>
                        <select class="form-select" id="editHealth" name="student_health">
                            <option value="">غير محددة</option>
                            <option value="good"<?= $user['student_health'] === 'good' ? ' selected' : '' ?>>جيدة</option>
                            <option value="average"<?= $user['student_health'] === 'average' ? ' selected' : '' ?>>متوسطة</option>
                            <option value="needs_attention"<?= $user['student_health'] === 'needs_attention' ? ' selected' : '' ?>>تحتاج إلى متابعة</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="editParentsStatus">الحالة العائلية للوالدين</label>
                        <select class="form-select" id="editParentsStatus" name="parents_status">
                            <option value="">غير محددة</option>
                            <option value="together"<?= $user['parents_status'] === 'together' ? ' selected' : '' ?>>يعيشان معًا</option>
                            <option value="separated"<?= $user['parents_status'] === 'separated' ? ' selected' : '' ?>>منفصلان</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="editMedicalConditions">الحالة المرضية</label>
                        <textarea class="form-control" id="editMedicalConditions" name="medical_conditions" rows="3"><?= escapeDashboardInput($user['medical_conditions']) ?></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="editEmergencyContacts">جهات اتصال الطوارئ</label>
                        <textarea class="form-control" id="editEmergencyContacts" name="emergency_contacts" rows="3"><?= escapeDashboardInput($user['emergency_contacts']) ?></textarea>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-4">
                    <button class="btn btn-success" type="submit"><i class="fas fa-floppy-disk me-1" aria-hidden="true"></i>حفظ التعديلات</button>
                    <button class="btn btn-outline-secondary" type="button" onclick="document.getElementById('editStudentInfo').open = false">إلغاء</button>
                </div>
            </form>
        </details>
        <h1 class="print-only h3 text-center mb-4">معلومات الطالب وولي الأمر</h1>
        <div class="row g-4 profile-details">
            <section class="col-lg-6">
                <div class="card dashboard-card h-100">
                    <div class="card-body p-4">
                        <h2 class="h4 mb-4"><i class="fas fa-user-shield me-2" aria-hidden="true"></i>معلومات ولي الأمر</h2>
                        <p><span class="detail-label"><i class="fas fa-user" aria-hidden="true"></i>الاسم:</span> <?= escapeDashboardValue($user['guardian_name']) ?></p>
                        <p><span class="detail-label"><i class="fas fa-envelope" aria-hidden="true"></i>البريد الإلكتروني:</span> <?= escapeDashboardValue($user['email']) ?></p>
                        <p><span class="detail-label"><i class="fas fa-phone" aria-hidden="true"></i>الهاتف:</span> <?= escapeDashboardValue($user['phone']) ?></p>
                        <p class="mb-0"><span class="detail-label"><i class="fas fa-location-dot" aria-hidden="true"></i>العنوان:</span> <?= escapeDashboardValue($user['address']) ?></p>
                    </div>
                </div>
            </section>
            <section class="col-lg-6">
                <div class="card dashboard-card h-100">
                    <div class="card-body p-4">
                        <h2 class="h4 mb-4"><i class="fas fa-user-graduate me-2" aria-hidden="true"></i>معلومات الطالب</h2>
                        <?php if ($hasStudentPhoto): ?>
                            <img class="student-photo mb-4" src="./registration-file.php?kind=photo" alt="صورة الطالب">
                        <?php else: ?>
                            <p class="text-muted">لم تُسجل صورة للطالب.</p>
                        <?php endif; ?>
                        <p><span class="detail-label"><i class="fas fa-user" aria-hidden="true"></i>الاسم:</span> <?= escapeDashboardValue($user['student_name']) ?></p>
                        <p><span class="detail-label"><i class="fas fa-calendar-days" aria-hidden="true"></i>تاريخ الميلاد:</span> <?= escapeDashboardValue($user['birth_date']) ?></p>
                        <p><span class="detail-label"><i class="fas fa-map-location-dot" aria-hidden="true"></i>ولاية الميلاد:</span> <?= escapeDashboardValue($wilayaNames[$user['wilaya']] ?? null) ?></p>
                        <p><span class="detail-label"><i class="fas fa-venus-mars" aria-hidden="true"></i>الجنس:</span> <?= escapeDashboardValue($genderName) ?></p>
                        <p><span class="detail-label"><i class="fas fa-person" aria-hidden="true"></i>اسم الأب:</span> <?= escapeDashboardValue($user['father_name']) ?></p>
                        <p><span class="detail-label"><i class="fas fa-person-dress" aria-hidden="true"></i>اسم الأم:</span> <?= escapeDashboardValue($user['mother_name']) ?></p>
                        <?php if ($hasBirthCertificate): ?>
                            <a class="document-link no-print" href="./registration-file.php?kind=certificate" target="_blank" rel="noopener">
                                <i class="fas fa-file-arrow-up me-1" aria-hidden="true"></i>عرض شهادة الميلاد
                            </a>
                            <p class="print-only mb-0"><i class="fas fa-file-circle-check me-1" aria-hidden="true"></i>شهادة الميلاد مرفقة</p>
                        <?php else: ?>
                            <p class="text-muted mb-0">لم تُسجل شهادة الميلاد.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
            <section class="col-12">
                <div class="card dashboard-card">
                    <div class="card-body p-4">
                        <h2 class="h4 mb-4"><i class="fas fa-clipboard-list me-2" aria-hidden="true"></i>معلومات إضافية</h2>
                        <p><span class="detail-label"><i class="fas fa-heart-pulse" aria-hidden="true"></i>الحالة الصحية:</span> <?= escapeDashboardValue($healthNames[$user['student_health'] ?? ''] ?? null) ?></p>
                        <p><span class="detail-label"><i class="fas fa-people-roof" aria-hidden="true"></i>الحالة العائلية:</span> <?= escapeDashboardValue($familyNames[$user['parents_status'] ?? ''] ?? null) ?></p>
                        <p><span class="detail-label"><i class="fas fa-notes-medical" aria-hidden="true"></i>الحالة المرضية:</span><br><?= nl2br(escapeDashboardValue($user['medical_conditions'])) ?></p>
                        <p><span class="detail-label"><i class="fas fa-phone-volume" aria-hidden="true"></i>جهات اتصال الطوارئ:</span><br><?= nl2br(escapeDashboardValue($user['emergency_contacts'])) ?></p>
                        <p><span class="detail-label"><i class="fas fa-calendar-check" aria-hidden="true"></i>تاريخ التسجيل:</span> <?= escapeDashboardValue($user['created_at']) ?></p>
                        <div>
                            <span class="detail-label d-block mb-2"><i class="fas fa-signature" aria-hidden="true"></i>التوقيع الإلكتروني لولي الأمر:</span>
                            <?php if ($signatureSource !== ''): ?>
                                <img class="signature-image p-2" src="<?= escapeDashboardValue($signatureSource) ?>" alt="التوقيع الإلكتروني لولي الأمر">
                            <?php else: ?>
                                <span class="text-muted">لا يوجد توقيع مسجل.</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>
            <section class="col-12">
                <div class="card dashboard-card">
                    <div class="card-body p-4">
                        <h2 class="h4 mb-4"><i class="fas fa-book-open me-2" aria-hidden="true"></i>النتائج الدراسية</h2>
                        <?php if (!$academicResults): ?>
                            <p class="text-secondary mb-0">لا توجد نتائج دراسية مسجلة حاليًا.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead><tr><th>المادة</th><th>التقييم</th><th>الفصل والسنة</th><th>ملاحظات</th></tr></thead>
                                    <tbody><?php foreach ($academicResults as $result): ?>
                                        <tr>
                                            <td><?= escapeDashboardValue($result['subject']) ?></td>
                                            <td><?= escapeDashboardValue($evaluationNames[$result['evaluation']] ?? $result['evaluation']) ?></td>
                                            <td><?= escapeDashboardValue($termNames[$result['term']] ?? $result['term']) ?><br><small class="text-secondary"><?= escapeDashboardValue($result['school_year']) ?></small></td>
                                            <td><?= nl2br(escapeDashboardValue($result['notes'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?></tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        </div>
    </main>
    <script>
        if (window.matchMedia('(pointer: fine)').matches && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.querySelectorAll('.dashboard-card, .overview-card').forEach((card) => {
                card.addEventListener('pointermove', (event) => {
                    const rect = card.getBoundingClientRect();
                    const x = (event.clientX - rect.left) / rect.width - 0.5;
                    const y = (event.clientY - rect.top) / rect.height - 0.5;
                    card.style.setProperty('--tilt-x', `${y * -3}deg`);
                    card.style.setProperty('--tilt-y', `${x * 4}deg`);
                    card.style.transform = `perspective(1100px) rotateX(${y * -3}deg) rotateY(${x * 4}deg) translateY(-7px) translateZ(10px)`;
                });
                card.addEventListener('pointerleave', () => {
                    card.style.transform = '';
                });
            });
        }
    </script>
</body>
</html>
