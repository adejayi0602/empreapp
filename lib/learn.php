<?php
declare(strict_types=1);
/* =====================================================================
 * SCHOLARSHIP LEARNING PORTAL
 *   students -> enrollments -> work items (assignments, assessments, projects, capstone)
 *   -> submissions graded by the assigned tutor -> progress -> certificate.
 *
 * Who can do what is enforced HERE and in each page, not only in menus:
 *   super_admin  everything
 *   manager      view teaching dashboards (read only)
 *   moderator    view every dashboard, manage every class schedule
 *   tutor        manage ONLY the courses assigned to them, and grade ONLY their assigned students
 *   student      their own account, once the application fee is confirmed
 * ===================================================================== */

const WORK_KINDS  = ['assignment' => 'Assignment', 'assessment' => 'Assessment', 'project' => 'Special project', 'capstone' => 'Capstone project'];
const WORK_FILES  = ['pdf', 'doc', 'docx', 'csv', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'zip'];
const STUDENT_PHOTO = ['png', 'jpg', 'jpeg'];
const LEARN_DEFAULTS = [
    'app_fee' => '0', 'direct_min_pct' => '50', 'app_fee_extra' => '0', 'unlock_days' => '30', 'pass_mark' => '50', 'cohort_label' => 'Cohort 1, 2027',
    'apply_open' => '1', 'pay_note' => 'Pay the application fee by bank transfer, then submit your payment reference below. Your account is unlocked once our team confirms the payment.',
    'whatsapp' => '08139645973', 'ceo_name' => '', 'ceo_title' => 'Chief Executive Officer',
    'cert_heading' => 'Certificate of Completion', 'cert_sub' => 'This is to certify that',
    'cert_body' => 'has successfully completed the {course} programme at Empre Technologies Limited, from {start} to {end}, and has passed every assessment, assignment and the capstone project.',
    'cert_footer' => 'Empre Technologies Limited · Technology that empowers businesses to grow.', 'ceo_sig' => '',
];

/** Learning settings live in the same settings table; read directly because setting() only knows the original keys. */
function lcfg(string $k): string {
    static $c = null;
    if ($c === null) { $c = LEARN_DEFAULTS; foreach (q("SELECT k,v FROM settings") as $r) if (array_key_exists($r['k'], $c)) $c[$r['k']] = (string)$r['v']; }
    return (string)($c[$k] ?? '');
}
function lcfg_reset(): void { }   // settings are read once per request

/* ------------------------------------------------------------------ schema */
function learn_add_cols(PDO $pdo, string $t, array $cols): void {
    $have = array_column($pdo->query("PRAGMA table_info($t)")->fetchAll(), 'name');
    foreach ($cols as $c => $d) if (!in_array($c, $have, true)) $pdo->exec("ALTER TABLE $t ADD COLUMN $c $d");
}
function learn_schema(PDO $pdo): void {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS enrollments(
        id INTEGER PRIMARY KEY, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE, course_id INTEGER NOT NULL REFERENCES courses(id),
        tutor_id INTEGER REFERENCES admins(id) ON DELETE SET NULL, status TEXT DEFAULT 'Pending', cohort TEXT DEFAULT '',
        applied_at TEXT, started_at TEXT, ends_at TEXT, completed_at TEXT, cert_no TEXT UNIQUE, cert_issued_at TEXT);
    CREATE TABLE IF NOT EXISTS student_history(
        id INTEGER PRIMARY KEY, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE, kind TEXT NOT NULL,
        title TEXT, org TEXT, from_year TEXT, to_year TEXT, note TEXT);
    CREATE TABLE IF NOT EXISTS work_items(
        id INTEGER PRIMARY KEY, course_id INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE, kind TEXT DEFAULT 'assignment',
        title TEXT NOT NULL, brief TEXT, week INTEGER DEFAULT 1, due_date TEXT, max_score REAL DEFAULT 100, weight REAL DEFAULT 5,
        required INTEGER DEFAULT 1, published INTEGER DEFAULT 1, file TEXT, file_name TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT);
    CREATE TABLE IF NOT EXISTS submissions(
        id INTEGER PRIMARY KEY, work_item_id INTEGER NOT NULL REFERENCES work_items(id) ON DELETE CASCADE,
        enrollment_id INTEGER NOT NULL REFERENCES enrollments(id) ON DELETE CASCADE, file TEXT, file_name TEXT, link TEXT, note TEXT,
        submitted_at TEXT, status TEXT DEFAULT 'Submitted', score REAL, feedback TEXT, graded_by INTEGER, graded_at TEXT,
        UNIQUE(work_item_id, enrollment_id));
    CREATE TABLE IF NOT EXISTS schedule(
        id INTEGER PRIMARY KEY, course_id INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE, title TEXT NOT NULL, starts_at TEXT NOT NULL,
        minutes INTEGER DEFAULT 90, link TEXT, notes TEXT, recording TEXT, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT);
    CREATE TABLE IF NOT EXISTS course_links(
        id INTEGER PRIMARY KEY, course_id INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE, title TEXT NOT NULL, url TEXT NOT NULL, created_by INTEGER, created_at TEXT);
    CREATE TABLE IF NOT EXISTS feedback(
        id INTEGER PRIMARY KEY, enrollment_id INTEGER NOT NULL REFERENCES enrollments(id) ON DELETE CASCADE, kind TEXT NOT NULL,
        admin_id INTEGER, rating INTEGER, body TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS tutor_courses(admin_id INTEGER NOT NULL REFERENCES admins(id) ON DELETE CASCADE, course_id INTEGER NOT NULL REFERENCES courses(id) ON DELETE CASCADE, PRIMARY KEY(admin_id, course_id));
    CREATE INDEX IF NOT EXISTS ix_en_student ON enrollments(student_id);
    CREATE INDEX IF NOT EXISTS ix_en_course ON enrollments(course_id, status);
    CREATE INDEX IF NOT EXISTS ix_work_course ON work_items(course_id);
    CREATE INDEX IF NOT EXISTS ix_sub_en ON submissions(enrollment_id);
    CREATE INDEX IF NOT EXISTS ix_sched ON schedule(course_id, starts_at);
    ");
    learn_add_cols($pdo, 'courses', ['scholarship' => 'INTEGER DEFAULT 1', 'app_fee' => 'REAL', 'months' => 'INTEGER DEFAULT 4', 'pass_mark' => 'INTEGER']);
    learn_add_cols($pdo, 'students', ['password_hash' => 'TEXT', 'photo' => 'TEXT', 'dob' => 'TEXT', 'address' => 'TEXT', 'state' => 'TEXT', 'country' => "TEXT DEFAULT 'Nigeria'",
        'bio' => 'TEXT', 'occupation' => 'TEXT', 'linkedin' => 'TEXT', 'github' => 'TEXT', 'emergency_name' => 'TEXT', 'emergency_phone' => 'TEXT',
        'activated_at' => 'TEXT', 'last_login' => 'TEXT', 'unlock_override' => 'INTEGER', 'pay_nudged_at' => 'TEXT', 'pay_nudge_count' => 'INTEGER DEFAULT 0']);
    learn_add_cols($pdo, 'invoices', ['kind' => "TEXT DEFAULT ''", 'enrollment_id' => 'INTEGER']);
    learn_add_cols($pdo, 'payments', ['proof' => 'TEXT', 'proof_name' => 'TEXT', 'by_student' => 'INTEGER DEFAULT 0']);
    if (!$pdo->query("SELECT 1 FROM settings WHERE k='learn_seeded'")->fetch()) {
        learn_seed_courses($pdo);
        $pdo->exec("INSERT OR IGNORE INTO settings(k,v) VALUES('learn_seeded','1')");
        // Students who signed up before the learning portal existed already have a course: give each an enrolment record.
        foreach ($pdo->query("SELECT * FROM students WHERE course_id IS NOT NULL")->fetchAll() as $s) {
            if ($pdo->query("SELECT 1 FROM enrollments WHERE student_id=" . (int)$s['id'])->fetch()) continue;
            $act = in_array($s['status'], ['Enrolled', 'Completed'], true);
            $pdo->prepare("INSERT INTO enrollments(student_id,course_id,status,applied_at,started_at) VALUES(?,?,?,?,?)")
                ->execute([$s['id'], $s['course_id'], $act ? 'Active' : 'Pending', $s['created_at'], $act ? $s['created_at'] : null]);
            if ($act) $pdo->prepare("UPDATE students SET activated_at=COALESCE(activated_at,?) WHERE id=?")->execute([$s['created_at'], $s['id']]);
        }
    }
}
function learn_seed_courses(PDO $pdo): void {
    // The five original courses move to the 4-month scholarship format (tuition free during the scholarship period).
    $pdo->exec("UPDATE courses SET duration='4 months', months=4, fee=0, scholarship=1");
    $new = [
     ['Full Stack Development', 'layers', 'Build complete web applications, from the interface people click to the server and database behind it.',
      "Go from the fundamentals of the web to shipping complete, database-backed applications. You will build a portfolio of real projects and finish with a capstone you can show employers and clients.",
      "HTML, CSS and responsive design\nJavaScript (ES6+) and TypeScript basics\nReact for the front end\nNode.js and Express APIs\nDatabases: SQL and relational design\nAuthentication and security basics\nGit, GitHub and deployment\nCapstone: a full application, live on the internet",
      "A laptop with internet access\nNo prior coding experience required", 'Virtual', 'Beginner'],
     ['Data Analytics', 'chart', 'Turn raw data into clear answers and dashboards using Excel, SQL, Power BI and Python.',
      "Learn how organisations make decisions from data. You will clean, analyse and present data with the tools employers ask for and complete a capstone analysis on a real dataset.",
      "Excel for analysis (formulas, pivots, charts)\nSQL for querying databases\nData cleaning and preparation\nPower BI dashboards and reports\nPython basics for data (pandas)\nStatistics you actually use\nData storytelling and presentation\nCapstone: an end-to-end analysis and dashboard",
      "A laptop with internet access\nComfort with basic maths", 'Virtual', 'Beginner'],
     ['AI & Automation', 'spark', 'Use AI tools and automation to build chatbots, workflows and smarter ways of working.',
      "Learn to put modern AI to work. You will use large language models, build chat assistants and automate business processes, and finish with a working AI-powered tool.",
      "How large language models work\nWriting effective prompts\nBuilding a chat assistant\nConnecting AI to real data and tools\nWorkflow automation without heavy code\nResponsible and safe AI use\nMeasuring results and cost\nCapstone: an AI-powered tool for a real use case",
      "A laptop with internet access\nNo coding experience required (basic Python helps)", 'Virtual', 'Beginner'],
     ['IT Support & Microsoft 365 Administration', 'headset', 'Start an IT career: support users, manage devices and administer Microsoft 365.',
      "The fastest route into a technical role. You will learn to solve user problems, set up and secure devices and administer Microsoft 365, and prepare for the AZ-900 and MS-900 exams.",
      "Computer hardware, operating systems and troubleshooting\nNetworking basics (IP, DNS, Wi-Fi)\nHelp desk practice and ticketing\nMicrosoft 365 administration\nUsers, groups, licences and security\nDevice management with Intune\nAZ-900 and MS-900 exam preparation\nCapstone: set up and support a small business environment",
      "A laptop with internet access\nNo prior experience required", 'Virtual', 'Beginner'],
    ];
    $st = $pdo->prepare("INSERT OR IGNORE INTO courses(slug,title,icon,summary,description,outline,requirements,duration,mode,level,fee,start_info,active,sort,created_at,months,scholarship)
                         VALUES(?,?,?,?,?,?,?,?,?,?,0,'Cohort 1, 2027',1,?,?,4,1)");
    $sort = (int)$pdo->query("SELECT COALESCE(MAX(sort),0) FROM courses")->fetchColumn();
    foreach ($new as $c) { $sort++; $st->execute([slugify($c[0]), $c[0], $c[1], $c[2], $c[3], $c[4], $c[5], '4 months', $c[6], $c[7], $sort, now()]); }
}

/* ------------------------------------------------------------------ roles and scope */
function teach_level(): string {   // 'all' (super), 'view' (manager, moderator), 'own' (tutor), '' (no teaching access)
    $r = admin_user()['role'] ?? '';
    return $r === 'super_admin' ? 'all' : (in_array($r, ['manager', 'moderator'], true) ? 'view' : ($r === 'tutor' ? 'own' : ''));
}
function my_course_ids(): array {
    $u = admin_user(); if (!$u) return [];
    if (in_array(teach_level(), ['all', 'view'], true)) return array_map('intval', array_column(q("SELECT id FROM courses"), 'id'));
    return array_map('intval', array_column(q("SELECT course_id FROM tutor_courses WHERE admin_id=?", [$u['id']]), 'course_id'));
}
function require_teach(): void { if (teach_level() === '') deny(); }
/** May the signed-in staff member change content (work items, links) for this course? */
function can_edit_course(int $cid): bool {
    $l = teach_level();
    return $l === 'all' || ($l === 'own' && in_array($cid, my_course_ids(), true));
}
/** May they see this course's dashboard? */
function can_view_course(int $cid): bool { $l = teach_level(); return $l === 'all' || $l === 'view' || ($l === 'own' && in_array($cid, my_course_ids(), true)); }
/** May they edit the class schedule for this course? Super admin, moderator (all courses), tutor (own course). */
function can_edit_schedule(int $cid): bool {
    $r = admin_user()['role'] ?? '';
    return $r === 'super_admin' || $r === 'moderator' || ($r === 'tutor' && in_array($cid, my_course_ids(), true));
}
/** May they see this student's enrolment? A tutor only sees students assigned to them, and only on their own courses. */
function can_view_enrollment(array $en): bool {
    $l = teach_level();
    if ($l === 'all' || $l === 'view') return true;
    return $l === 'own' && (int)($en['tutor_id'] ?? 0) === (int)(admin_user()['id'] ?? -1) && in_array((int)$en['course_id'], my_course_ids(), true);
}
/** May they grade and write feedback for this enrolment? Super admin or the assigned tutor. */
function can_grade_enrollment(array $en): bool {
    $l = teach_level();
    return $l === 'all' || ($l === 'own' && can_view_enrollment($en));
}
function tutors_for_course(int $cid): array {
    return q("SELECT a.id,a.name FROM admins a JOIN tutor_courses t ON t.admin_id=a.id WHERE t.course_id=? AND a.active=1 AND a.role='tutor' ORDER BY a.name", [$cid]);
}

/* ------------------------------------------------------------------ student accounts */
function student_user(): ?array {
    static $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    $id = (int)($_SESSION['student']['id'] ?? 0);
    if ($id) { $cache = q1("SELECT * FROM students WHERE id=?", [$id]); if (!$cache || !$cache['password_hash'] || $cache['status'] === 'Withdrawn' || !empty($cache['self_deactivated'])) { $cache = null; unset($_SESSION['student']); } }
    return $cache;
}
function student_login(int $id): void {
    session_regenerate_id(true);
    $_SESSION['student'] = ['id' => $id];
    run("UPDATE students SET last_login=? WHERE id=?", [now(), $id]);
}
function require_student(): array {
    $u = student_user();
    if (!$u) { flash('Please sign in to your student dashboard.', 'err'); redirect('student-login.php'); }
    return $u;
}
/** Pages other than the profile and the payment prompt need a confirmed application fee. */
function require_active_student(): array {
    $u = require_student();
    if (!$u['activated_at']) { flash('Your dashboard unlocks once your application fee is confirmed.', 'err'); redirect('student-dash.php'); }
    return $u;
}
function student_initials(string $n): string {
    $p = preg_split('/\s+/', trim($n)); return strtoupper(mb_substr($p[0] ?? '?', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
}
function valid_url(string $u): bool { return (bool)preg_match('~^https?://[^\s<>"\']+$~i', $u) && strlen($u) <= 500; }

/* ------------------------------------------------------------------ enrolment, fee and activation */
function course_fee(array $course, bool $first): float {
    if (!$first) return max(0.0, (float)lcfg('app_fee_extra'));
    return $course['app_fee'] !== null && $course['app_fee'] !== '' ? max(0.0, (float)$course['app_fee']) : max(0.0, (float)lcfg('app_fee'));
}
function new_fee_invoice(int $studentId, int $enId, string $desc, float $amount): int {
    $iid = 0;
    insert_with_code('INV', 'invoices', 'invoice_no', function ($code) use (&$iid, $studentId, $enId, $desc, $amount) {
        $iid = run("INSERT INTO invoices(invoice_no,student_id,description,amount,issued_on,due_date,status,created_at,kind,enrollment_id) VALUES(?,?,?,?,?,?, 'Open', ?, 'application_fee', ?)",
            [$code, $studentId, $desc, $amount, date('Y-m-d'), date('Y-m-d', strtotime('+7 days')), now(), $enId]);
    });
    return $iid;
}
/** Creates the enrolment. With no fee to pay, it is activated straight away. Returns the enrolment id. */
function create_enrollment(int $studentId, array $course, ?string $route = null): int {
    $first = !(int)qv("SELECT COUNT(*) FROM enrollments WHERE student_id=?", [$studentId]);
    $direct = ($route ?? course_route($course)) === 'direct';   // normal paid enrolment: the invoice is the course fee, not the scholarship application fee
    $fee = $direct ? max(0.0, (float)$course['fee']) : course_fee($course, $first);
    $enId = run("INSERT INTO enrollments(student_id,course_id,status,cohort,applied_at,route) VALUES(?,?,?,?,?,?)", [$studentId, $course['id'], 'Pending', cohort_default_for_new(), now(), $direct ? 'direct' : 'scholarship']);
    if ($fee > 0) new_fee_invoice($studentId, $enId, ($direct ? 'Course fee: ' : 'Scholarship application fee: ') . $course['title'], $fee);
    // Nothing unlocks by itself: an admin must confirm the payment (or approve a fee-free application) first.
    return $enId;
}
function learn_mail(string $to, string $subject, string $headline, string $text, string $btn = '', string $path = 'student-dash.php', string $tone = 'info', string $pill = 'Scholarship'): void {
    $html = brand_mail_html($headline, $text, $btn, site_url($path), $tone, $pill, '', 'You are receiving this because you have an Empre Technologies student account.');
    $ok = brand_send_html($to, $subject, $html, $headline . "\n\n" . $text . ($btn ? "\n\n" . $btn . ': ' . site_url($path) : ''));
    log_mail($to, $subject, 'student', $ok ? 'sent' : 'failed', $html, $text);
}
/* ---------- reminding students to pay the application fee ----------
 * Only students whose dashboard is still locked and who still owe money are reminded. Anyone who has already submitted a
 * payment that is waiting to be confirmed is left alone: they have done their part. */
function pay_nudge_block(array $s, bool $email = false): string {
    if (!empty($s['activated_at']) || in_array((string)($s['status'] ?? ''), ['Enrolled', 'Completed', 'Withdrawn'], true)) return 'done';
    if (student_totals($s)['balance'] <= 0.004) return 'nofee';
    if ((int)qv("SELECT COUNT(*) FROM payments WHERE student_id=? AND status='Pending'", [$s['id']]) > 0) return 'pending';
    if ($email && !empty($s['pay_nudged_at']) && strtotime((string)$s['pay_nudged_at']) > time() - 12 * 3600) return 'recent';
    return '';
}
function pay_nudge_reason(string $why): string {
    return ['done' => 'This student is already enrolled, so there is nothing to remind.', 'nofee' => 'This student has nothing left to pay.',
            'pending' => 'This student has already sent a payment that is waiting for you to confirm it. Confirm it under Payments & receipts instead.',
            'recent' => 'A reminder was already emailed in the last 12 hours.'][$why] ?? 'This student cannot be reminded.';
}
function pay_nudge_fee_label(array $s): string { return student_plan((int)$s['id']) === 'Scholarship' ? 'application fee' : 'course fee'; }
function pay_nudge_text(array $s): string {
    $bal = money(max(0, student_totals($s)['balance'])); $fee = pay_nudge_fee_label($s);
    return "Your place at Empre Technologies Academy ({$s['course_title']}) is not complete yet. Your learning portal and dashboard unlock only after your $fee of $bal is paid and confirmed. It is the only way to be fully enrolled and start taking classes.";
}
/** Reminder email. Not sent twice within 12 hours, so a double click cannot spam anyone. */
function pay_nudge(int $id, string $by): bool {
    $s = q1("SELECT * FROM students WHERE id=?", [$id]); if (!$s || $s['email'] === '' || pay_nudge_block($s, true) !== '') return false;
    $first = explode(' ', trim((string)$s['name']))[0];
    learn_mail($s['email'], 'Reminder: pay your Empre ' . pay_nudge_fee_label($s) . ' to unlock your dashboard', 'Your dashboard is waiting, ' . $first,
        pay_nudge_text($s) . "\n\nWhat to do:\n1. Sign in to your student dashboard.\n2. Pay by bank transfer (the account details are on your dashboard).\n3. Submit your payment reference. We confirm it and unlock everything.", 'Sign in and pay', 'student-login.php', 'warn', 'Action needed');
    run("UPDATE students SET pay_nudged_at=?, pay_nudge_count=COALESCE(pay_nudge_count,0)+1, updated_at=? WHERE id=?", [now(), now(), $id]);
    log_act('student', $id, 'Reminder to pay the ' . pay_nudge_fee_label($s) . ' emailed by ' . $by);
    return true;
}
/** wa.me address with a short reminder. '' unless the student can be reminded and has a usable phone number. */
function pay_wa_url(array $s): string {
    $num = sch_wa_number((string)($s['phone'] ?? '')); if ($num === '' || pay_nudge_block($s) !== '') return '';
    $first = explode(' ', trim((string)$s['name']))[0];
    $msg = "*Hello $first!*\n\n" . pay_nudge_text($s) . "\n\nWhat to do:\n1. Sign in: " . site_url('student-login.php') . "\n2. Pay by bank transfer (the account details are on your dashboard).\n3. Submit your payment reference. We confirm it and unlock everything.\n\nReply here if you need any help.";
    return 'https://wa.me/' . $num . '?text=' . rawurlencode($msg);
}

/** Called when the application fee is confirmed (or waived): unlocks the student and starts the course clock. */
function learn_activate(int $enId, string $by): void {
    $en = q1("SELECT e.*, c.title ctitle, c.months FROM enrollments e JOIN courses c ON c.id=e.course_id WHERE e.id=?", [$enId]);
    if (!$en || $en['status'] === 'Active' || $en['status'] === 'Completed') return;
    $months = max(1, (int)($en['months'] ?: 4));
    run("UPDATE enrollments SET status='Active', started_at=?, ends_at=?, cohort=COALESCE(NULLIF(cohort,''),?) WHERE id=?", [now(), date('Y-m-d H:i:s', strtotime("+$months months")), lcfg('cohort_label'), $enId]);
    run("UPDATE students SET activated_at=COALESCE(activated_at,?), status='Enrolled', updated_at=? WHERE id=?", [now(), now(), $en['student_id']]);
    if (!$en['tutor_id']) { $t = tutors_for_course((int)$en['course_id']); if (count($t) === 1) run("UPDATE enrollments SET tutor_id=? WHERE id=?", [$t[0]['id'], $enId]); }
    log_act('student', (int)$en['student_id'], 'Activated for ' . $en['ctitle'] . ' by ' . $by);
    $s = q1("SELECT name,email FROM students WHERE id=?", [$en['student_id']]);
    if ($s) learn_mail($s['email'], ($en['route'] ?? '') === 'direct' ? 'Your Empre course is active: ' . $en['ctitle'] : 'Your Empre scholarship is active: ' . $en['ctitle'],
        'You are in, ' . explode(' ', $s['name'])[0] . '!',
        "Your payment has been confirmed and your student dashboard is now fully unlocked for {$en['ctitle']}.\n\nYou can now see your class schedule, download your assignments and upload your work for grading.", 'Open my dashboard', 'student-dash.php', 'good', 'Account active');
}
/** Normal (paid) courses unlock once the minimum first payment is confirmed; the scholarship application fee must be paid in full. */
function direct_min_amount(array $inv): float { return round((float)$inv['amount'] * max(1, min(100, (int)lcfg('direct_min_pct'))) / 100, 2); }
function direct_unlocked(array $inv): bool {
    $st = invoice_state($inv);
    if ($st['balance'] <= 0.004) return true;
    $route = (string)qv("SELECT route FROM enrollments WHERE id=?", [$inv['enrollment_id']]);
    return $route === 'direct' && $st['paid'] + 0.004 >= direct_min_amount($inv);
}
/** Hook for the payment screen: when an application-fee invoice is fully paid, activate its enrolment. */
function learn_on_payment_confirmed(int $studentId): void {
    foreach (q("SELECT * FROM invoices WHERE student_id=? AND kind='application_fee' AND enrollment_id IS NOT NULL AND status<>'Cancelled'", [$studentId]) as $inv)
        if (direct_unlocked($inv)) learn_activate((int)$inv['enrollment_id'], $_SESSION['admin']['name'] ?? 'System');
}
/** Second course rule: unlocks N days after the most recent course started, unless an admin forces it open or holds it. */
function second_course_state(array $s): array {
    $ov = $s['unlock_override'];
    if ($ov !== null && $ov !== '' && (int)$ov === 0) return ['ok' => false, 'date' => null, 'why' => 'An administrator has paused new course applications on your account. Please contact us.'];
    if ($ov !== null && $ov !== '' && (int)$ov === 1) return ['ok' => true, 'date' => null, 'why' => ''];
    if ((int)qv("SELECT COUNT(*) FROM enrollments WHERE student_id=? AND status='Pending'", [$s['id']]))
        return ['ok' => false, 'date' => null, 'why' => 'Finish your current application first: your application fee is not confirmed yet.'];
    $st = qv("SELECT MAX(started_at) FROM enrollments WHERE student_id=? AND started_at IS NOT NULL", [$s['id']]);
    if (!$st) return ['ok' => false, 'date' => null, 'why' => 'Your first course has not started yet.'];
    $days = max(0, (int)lcfg('unlock_days')); $at = strtotime($st . " +$days days");
    return ['ok' => time() >= $at, 'date' => date('Y-m-d', $at), 'why' => time() >= $at ? '' : 'You can apply for another course after ' . $days . ' days on your current one.'];
}

/* ------------------------------------------------------------------ work, progress and certificate */
function pass_mark(int $courseId): float {
    $v = qv("SELECT pass_mark FROM courses WHERE id=?", [$courseId]);
    return (float)(($v !== null && $v !== false && $v !== '') ? $v : lcfg('pass_mark'));
}
function learn_items(int $courseId, bool $publishedOnly = true): array {
    return q("SELECT * FROM work_items WHERE course_id=?" . ($publishedOnly ? ' AND published=1' : '') . " ORDER BY week, kind='capstone', due_date, id", [$courseId]);
}
function sub_pct(array $s, array $it): ?float { return $s['score'] === null || $s['score'] === '' ? null : round(100 * (float)$s['score'] / max(0.0001, (float)$it['max_score']), 1); }
/** Progress for one enrolment. Submitting the capstone takes it to 100%. */
function learn_progress(array $en): array {
    $items = learn_items((int)$en['course_id']);
    $subs = array_column(q("SELECT * FROM submissions WHERE enrollment_id=?", [$en['id']]), null, 'work_item_id');
    $pm = pass_mark((int)$en['course_id']);
    $posted = 0.0; $done = 0.0; $nSub = 0; $nGraded = 0; $nPass = 0; $nReq = 0; $reqPassed = 0; $sum = 0.0; $cap = null; $capSub = false; $capPass = false; $row = [];
    foreach ($items as $it) {
        $s = $subs[$it['id']] ?? null; $w = (float)$it['weight']; $posted += $w;
        $submitted = $s && in_array($s['status'], ['Submitted', 'Graded'], true);
        $pct = $s ? sub_pct($s, $it) : null;
        $graded = $s && $s['status'] === 'Graded' && $pct !== null; $passed = $graded && $pct >= $pm;
        if ($submitted) { $nSub++; $done += $w; }
        if ($graded) { $nGraded++; $sum += $pct; }
        if ($passed) $nPass++;
        if ((int)$it['required']) { $nReq++; if ($passed) $reqPassed++; }
        if ($it['kind'] === 'capstone') { $cap = $it; $capSub = $submitted; $capPass = $passed; }
        $row[$it['id']] = ['item' => $it, 'sub' => $s, 'submitted' => $submitted, 'graded' => $graded, 'passed' => $passed, 'pct' => $pct];
    }
    $pctDone = $posted > 0 ? min(100.0, 100 * $done / max(100.0, $posted)) : 0.0;
    if ($capSub) $pctDone = 100.0;
    $ready = $cap && $nReq > 0 && $reqPassed === $nReq && $capPass;
    return ['progress' => (int)round($pctDone), 'items' => $row, 'total' => count($items), 'submitted' => $nSub, 'graded' => $nGraded, 'passed' => $nPass,
            'avg' => $nGraded ? round($sum / $nGraded, 1) : null, 'cap' => $cap, 'cap_submitted' => $capSub, 'cap_passed' => $capPass, 'ready' => (bool)$ready, 'pass_mark' => $pm, 'posted_weight' => $posted];
}
/** After any grading: if everything required is passed, complete the course and issue the certificate number. */
function learn_check_complete(int $enId): void {
    $en = q1("SELECT * FROM enrollments WHERE id=?", [$enId]);
    if (!$en || $en['cert_no'] || $en['status'] !== 'Active') return;
    if (!learn_progress($en)['ready']) return;
    $code = insert_with_code('CERT', 'enrollments', 'cert_no', fn($c) => run("UPDATE enrollments SET cert_no=?, cert_issued_at=?, status='Completed', completed_at=? WHERE id=?", [$c, now(), now(), $enId]));
    run("UPDATE students SET updated_at=? WHERE id=?", [now(), $en['student_id']]);
    $s = q1("SELECT s.name,s.email,c.title FROM students s JOIN courses c ON c.id=? WHERE s.id=?", [$en['course_id'], $en['student_id']]);
    if ($s) learn_mail($s['email'], 'Your certificate is ready: ' . $s['title'], 'Congratulations, ' . explode(' ', $s['name'])[0] . '!',
        "Every assessment, assignment and your capstone project for {$s['title']} have been passed. Your certificate, signed by our CEO, is ready to download from your dashboard.", 'Download my certificate', 'student-dash.php', 'good', 'Certificate unlocked');
    log_act('student', (int)$en['student_id'], 'Certificate issued: ' . $code); badge_check_student((int)$en['student_id']);
}
function learn_enrollment_label(string $s): string { return $s; }

/* ------------------------------------------------------------------ certificate rendering */
function cert_text(string $tpl, array $v): string {
    return strtr($tpl, ['{name}' => $v['name'], '{course}' => $v['course'], '{start}' => $v['start'], '{end}' => $v['end'], '{cert_no}' => $v['no'], '{cohort}' => $v['cohort']]);
}
function cert_data(array $en): array {
    $s = q1("SELECT name FROM students WHERE id=?", [$en['student_id']]); $c = q1("SELECT title FROM courses WHERE id=?", [$en['course_id']]);
    return ['name' => $s['name'] ?? '', 'course' => $c['title'] ?? '', 'start' => dt($en['started_at'], 'j F Y'), 'end' => dt($en['completed_at'] ?: $en['ends_at'], 'j F Y'), 'no' => $en['cert_no'] ?: 'CERT-PREVIEW', 'cohort' => $en['cohort'] ?: '', 'date' => dt($en['cert_issued_at'] ?: now(), 'j F Y')];
}
/** The full certificate page (HTML, A4 landscape). Print it or "Save as PDF" from the browser. */
function cert_html(array $d, bool $preview = false): string {
    $sig = lcfg('ceo_sig');
    $sigImg = $sig && is_file(upload_dir() . '/' . $sig) ? '<img class="sig" alt="CEO signature" src="data:' . (UPLOAD_TYPES[strtolower(pathinfo($sig, PATHINFO_EXTENSION))][0] ?? 'image/png') . ';base64,' . base64_encode((string)file_get_contents(upload_dir() . '/' . $sig)) . '">' : '<div class="sig sigph">' . ($preview ? 'Signature appears here' : '') . '</div>';
    $logo = 'data:image/png;base64,' . base64_encode((string)@file_get_contents(__DIR__ . '/../assets/img/logo-full.png'));
    $verify = site_url('verify.php?c=' . urlencode($d['no']));
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Certificate ' . e($d['no']) . '</title><meta name="robots" content="noindex">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,500&display=swap" rel="stylesheet">
<style>@page{size:A4 landscape;margin:0}*{box-sizing:border-box;margin:0;padding:0}html,body{background:#e9e5e0}body{font-family:Poppins,Arial,sans-serif;color:#2a2727;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.bar{max-width:1123px;margin:14px auto;display:flex;gap:10px;justify-content:flex-end;padding:0 10px}.bar button,.bar a{background:#F77F00;color:#fff;border:0;border-radius:9px;padding:10px 18px;font:600 14px Poppins,Arial;cursor:pointer;text-decoration:none}.bar a{background:#373434}
.page{width:1123px;height:794px;margin:0 auto 24px;background:#fff;position:relative;overflow:hidden;box-shadow:0 10px 40px rgba(0,0,0,.15)}
.frame{position:absolute;inset:26px;border:2px solid #F77F00;border-radius:6px}.frame2{position:absolute;inset:36px;border:1px solid #f0cfa8;border-radius:4px}
.corner{position:absolute;width:260px;height:260px;border-radius:50%;background:radial-gradient(circle,#FFE6C7,transparent 70%);opacity:.9}.c1{left:-60px;top:-60px}.c2{right:-60px;bottom:-60px}
.in{position:absolute;inset:60px 90px;text-align:center;display:flex;flex-direction:column;align-items:center}
.logo{height:70px;margin-top:6px}h1{font:700 44px "Playfair Display",Georgia,serif;color:#373434;margin-top:14px;letter-spacing:.01em}
.sub{margin-top:16px;font-size:16px;color:#6c6663;letter-spacing:.04em}.name{font:italic 600 52px "Playfair Display",Georgia,serif;color:#F77F00;margin-top:10px;border-bottom:2px solid #f0cfa8;padding:0 40px 6px}
.body{margin-top:18px;font-size:17px;line-height:1.65;max-width:760px;color:#3f3a3a}.course{font-weight:700;color:#373434}
.foot{margin-top:auto;width:100%;display:flex;justify-content:space-between;align-items:flex-end;padding-bottom:6px}.col{text-align:center;min-width:220px}
.sig{height:64px;max-width:220px;object-fit:contain;display:block;margin:0 auto}.sigph{height:64px;color:#c9c2bb;font-size:12px;display:grid;place-items:end center}.line{border-top:1.5px solid #373434;margin:6px auto 4px;width:230px}
.col b{font-size:15px;display:block}.col span{font-size:12.5px;color:#6c6663}.seal{width:104px;height:104px;border-radius:50%;background:#F77F00;color:#fff;display:grid;place-items:center;text-align:center;font:700 12px/1.3 Poppins;letter-spacing:.06em;box-shadow:0 0 0 5px #fff,0 0 0 7px #F77F00;text-transform:uppercase}
.meta{position:absolute;left:0;right:0;bottom:46px;text-align:center;font-size:11.5px;color:#8a8380}.ft{margin-top:10px;padding-bottom:20px;font-size:11.5px;color:#8a8380}
@media print{html,body{background:#fff}.bar{display:none}.page{margin:0;box-shadow:none}}@media(max-width:1150px){.page{transform-origin:top left}}</style></head><body>
<div class="bar"><button onclick="window.print()">Download / Print PDF</button></div>
<div class="page"><div class="corner c1"></div><div class="corner c2"></div><div class="frame"></div><div class="frame2"></div>
<div class="in"><img class="logo" src="' . $logo . '" alt="Empre Technologies"><h1>' . e(cert_text(lcfg('cert_heading'), $d)) . '</h1><div class="sub">' . e(cert_text(lcfg('cert_sub'), $d)) . '</div>
<div class="name">' . e($d['name']) . '</div><p class="body">' . nl2br(e(cert_text(lcfg('cert_body'), $d))) . '</p>
<div class="foot"><div class="col">' . $sigImg . '<div class="line"></div>' . (lcfg('ceo_name') !== '' ? '<b>' . e(lcfg('ceo_name')) . '</b><span>' . e(lcfg('ceo_title')) . '</span>' : '<b>' . e(lcfg('ceo_title') ?: 'Chief Executive Officer') . '</b>') . '</div>
<div class="seal">Empre<br>Technologies<br>★</div><div class="col"><div style="height:64px;display:grid;place-items:end center;font:600 15px Poppins">' . e($d['date']) . '</div><div class="line"></div><b>Date issued</b><span>' . e($d['no']) . '</span></div></div>
<div class="ft">' . e(cert_text(lcfg('cert_footer'), $d)) . '</div></div>
<div class="meta">Verify this certificate at ' . e($verify) . '</div></div>' . ($preview ? '' : '<script>if(location.hash==="#print")setTimeout(function(){window.print()},500)</script>') . '</body></html>';
}

/* ------------------------------------------------------------------ student page furniture */
function money_or(string $v): string { return (float)$v > 0 ? money($v) : 'Free'; }
function student_photo_html(array $s, int $size = 64): string {
    if (!empty($s['photo'])) return '<img class="sd-av" style="width:' . $size . 'px;height:' . $size . 'px" src="student-file.php?t=photo&amp;v=' . substr(md5((string)$s['photo']), 0, 6) . '" alt="">';
    return '<span class="sd-av ph" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . (int)($size / 2.7) . 'px">' . e(student_initials($s['name'])) . '</span>';
}
function student_bar(array $s, string $active): void {
    $on = (bool)$s['activated_at'];
    $tabs = ['student-dash.php' => ['Overview', true], 'student-work.php' => ['Assignments', $on], 'student-courses.php' => ['Courses', $on], 'community.php' => ['💬 Community', $on], 'student-profile.php' => ['My profile', true]];
    echo '<section class="sd-top"><div class="container"><div class="sd-id">' . student_photo_html($s, 64) . '<div><h1>' . e($s['name']) . '</h1><p><b>' . e($s['student_code']) . '</b> · ' .
        ($on ? '<span class="sd-pill ok">Account active</span>' : '<span class="sd-pill warn">Payment needed</span>') . ' ' . student_plan_css() . student_plan_tag((int)$s['id']) . '</p></div>
      <a class="sd-out" href="student-logout.php">Sign out</a></div><nav class="sd-tabs" aria-label="Student dashboard">';
    foreach ($tabs as $f => [$label, $ok]) echo $ok ? '<a href="' . $f . '" class="' . ($active === $f ? 'on' : '') . '">' . e($label) . '</a>' : '<span class="lock" title="Unlocks when your application fee is confirmed">' . e($label) . ' 🔒</span>';
    echo '</nav></div></section>';
}
/** The enrolment being viewed: ?e=ID if it is the student's own, otherwise their most relevant one. */
function pick_enrollment(array $s, array $ens): ?array {
    $want = (int)($_GET['e'] ?? $_POST['e'] ?? 0);
    foreach ($ens as $e) if ((int)$e['id'] === $want) return $e;
    $best = null; foreach ($ens as $e) if (in_array($e['status'], ['Active', 'Completed'], true)) $best = $e;
    return $best ?? ($ens ? end($ens) : null);
}
function student_enrollments(int $sid): array {
    return q("SELECT e.*, c.title ctitle, c.slug cslug, c.months, c.icon, a.name tname FROM enrollments e JOIN courses c ON c.id=e.course_id LEFT JOIN admins a ON a.id=e.tutor_id WHERE e.student_id=? ORDER BY e.id", [$sid]);
}
function month_of(array $en): array {
    if (!$en['started_at']) return [0, (int)$en['months']];
    $m = (int)floor((time() - strtotime($en['started_at'])) / (30.44 * 86400)) + 1;
    return [max(1, min($m, (int)$en['months'])), (int)$en['months']];
}
function student_switcher(array $ens, array $sel, string $page): void {
    if (count($ens) < 2) return;
    echo '<div class="sd-sw"><span>Course:</span>';
    foreach ($ens as $e) echo '<a class="' . ((int)$e['id'] === (int)$sel['id'] ? 'on' : '') . '" href="' . $page . '?e=' . (int)$e['id'] . '">' . e($e['ctitle']) . '</a>';
    echo '</div>';
}

/** wa.me link for the academy WhatsApp number (stored as 0813… or +234… in Scholarship settings). */
function wa_number(): string {
    $n = preg_replace('/\D+/', '', (string)lcfg('whatsapp'));
    if ($n === '') return '';
    if ($n[0] === '0') $n = '234' . substr($n, 1);
    return $n;
}
function wa_link(string $msg): string { $n = wa_number(); return $n ? 'https://wa.me/' . $n . '?text=' . rawurlencode($msg) : ''; }
/** Staff who should be told when a student says they have paid. */
function billing_staff_emails(): array {
    $e = [NOTIFY_EMAIL];
    foreach (q("SELECT email FROM admins WHERE active=1 AND role IN ('super_admin','manager','billing') AND email<>''") as $r) $e[] = $r['email'];
    return array_values(array_unique($e));
}

/** 'Scholarship' while the student has a scholarship enrolment that is still running, otherwise 'Regular'. */
function student_plan(int $sid): string {
    $n = (int)qv("SELECT COUNT(*) FROM enrollments WHERE student_id=? AND COALESCE(route,'')<>'direct' AND status IN ('Pending','Active') AND (ends_at IS NULL OR ends_at='' OR ends_at>?)", [$sid, now()]);
    return $n ? 'Scholarship' : 'Regular';
}
function student_plan_tag(int $sid): string {
    $sch = student_plan($sid) === 'Scholarship';
    return '<span class="plan-tag ' . ($sch ? 'sch' : 'reg') . '">' . ($sch ? '🎓 Scholarship' : 'Regular') . '</span>';
}
function student_plan_css(): string {
    return '<style>.plan-tag{display:inline-block;padding:3px 11px;border-radius:99px;font-size:12px;font-weight:800;letter-spacing:.2px;vertical-align:middle}.plan-tag.sch{background:#F77F00;color:#fff}.plan-tag.reg{background:#ece7e1;color:#373434}</style>';
}
