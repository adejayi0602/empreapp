<?php
/**
 * Scholarship intake: apply -> assessment (instant score) -> admin review against the cut-off -> congratulation email with a private enrol link
 * -> account + portal -> application fee on the portal -> admin confirms -> portal unlocks. Support tickets handle retake requests.
 */
const SCH_SECTIONS = ['verbal' => 'Verbal', 'quantitative' => 'Quantitative', 'computer' => 'Computer', 'maths' => 'Mathematics'];
const SCH_DEFAULTS = [
    'dates_on' => '1', 'open_date' => '2026-12-23', 'close_date' => '2027-01-22', 'late_close_date' => '2027-01-30',
    'cutoff' => '40', 'minutes' => '60', 'per_section' => '15', 'mix_beg' => '40', 'mix_int' => '33', 'mix_dif' => '27', 'shuffle' => '1', 'link_days' => '15', 'apply_cap' => '500',
    'waitlist_url' => '', 'group_url' => 'https://chat.whatsapp.com/E77U9jOeeKe62JehFPU1zt', 'fallback' => 'direct', 'support_email' => 'empretechnologies@gmail.com', 'orientation' => '10 February 2027',
];
function sch(string $k): string {
    $v = qv("SELECT v FROM settings WHERE k=?", ['sch_' . $k]);
    return ($v !== false && $v !== null && $v !== '') ? (string)$v : (SCH_DEFAULTS[$k] ?? '');
}
/** The scholars WhatsApp group link. An empty setting means "use the default", so "none" is stored when an admin clears it on purpose. */
function sch_group_url(): string { $v = trim(sch('group_url')); return $v === 'none' ? '' : $v; }
function sch_set(string $k, string $v): void { save_setting('sch_' . $k, $v); }

function scholarship_schema(PDO $pdo): void {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS sch_applicants(id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, name TEXT, age INTEGER, sex TEXT, location TEXT, email TEXT, phone TEXT,
      course_id INTEGER, laptop INTEGER DEFAULT 0, internet INTEGER DEFAULT 0, status TEXT DEFAULT 'Applied', late INTEGER DEFAULT 0, akey TEXT,
      score REAL, correct INTEGER, total INTEGER, scored_at TEXT, attempts INTEGER DEFAULT 0, token TEXT, token_expires TEXT, invited_at TEXT, invites INTEGER DEFAULT 0,
      waitlisted_at TEXT, student_id INTEGER, enrolled_at TEXT, notes TEXT DEFAULT '', applied_at TEXT, updated_at TEXT);
    CREATE INDEX IF NOT EXISTS ix_sch_app_email ON sch_applicants(lower(email));
    CREATE INDEX IF NOT EXISTS ix_sch_app_token ON sch_applicants(token);
    CREATE TABLE IF NOT EXISTS sch_questions(id INTEGER PRIMARY KEY AUTOINCREMENT, course_id INTEGER, section TEXT, question TEXT, a TEXT, b TEXT, c TEXT, d TEXT, correct TEXT, active INTEGER DEFAULT 1, sort INTEGER DEFAULT 0);
    CREATE TABLE IF NOT EXISTS sch_attempts(id INTEGER PRIMARY KEY AUTOINCREMENT, applicant_id INTEGER, started_at TEXT, deadline TEXT, submitted_at TEXT, qids TEXT, answers TEXT DEFAULT '{}',
      correct INTEGER, total INTEGER, pct REAL, status TEXT DEFAULT 'In progress');
    CREATE TABLE IF NOT EXISTS sch_feedback(id INTEGER PRIMARY KEY AUTOINCREMENT, applicant_id INTEGER UNIQUE, data TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS sch_tickets(id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, applicant_id INTEGER, name TEXT, email TEXT, phone TEXT, kind TEXT, message TEXT,
      status TEXT DEFAULT 'Open', assigned_to INTEGER, reply TEXT DEFAULT '', created_at TEXT, updated_at TEXT);
    ");
    learn_add_cols($pdo, 'courses', ['assess_cutoff' => 'INTEGER']);
    learn_add_cols($pdo, 'enrollments', ['route' => "TEXT DEFAULT 'scholarship'"]);
    learn_add_cols($pdo, 'courses', ['enrol_override' => 'TEXT']);   // NULL = follow the master setting; 'scholarship' or 'direct' = this course decides for itself
    $pdo->exec("CREATE TABLE IF NOT EXISTS enrol_requests(id INTEGER PRIMARY KEY AUTOINCREMENT, requested_by TEXT, requested_by_id INTEGER, from_mode TEXT, to_mode TEXT, reason TEXT, status TEXT DEFAULT 'Pending', decided_by TEXT, decided_at TEXT, created_at TEXT)");
    if (!$pdo->query("SELECT 1 FROM settings WHERE k='enrol_override_migrated'")->fetch()) {   // one-time move from the old per-course tick box and the old pause switch
        $pdo->exec("UPDATE courses SET enrol_override='direct' WHERE scholarship=0");
        if ((string)$pdo->query("SELECT v FROM settings WHERE k='apply_open'")->fetchColumn() === '0') $pdo->exec("INSERT OR REPLACE INTO settings(k,v) VALUES('sch_master','off')");
        $pdo->exec("INSERT OR REPLACE INTO settings(k,v) VALUES('enrol_override_migrated','1')");
    }
    learn_add_cols($pdo, 'sch_questions', ['level' => "TEXT DEFAULT 'beginner'", 'scenario' => 'INTEGER DEFAULT 0']);
    learn_add_cols($pdo, 'sch_applicants', ['nudged_at' => 'TEXT', 'nudge_count' => 'INTEGER DEFAULT 0']);
    learn_add_cols($pdo, 'sch_applicants', ['consent_at' => 'TEXT', 'extra_minutes' => 'INTEGER DEFAULT 0', 'link_opened_at' => 'TEXT', 'referred' => 'INTEGER DEFAULT 0', 'referrer_name' => 'TEXT', 'exception' => 'INTEGER DEFAULT 0', 'exception_note' => 'TEXT', 'waitlist_mailed_at' => 'TEXT']);
    learn_add_cols($pdo, 'sch_attempts', ['perm' => 'TEXT', 'leaves' => 'INTEGER DEFAULT 0', 'declared_at' => 'TEXT']);
    if (!(int)$pdo->query("SELECT COUNT(*) FROM sch_questions")->fetchColumn()) {
        $st = $pdo->prepare("INSERT INTO sch_questions(course_id,section,question,a,b,c,d,correct,active,sort) VALUES(NULL,?,?,?,?,?,?,?,1,?)");
        foreach ((require __DIR__ . '/scholarship_bank.php') as $i => $r) {
            $pos = ($i * 7 + 3) % 4; $opts = [$r[3], $r[4], $r[5]]; array_splice($opts, $pos, 0, [$r[2]]);
            $st->execute([$r[0], $r[1], $opts[0], $opts[1], $opts[2], $opts[3], 'ABCD'[$pos], $i]);
        }
    }
    // one-time: add the intermediate and scenario questions next to the beginner ones already in the bank
    $done = $pdo->query("SELECT v FROM settings WHERE k='sch_bank2'")->fetchColumn();
    if (!$done) {
        $pdo->exec("UPDATE sch_questions SET level='beginner' WHERE level IS NULL OR level=''");
        $st = $pdo->prepare("INSERT INTO sch_questions(course_id,section,question,a,b,c,d,correct,active,sort,level,scenario) VALUES(NULL,?,?,?,?,?,?,?,1,?,'intermediate',?)");
        foreach ((require __DIR__ . '/scholarship_bank2.php') as $i => $r) {
            $pos = ($i * 5 + 1) % 4; $opts = [$r[3], $r[4], $r[5]]; array_splice($opts, $pos, 0, [$r[2]]);
            $st->execute([$r[0], $r[1], $opts[0], $opts[1], $opts[2], $opts[3], 'ABCD'[$pos], 1000 + $i, (int)$r[6]]);
        }
        $pdo->exec("INSERT INTO settings(k,v) VALUES('sch_bank2','1') ON CONFLICT(k) DO UPDATE SET v='1'");
    }
    // one-time: re-balance the bank to 120 beginner / 100 intermediate / 80 difficult (levels of the new questions only)
    if (!$pdo->query("SELECT v FROM settings WHERE k='sch_bank3b'")->fetchColumn() && $pdo->query("SELECT v FROM settings WHERE k='sch_bank3'")->fetchColumn()) {
        $st = $pdo->prepare("UPDATE sch_questions SET level=?, scenario=? WHERE section=? AND question=? AND sort>=2000");
        foreach ((require __DIR__ . '/scholarship_bank3.php') as $r) $st->execute([$r[6], (int)$r[7], $r[0], $r[1]]);
        $pdo->exec("INSERT INTO settings(k,v) VALUES('sch_bank3b','1') ON CONFLICT(k) DO UPDATE SET v='1'");
    }
    // one-time: the rest of the 300-question bank (beginner, intermediate and difficult)
    if (!$pdo->query("SELECT v FROM settings WHERE k='sch_bank3'")->fetchColumn()) {
        $st = $pdo->prepare("INSERT INTO sch_questions(course_id,section,question,a,b,c,d,correct,active,sort,level,scenario) VALUES(NULL,?,?,?,?,?,?,?,1,?,?,?)");
        foreach ((require __DIR__ . '/scholarship_bank3.php') as $i => $r) {
            $pos = ($i * 7 + 2) % 4; $opts = [$r[3], $r[4], $r[5]]; array_splice($opts, $pos, 0, [$r[2]]);
            $st->execute([$r[0], $r[1], $opts[0], $opts[1], $opts[2], $opts[3], 'ABCD'[$pos], 2000 + $i, $r[6], (int)$r[7]]);
        }
        // retire exact duplicate questions (the later copy is switched off, never deleted, so old attempts still grade)
        $pdo->exec("UPDATE sch_questions SET active=0 WHERE id NOT IN (SELECT MIN(id) FROM sch_questions GROUP BY lower(trim(question)))");
        $pdo->exec("INSERT INTO settings(k,v) VALUES('sch_bank3','1') ON CONFLICT(k) DO UPDATE SET v='1'"); $pdo->exec("INSERT INTO settings(k,v) VALUES('sch_bank3b','1') ON CONFLICT(k) DO UPDATE SET v='1'");
    }
    // one-time: exactly 300 active questions (60 per test = 15 per section) and 60 minutes, 40% cut-off
    if (!$pdo->query("SELECT v FROM settings WHERE k='sch_bank3c'")->fetchColumn() && $pdo->query("SELECT v FROM settings WHERE k='sch_bank3'")->fetchColumn()) {
        $pdo->exec("UPDATE sch_questions SET question='Which of these is the safest way to keep all your passwords?', a='On a sticky note on your monitor', b='In a reputable password manager', c='In a message sent to your friends', d='In a file called passwords on your desktop', correct='B', active=1, level='intermediate', scenario=0 WHERE active=0 AND question='Which of these is the strongest password?'");
        foreach (['per_section' => '15', 'minutes' => '60', 'cutoff' => '40'] as $k => $v) $pdo->exec("INSERT INTO settings(k,v) VALUES('sch_$k','$v') ON CONFLICT(k) DO UPDATE SET v='$v'");
        $pdo->exec("INSERT INTO settings(k,v) VALUES('sch_bank3c','1') ON CONFLICT(k) DO UPDATE SET v='1'");
    }
}

/* ---------- end-of-assessment feedback (all optional) ---------- */
const SCH_FB = [
    'difficulty' => ['How did you find the questions?', 'single', ['Too easy', 'About right', 'A bit challenging but fair', 'Too hard']],
    'clarity'    => ['How clear were the questions and instructions?', 'scale', ['1 = confusing', '5 = very clear']],
    'time_fit'   => ['Was the time enough?', 'single', ['Not enough time', 'About right', 'More than enough']],
    'platform'   => ['How was the assessment page on your device?', 'single', ['Smooth, no problems', 'Small problems', 'Big problems']],
    'reasons'    => ['Why are you interested in the scholarship? (pick any)', 'multi', ['Learn a new skill', 'Start a career in tech', 'Switch careers', 'Start earning', 'Improve my current job', 'Build my own business']],
    'comfort'    => ['How comfortable and confident do you feel about starting this programme?', 'scale', ['1 = not yet', '5 = very']],
    'support'    => ['What would make you feel most supported? (pick any)', 'multi', ['A mentor or tutor I can ask', 'A friendly WhatsApp community', 'Flexible class times', 'Help with data or equipment', 'Career guidance', 'Practical projects']],
    'recommend'  => ['How likely are you to recommend the Empre Technologies Scholarship to a friend?', 'nps', ['0 = not likely', '10 = very likely']],
    'improve'    => ['What is one thing we could do better?', 'text', []],
    'comment'    => ['Anything else you would like to tell us?', 'text', []],
];
/** Save one applicant's feedback. Returns false if nothing usable was answered or they already sent it. */
function sch_save_feedback(array $a, array $in): bool {
    if (q1("SELECT id FROM sch_feedback WHERE applicant_id=?", [$a['id']])) return false;
    $d = []; $any = false;
    foreach (SCH_FB as $k => [$label, $type, $opts]) {
        $x = $in[$k] ?? null;
        if ($type === 'single') $d[$k] = is_string($x) && in_array($x, $opts, true) ? $x : null;
        elseif ($type === 'multi') $d[$k] = array_values(array_intersect($opts, array_map('strval', (array)$x)));
        elseif ($type === 'scale') $d[$k] = is_string($x) && preg_match('/^[1-5]$/', $x) ? (int)$x : null;
        elseif ($type === 'nps') $d[$k] = is_string($x) && preg_match('/^(10|[0-9])$/', $x) ? (int)$x : null;
        else $d[$k] = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)$x), 0, 1000)) ?: null;
        if ($d[$k] !== null && $d[$k] !== []) $any = true;
    }
    if (!$any) return false;
    run("INSERT INTO sch_feedback(applicant_id,data,created_at) VALUES(?,?,?)", [$a['id'], json_encode($d, JSON_UNESCAPED_UNICODE), now()]);
    log_act('scholarship', (int)$a['id'], 'Feedback submitted');
    return true;
}

/* ---------- window, cap, cut-off ---------- */
function sch_count_applicants(): int { return (int)qv("SELECT COUNT(*) FROM sch_applicants"); }
/** state: off | before | open | late | closed | full */
function sch_window(): array {
    $cap = (int)sch('apply_cap');
    if ($cap > 0 && sch_count_applicants() >= $cap) return ['state' => 'full', 'msg' => 'We have received the maximum number of applications for this cohort. Please follow @empre_technologies for the next intake.'];
    $ov = sch_override();   // an admin's manual choice beats the dates until they switch back to the schedule
    if ($ov === 'open') return ['state' => 'open', 'msg' => 'Applications are open.'];
    if ($ov === 'closed') return ['state' => 'closed', 'msg' => 'Applications for this cohort have closed.'];
    if (sch('dates_on') === '1') {
        $t = date('Y-m-d'); $o = sch('open_date'); $c = sch('close_date'); $l = sch('late_close_date');
        if ($t < $o) return ['state' => 'before', 'msg' => 'Applications open on ' . dt($o, 'j F Y') . '.'];
        if ($t <= $c) return ['state' => 'open', 'msg' => 'Applications close on ' . dt($c, 'j F Y') . '.'];
        if ($t <= $l) return ['state' => 'late', 'msg' => 'Late registration is open until ' . dt($l, 'j F Y') . '.'];
        return ['state' => 'closed', 'msg' => 'Applications for this cohort have closed.'];
    }
    return ['state' => 'open', 'msg' => ''];
}
/** '' = follow the dates (automatic), 'open' = an admin opened it by hand, 'closed' = an admin closed it by hand. */
function sch_override(): string { $v = sch('override'); return in_array($v, ['open', 'closed'], true) ? $v : ''; }
function sch_set_override(string $to, string $by): void {
    $to = in_array($to, ['open', 'closed'], true) ? $to : ''; $from = sch_override();
    sch_set('override', $to);
    if ($from !== $to) log_act('settings', 0, 'Application portal set to ' . ($to === '' ? 'follow the schedule' : ($to === 'open' ? 'Open (manual)' : 'Closed (manual)')) . ' by ' . $by);
}
/** One line saying what happens next, for the admin panel. */
function sch_schedule_note(): string {
    if (sch_override() !== '') return 'Set by hand, so the dates are not being applied right now.';
    if (sch('dates_on') !== '1') return 'The dates are switched off, so the form stays open.';
    $w = sch_window()['state'];
    if ($w === 'before') return 'Opens automatically at 12:00 am on ' . dt(sch('open_date'), 'l j F Y') . '.';
    if ($w === 'open') return 'Closes automatically at the end of ' . dt(sch('close_date'), 'l j F Y') . ', then late registration runs to the end of ' . dt(sch('late_close_date'), 'j F Y') . '.';
    if ($w === 'late') return 'Late registration closes automatically at the end of ' . dt(sch('late_close_date'), 'l j F Y') . '.';
    return $w === 'full' ? 'The application limit has been reached.' : 'The schedule has finished.';
}
/** Counts of published courses by how they enrol right now: ['scholarship' => n, 'direct' => n, 'closed' => n, 'own' => courses with their own setting]. */
function enrol_counts(): array {
    $r = ['scholarship' => 0, 'direct' => 0, 'closed' => 0, 'own' => 0, 'total' => 0];
    foreach (active_courses() as $c) { $r[course_route($c)]++; $r['total']++; if (!empty($c['enrol_override'])) $r['own']++; }
    return $r;
}
/** Sets the master setting and records who did it. */
function enrol_set_master(string $to, string $by): void {
    $to = $to === 'off' ? 'off' : 'on'; $from = enrol_master();
    save_setting('sch_master', $to);
    if ($from !== $to) log_act('settings', 0, 'Master enrolment setting changed from ' . $from . ' to ' . $to . ' by ' . $by . ($to === 'on' ? ' (courses follow the scholarship)' : ' (courses follow normal paid enrolment)'));
}
/** The master setting: 'on' = every course is on the scholarship unless it says otherwise; 'off' = every course enrols normally unless it says otherwise. */
function enrol_master(): string { return (string)qv("SELECT v FROM settings WHERE k='sch_master'") === 'off' ? 'off' : 'on'; }
/** What a course is set to before dates and capacity are considered: its own override if it has one, otherwise the master setting. */
function course_mode(array $c): string {
    $o = $c['enrol_override'] ?? null;
    if ($o === 'scholarship' || $o === 'direct') return $o;
    return enrol_master() === 'on' ? 'scholarship' : 'direct';
}
/** How a course is enrolled right now: 'scholarship' (apply, assess, invited link), 'direct' (sign up and pay the course fee) or 'closed'.
 *  A scholarship course goes direct (or closed, per the fallback setting) once its application period has ended.
 *  Before the opening date and at the cap it stays scholarship. */
function course_route(array $c): string {
    if (course_mode($c) === 'direct') return 'direct';
    if (sch_window()['state'] === 'closed') return sch('fallback') === 'closed' ? 'closed' : 'direct';
    return 'scholarship';
}
/** True when at least one published course is currently on the scholarship route (used for site wording). */
function sch_is_live(): bool {
    static $v = null; if ($v !== null) return $v;
    $v = false; foreach (active_courses() as $c) if (course_route($c) === 'scholarship') { $v = true; break; }
    return $v;
}
/** A direct enrolment charges the course fee, so a course with no fee set cannot be self-enrolled. */
function course_direct_ready(array $c): bool { return (float)$c['fee'] > 0; }
/** The call-to-action for a course: [label, url, kind]. kind is scholarship | direct | contact | closed. */
function course_cta(array $c): array {
    $r = course_route($c);
    if ($r === 'scholarship') return ['Apply for the scholarship', 'scholarship-apply.php?c=' . $c['slug'], 'scholarship'];
    if ($r === 'closed') return ['Not enrolling right now', 'contact.php', 'closed'];
    if (!course_direct_ready($c)) return ['Contact us to enrol', 'contact.php', 'contact'];
    return ['Enrol now', 'enroll.php?c=' . $c['slug'], 'direct'];
}
function sch_cutoff(int $courseId): int {
    $c = qv("SELECT assess_cutoff FROM courses WHERE id=?", [$courseId]);
    return ($c !== false && $c !== null && $c !== '') ? max(0, min(100, (int)$c)) : max(0, min(100, (int)sch('cutoff')));
}
function sch_passed(array $a): bool { return $a['score'] !== null && $a['score'] !== '' && (float)$a['score'] >= sch_cutoff((int)$a['course_id']); }
function sch_by_key(string $k): ?array { return preg_match('/^[a-f0-9]{32}$/', $k) ? q1("SELECT * FROM sch_applicants WHERE akey=?", [$k]) : null; }
function sch_by_token(string $t): ?array { return preg_match('/^[a-f0-9]{40}$/', $t) ? q1("SELECT * FROM sch_applicants WHERE token=?", [$t]) : null; }
function sch_url(string $path): string { return site_url($path); }

/* ---------- applying ---------- */
function sch_create_applicant(array $v, bool $late): array {
    $akey = bin2hex(random_bytes(16)); $id = 0;
    $code = insert_with_code('APL', 'sch_applicants', 'code', function ($code) use ($v, $late, $akey, &$id) {
        $id = run("INSERT INTO sch_applicants(code,name,age,sex,location,email,phone,course_id,laptop,internet,late,akey,status,applied_at,updated_at,consent_at,referred,referrer_name) VALUES(?,?,?,?,?,?,?,?,1,1,?,?,?,?,?,?,?,?)",
            [$code, $v['name'], (int)$v['age'], $v['sex'], $v['location'], $v['email'], $v['phone'], (int)$v['course_id'], $late ? 1 : 0, $akey, 'Applied', now(), now(), now(), ($v['referred'] ?? '') === 'yes' ? 1 : 0, ($v['referred'] ?? '') === 'yes' ? ($v['referrer_name'] ?? '') : null]);
    });
    log_act('scholarship', $id, 'Application ' . $code . ' received');
    return ['id' => $id, 'code' => $code, 'akey' => $akey];
}
/** Can an admin still edit this applicant? Only until they have become a student. */
function sch_can_edit(array $a): bool { return ($a['status'] ?? '') !== 'Enrolled' && empty($a['student_id']); }
/** The course can change only before the assessment has been started, because the questions and cut-off depend on it. */
function sch_course_editable(array $a): bool { return $a['score'] === null && !q1("SELECT id FROM sch_attempts WHERE applicant_id=? LIMIT 1", [(int)$a['id']]); }
/** Validate and save an admin's correction to an applicant's details. Returns ['errors' => [field => text], 'changed' => [labels]]. */
function sch_edit_applicant(array $a, array $v, string $by): array {
    $err = []; $id = (int)$a['id'];
    if (!sch_can_edit($a)) return ['errors' => ['form' => 'This applicant has already become a student. Edit the student record instead.'], 'changed' => []];
    if (mb_strlen($v['name']) < 3 || !str_contains($v['name'], ' ')) $err['name'] = 'Enter the full name (first and last name).';
    if (!ctype_digit($v['age']) || (int)$v['age'] < 10 || (int)$v['age'] > 99) $err['age'] = 'Enter a valid age (10 to 99).';
    if (!in_array($v['sex'], SEXES, true)) $err['sex'] = 'Choose an option.';
    if (mb_strlen($v['location']) < 2) $err['location'] = 'Enter the location.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $err['email'] = 'Enter a valid email address.';
    elseif (q1("SELECT id FROM sch_applicants WHERE lower(email)=lower(?) AND id<>?", [$v['email'], $id])) $err['email'] = 'Another applicant already uses this email.';
    elseif (q1("SELECT id FROM students WHERE lower(email)=lower(?) AND password_hash IS NOT NULL AND id<>?", [$v['email'], (int)($a['student_id'] ?: 0)])) $err['email'] = 'A student account already uses this email.';
    if (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $v['phone'])) $err['phone'] = 'Enter a valid phone number.';
    $cid = (int)$a['course_id'];
    if (sch_course_editable($a) && ctype_digit($v['course_id']) && (int)$v['course_id'] !== $cid) { if (q1("SELECT id FROM courses WHERE id=?", [(int)$v['course_id']])) $cid = (int)$v['course_id']; else $err['course_id'] = 'Choose a course.'; }
    if ($err) return ['errors' => $err, 'changed' => []];
    $new = ['name' => $v['name'], 'age' => (int)$v['age'], 'sex' => $v['sex'], 'location' => $v['location'], 'email' => $v['email'], 'phone' => $v['phone'], 'course_id' => $cid, 'laptop' => $v['laptop'] ? 1 : 0, 'internet' => $v['internet'] ? 1 : 0];
    $labels = ['name' => 'name', 'age' => 'age', 'sex' => 'sex', 'location' => 'location', 'email' => 'email', 'phone' => 'phone', 'course_id' => 'course', 'laptop' => 'laptop', 'internet' => 'internet'];
    $changed = []; $notes = [];
    foreach ($new as $k => $val) if ((string)$a[$k] !== (string)$val) {
        $changed[] = $labels[$k];
        $notes[] = in_array($k, ['laptop', 'internet'], true) ? $labels[$k] . ' ' . ($val ? 'confirmed' : 'not confirmed')
            : ($k === 'course_id' ? 'course: ' . (q1("SELECT title FROM courses WHERE id=?", [(int)$a['course_id']])['title'] ?? '') . ' → ' . (q1("SELECT title FROM courses WHERE id=?", [$val])['title'] ?? '') : $labels[$k] . ': ' . $a[$k] . ' → ' . $val);
    }
    if (!$changed) return ['errors' => [], 'changed' => []];
    run("UPDATE sch_applicants SET name=?,age=?,sex=?,location=?,email=?,phone=?,course_id=?,laptop=?,internet=?,updated_at=? WHERE id=?", [$new['name'], $new['age'], $new['sex'], $new['location'], $new['email'], $new['phone'], $new['course_id'], $new['laptop'], $new['internet'], now(), $id]);
    if (array_intersect($changed, ['name', 'email', 'phone'])) {   // keep the duplicate check in step with the corrected details (the old, mistyped ones stop counting)
        run("DELETE FROM identity_keys WHERE kind='scholar' AND ref_id=? AND ktype IN ('e','p','n','i')", [$id]);
        $st = db()->prepare("INSERT INTO identity_keys(kind,ref_id,ktype,khash,created_at) VALUES(?,?,?,?,?)"); $seen = [];
        foreach (identity_signals(['name' => $new['name'], 'email' => $new['email'], 'phone' => $new['phone']], false) as [$t, $h]) { if (isset($seen[$t . $h])) continue; $seen[$t . $h] = 1; $st->execute(['scholar', $id, $t, $h, now()]); }
    }
    log_act('scholarship', $id, 'Details edited by ' . $by . ' (' . implode('; ', $notes) . ')');
    return ['errors' => [], 'changed' => $changed];
}
function sch_mail(string $to, string $subject, string $headline, string $text, string $btn = '', string $url = '', string $tone = 'info', string $pill = 'Scholarship'): bool {
    $html = brand_mail_html($headline, $text, $btn, $url, $tone, $pill, '', 'You are receiving this because you applied for the Empre Technologies Academy scholarship.');
    $ok = brand_send_html($to, $subject, $html, $headline . "\n\n" . $text . ($btn ? "\n\n" . $btn . ': ' . $url : ''));
    log_mail($to, $subject, 'scholarship', $ok ? 'sent' : 'failed', $html, $text);
    return (bool)$ok;
}
function sch_send_assess_link(array $a): void {
    $first = explode(' ', $a['name'])[0];
    sch_mail($a['email'], 'Your Empre scholarship assessment link (' . $a['code'] . ')', 'Application received, ' . $first,
        "Thank you for applying for the Empre Technologies Academy scholarship.\n\nYour application number is {$a['code']}. The next step is a short multiple-choice assessment of " . sch('minutes') . " minutes. You get one attempt, and your score appears as soon as you finish.\n\nBefore you start, make sure you have a working laptop or computer and a steady internet connection. Use the button below to start. Keep this email, because the same link lets you continue if your browser closes.",
        'Start my assessment', sch_url('assessment.php?k=' . $a['akey']));
}

/* ---------- reminding applicants who have not taken the assessment ---------- */
/** Only applicants still at "Applied" (assessment not started or finished) can be reminded. */
function sch_can_nudge(array $a): bool { return ($a['status'] ?? '') === 'Applied' && !empty($a['akey']); }
function sch_nudge_line(): string {
    return sch('dates_on') === '1' && sch_window()['state'] === 'open' ? "\n\nApplications close on " . dt(sch('close_date'), 'l j F Y') . "." : '';
}
/** Reminder email with the applicant's private assessment link. Not sent twice within 12 hours, so a double click cannot spam anyone. */
function sch_nudge(int $id, string $by): bool {
    $a = q1("SELECT a.*, c.title ctitle FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE a.id=?", [$id]);
    if (!$a || !sch_can_nudge($a)) return false;
    if (!empty($a['nudged_at']) && strtotime($a['nudged_at']) > time() - 12 * 3600) return false;
    $first = explode(' ', trim($a['name']))[0];
    $ok = sch_mail($a['email'], 'Reminder: take your Empre scholarship assessment (' . $a['code'] . ')', 'Your assessment is waiting, ' . $first,
        "You applied for the Empre Technologies Academy scholarship ({$a['ctitle']}), but you have not taken the assessment yet. Only applicants who complete it can be considered for a place.\n\nIt is a short multiple-choice assessment of " . sch('minutes') . " minutes. You get one attempt, and your score appears as soon as you finish. Use a steady internet connection.\n\nYour link is private to you, so please do not share it." . sch_nudge_line(),
        'Start my assessment', sch_url('assessment.php?k=' . $a['akey']));
    if ($ok) { run("UPDATE sch_applicants SET nudged_at=?, nudge_count=COALESCE(nudge_count,0)+1, updated_at=? WHERE id=?", [now(), now(), $id]); log_act('scholarship', $id, 'Reminder to take the assessment emailed by ' . $by); }
    return (bool)$ok;
}
/** wa.me address with a short reminder and the applicant's private assessment link. '' unless the applicant is still at Applied and has a usable number. */
function sch_wa_nudge_url(array $a): string {
    $num = sch_wa_number((string)$a['phone']); if ($num === '' || !sch_can_nudge($a)) return '';
    $course = q1("SELECT title FROM courses WHERE id=?", [(int)$a['course_id']]); $first = explode(' ', trim((string)$a['name']))[0];
    $msg = "*Hello $first!*\n\nYou applied for the Empre Technologies Academy scholarship (" . ($course['title'] ?? 'your course') . ") but you have not taken your assessment yet.\n\n"
        . "Please take it now so you can be considered for a place. It takes " . sch('minutes') . " minutes, you get one attempt, and you see your score straight away:\n" . sch_url('assessment.php?k=' . $a['akey'])
        . "\n\nUse a steady internet connection. The same link was emailed to you when you applied." . sch_nudge_line();
    return 'https://wa.me/' . $num . '?text=' . rawurlencode($msg);
}

/* ---------- questions and attempts ---------- */
function sch_pick_questions(array $a): array {
    $n = max(1, (int)sch('per_section')); $shuffle = sch('shuffle') !== '0'; $ids = [];
    $w = ['beginner' => max(0, (int)sch('mix_beg')), 'intermediate' => max(0, (int)sch('mix_int')), 'difficult' => max(0, (int)sch('mix_dif'))];
    if (array_sum($w) <= 0) $w = ['beginner' => 35, 'intermediate' => 40, 'difficult' => 25];
    // how many of each level per section (largest remainder, so the numbers always add up to $n)
    $tot = array_sum($w); $cnt = []; $rem = [];
    foreach ($w as $l => $x) { $cnt[$l] = (int)floor($n * $x / $tot); $rem[$l] = ($n * $x / $tot) - $cnt[$l]; }
    arsort($rem); foreach (array_keys($rem) as $l) { if (array_sum($cnt) >= $n) break; $cnt[$l]++; }
    foreach (array_keys(SCH_SECTIONS) as $sec) {
        $rows = q("SELECT id, level, scenario FROM sch_questions WHERE active=1 AND section=? AND (course_id IS NULL OR course_id=?) ORDER BY sort, id", [$sec, (int)$a['course_id']]);
        $pool = ['beginner' => [], 'intermediate' => [], 'difficult' => []];   // each: [scenario ids, other ids]
        foreach (array_keys($pool) as $l) $pool[$l] = [[], []];
        foreach ($rows as $r) { $l = isset($pool[$r['level']]) ? $r['level'] : 'beginner'; $pool[$l][(int)$r['scenario'] ? 0 : 1][] = (int)$r['id']; }
        if ($shuffle) foreach ($pool as &$p) { shuffle($p[0]); shuffle($p[1]); } unset($p);
        $pick = [];
        foreach ($cnt as $l => $k) {
            if ($k <= 0) continue;
            [$sc, $ot] = $pool[$l];
            $nsc = $l === 'beginner' ? 0 : min(count($sc), (int)ceil($k / 2));   // about half of the harder questions are scenarios
            $nsc = max($nsc, $k - count($ot)); $nsc = min($nsc, count($sc));
            $take = array_merge(array_slice($sc, 0, $nsc), array_slice($ot, 0, $k - $nsc));
            $pool[$l] = [array_slice($sc, $nsc), array_slice($ot, $k - $nsc)];
            $pick = array_merge($pick, $take);
        }
        if (count($pick) < $n) {   // a level ran short: top up from whatever is left, nearest level first
            $left = []; foreach (['intermediate', 'beginner', 'difficult'] as $l) $left = array_merge($left, $pool[$l][0], $pool[$l][1]);
            if ($shuffle) shuffle($left);
            $pick = array_merge($pick, array_slice($left, 0, $n - count($pick)));
        }
        foreach ($pick as $i) $ids[] = $i;
    }
    if ($shuffle) shuffle($ids);   // mix sections and levels, so each applicant sees a different order
    return $ids;
}
function sch_attempt(int $applicantId): ?array { return q1("SELECT * FROM sch_attempts WHERE applicant_id=? AND status IN ('In progress','Submitted') ORDER BY id DESC LIMIT 1", [$applicantId]); }
function sch_start_attempt(array $a): ?array {
    if (sch_attempt((int)$a['id'])) return sch_attempt((int)$a['id']);
    $ids = sch_pick_questions($a); if (!$ids) return null;
    $deadline = date('Y-m-d H:i:s', time() + 60 * (max(5, (int)sch('minutes')) + max(0, (int)($a['extra_minutes'] ?? 0))));   // extra_minutes: a reasonable adjustment granted by staff
    $perm = []; foreach ($ids as $qid) { $o = ['A', 'B', 'C', 'D']; shuffle($o); $perm[$qid] = implode('', $o); }   // each applicant sees the answer options in their own order
    run("INSERT INTO sch_attempts(applicant_id,started_at,deadline,qids,status,perm,declared_at) VALUES(?,?,?,?,'In progress',?,?)", [$a['id'], now(), $deadline, json_encode($ids), json_encode($perm), now()]);
    run("UPDATE sch_applicants SET status='Assessing', attempts=attempts+1, updated_at=? WHERE id=?", [now(), $a['id']]);
    return sch_attempt((int)$a['id']);
}
/** Records how many times the applicant left the test page. It is information for the reviewer, never an automatic penalty. */
function sch_note_leaves(array $att, int $n): void { if ($n > 0) run("UPDATE sch_attempts SET leaves=MAX(COALESCE(leaves,0),?) WHERE id=?", [min(999, $n), $att['id']]); }
/** Permanently deletes one applicant and everything held about them (their right to erasure). */
function sch_delete_applicant(int $id, string $by): void {
    $a = q1("SELECT code,email FROM sch_applicants WHERE id=?", [$id]); if (!$a) return;
    run("DELETE FROM sch_feedback WHERE applicant_id=?", [$id]); run("DELETE FROM sch_attempts WHERE applicant_id=?", [$id]); run("DELETE FROM sch_tickets WHERE applicant_id=?", [$id]); run("DELETE FROM sch_applicants WHERE id=?", [$id]);
    log_act('scholarship', $id, 'Applicant ' . $a['code'] . ' and all their assessment data deleted by ' . $by);
}
function sch_save_answers(array $att, array $posted): array {
    $ids = json_decode($att['qids'], true) ?: []; $cur = json_decode($att['answers'], true) ?: [];
    foreach ($ids as $qid) { $v = $posted[$qid] ?? null; if (is_string($v) && in_array($v, ['A', 'B', 'C', 'D'], true)) $cur[$qid] = $v; }
    return $cur;
}
/** Marks the attempt, stores the score and moves the applicant to Scored. Late posts beyond the grace window keep only what was already saved. */
function sch_finish_attempt(array $a, array $att, ?array $posted): void {
    if ($att['status'] !== 'In progress') return;
    $ans = json_decode($att['answers'], true) ?: [];
    if ($posted !== null && time() <= strtotime($att['deadline']) + 90) $ans = sch_save_answers($att, $posted);
    $ids = json_decode($att['qids'], true) ?: []; $ok = 0;
    foreach ($ids as $qid) { $q = q1("SELECT correct FROM sch_questions WHERE id=?", [$qid]); if ($q && ($ans[$qid] ?? '') === $q['correct']) $ok++; }
    $tot = count($ids); $pct = $tot ? round(100 * $ok / $tot, 1) : 0;
    run("UPDATE sch_attempts SET answers=?, submitted_at=?, correct=?, total=?, pct=?, status='Submitted' WHERE id=?", [json_encode($ans), now(), $ok, $tot, $pct, $att['id']]);
    run("UPDATE sch_applicants SET status=CASE WHEN status IN ('Invited','Enrolled','Waitlisted') THEN status ELSE 'Scored' END, score=?, correct=?, total=?, scored_at=?, updated_at=? WHERE id=?", [$pct, $ok, $tot, now(), now(), $a['id']]);
    log_act('scholarship', (int)$a['id'], "Assessment submitted: $ok/$tot ($pct%)");
}
/** Voids the current attempt so the applicant can sit the assessment again with a fresh question set. */
function sch_reopen(int $id, string $by): void {
    $a = q1("SELECT * FROM sch_applicants WHERE id=?", [$id]); if (!$a || $a['status'] === 'Enrolled') return;
    run("UPDATE sch_attempts SET status='Voided' WHERE applicant_id=? AND status IN ('In progress','Submitted')", [$id]);
    run("UPDATE sch_applicants SET status='Applied', score=NULL, correct=NULL, total=NULL, scored_at=NULL, token=NULL, token_expires=NULL, updated_at=? WHERE id=?", [now(), $id]);
    log_act('scholarship', $id, 'Assessment reopened by ' . $by);
    sch_mail($a['email'], 'Your Empre scholarship assessment is open again', 'Your assessment is open again',
        "We have reopened your assessment, {$a['code']}. You have one fresh attempt of " . sch('minutes') . " minutes.\n\nMake sure your internet connection is steady before you start.", 'Start my assessment', sch_url('assessment.php?k=' . $a['akey']));
}

/* ---------- invitations ---------- */
/** The opening congratulation sentence, shared by the email and the WhatsApp message. */
function sch_invite_lead(array $a, array $course): string {
    return !empty($a['exception']) || $a['score'] === null
        ? "Congratulations! Our team has selected you for the Empre Technologies Academy scholarship, and you have been offered a place on {$course['title']}. You do not need to take the assessment."
        : "Congratulations! You scored " . rtrim(rtrim(number_format((float)$a['score'], 1), '0'), '.') . "% in the Empre Technologies Academy scholarship assessment, and you have been selected for {$course['title']}.";
}
/** The body of the congratulation message, shared by the email and the WhatsApp message so they always say the same thing. $step1 is the first step, worded for the channel. */
function sch_invite_text(array $a, array $course, string $exp, string $step1, int $days): string {
    $fee = course_fee($course, true);
    $feeLine = $fee > 0 ? "Pay the application fee of " . money($fee) . " on the portal. Please pay only through the portal, after you sign in, using the bank details shown there. Your tuition is fully waived, and your portal unlocks once our team confirms your payment." : "Your tuition is fully waived, and our team will unlock your portal after you sign in.";
    $lead = sch_invite_lead($a, $course) . "\n\n";
    $grp = sch_group_url();
    return $lead
        . "Here is what to do next:\n$step1\n2. Sign in to your student portal.\n3. $feeLine\n\n"
        . ($grp !== '' ? "Please also join the Empre scholars WhatsApp group. It is where we share information and answer your questions:\n$grp\n\n" : '')
        . "This link is for you only and stays valid for $days days, until " . dt($exp, 'j F Y') . ". If it expires, contact us and we will send a new one.\n\n"
        . "Classes begin with an orientation on " . sch('orientation') . ". We are glad to have you.";
}
/** A phone number in the form wa.me needs (digits, with the country code). Nigerian 080... numbers become 23480...; returns '' if it cannot be used. */
function sch_wa_number(string $phone): string {
    $d = preg_replace('/\D+/', '', $phone);
    if (preg_match('/^0\d{10}$/', $d)) $d = '234' . substr($d, 1);
    elseif (preg_match('/^2340\d{10}$/', $d)) $d = '234' . substr($d, 4);
    return strlen($d) >= 10 && strlen($d) <= 15 ? $d : '';
}
/** Is the applicant's enrolment link still usable? */
function sch_invite_live(array $a): bool { return ($a['status'] ?? '') === 'Invited' && !empty($a['token']) && !empty($a['token_expires']) && strtotime((string)$a['token_expires']) >= time(); }
/** wa.me address that opens the applicant's WhatsApp chat with a short congratulation message that sends them to their email for the next steps, ready to send. '' if there is no live link or no usable number. */
function sch_wa_invite_url(array $a): string {
    $num = sch_wa_number((string)$a['phone']); $course = q1("SELECT * FROM courses WHERE id=?", [(int)$a['course_id']]);
    if ($num === '' || !$course || !sch_invite_live($a)) return '';
    $first = explode(' ', trim((string)$a['name']))[0]; $grp = sch_group_url();
    // Short on purpose: the enrolment link and the full steps go by email, so WhatsApp just congratulates and points them there.
    $msg = "*You are selected, $first!*\n\n" . sch_invite_lead($a, $course) . "\n\n"
        . "Please check your email (" . $a['email'] . ") for the next steps in your application. Look in your spam folder if you do not see it."
        . ($grp !== '' ? "\n\nPlease join the Empre scholars WhatsApp group. It is where we share information and answer your questions:\n$grp" : '');
    return 'https://wa.me/' . $num . '?text=' . rawurlencode($msg);
}
function sch_invite(int $id, string $by): bool {
    $a = q1("SELECT * FROM sch_applicants WHERE id=?", [$id]); if (!$a || $a['status'] === 'Enrolled') return false;
    $course = q1("SELECT * FROM courses WHERE id=?", [$a['course_id']]); if (!$course) return false;
    $token = bin2hex(random_bytes(20)); $days = max(1, (int)sch('link_days')); $exp = date('Y-m-d H:i:s', strtotime("+$days days"));
    run("UPDATE sch_applicants SET status='Invited', token=?, token_expires=?, invited_at=?, invites=invites+1, updated_at=? WHERE id=?", [$token, $exp, now(), now(), $id]);
    $first = explode(' ', $a['name'])[0];
    $text = sch_invite_text($a, $course, $exp, '1. Use the button below to complete your enrolment. Your details are already filled in. You only choose a password.', $days);
    $ok = sch_mail($a['email'], 'Congratulations! You have been selected: Empre scholarship (' . $a['code'] . ')', 'You are selected, ' . $first . '!', $text, 'Complete my enrolment', sch_url('enroll.php?t=' . $token), 'good');
    log_act('scholarship', $id, 'Congratulation email ' . ($ok ? 'sent' : 'FAILED') . ' by ' . $by);
    return true;
}
/** Exception: skip the assessment (for example a referred applicant) and invite them straight to enrol. */
function sch_exempt(int $id, string $by, string $note = ''): bool {
    $a = q1("SELECT * FROM sch_applicants WHERE id=?", [$id]); if (!$a || $a['status'] === 'Enrolled') return false;
    $why = $note !== '' ? $note : (!empty($a['referred']) ? 'Referred by ' . $a['referrer_name'] : 'Exempted by staff');
    run("UPDATE sch_applicants SET exception=1, exception_note=?, updated_at=? WHERE id=?", [$why, now(), $id]);
    log_act('scholarship', $id, 'Marked as Exception (' . $why . ') by ' . $by);
    return sch_invite($id, $by);
}
function sch_waitlist(int $id, string $by): bool {
    $a = q1("SELECT * FROM sch_applicants WHERE id=?", [$id]); if (!$a || in_array($a['status'], ['Enrolled', 'Invited'], true)) return false;
    run("UPDATE sch_applicants SET status='Waitlisted', waitlisted_at=?, updated_at=? WHERE id=?", [now(), now(), $id]);
    $url = trim(sch('waitlist_url')); $first = explode(' ', $a['name'])[0];
    $intro = $a['score'] === null ? "Thank you for applying for the Empre Technologies Academy scholarship. All places for this first intake are allocated, so you are on our waitlist." : "Thank you for taking the Empre Technologies Academy scholarship assessment. Your score was below the mark for this first intake, so you are on our waitlist.";
    $text = $intro . "\n\nWe will contact you if a place opens up or when the next intake is announced."
        . ($url !== '' ? "\n\nIn the meantime, join our WhatsApp group to get updates, tips and announcements." : '') . "\n\nKeep learning. Your effort already counts.";
    $sent = sch_mail($a['email'], 'Your Empre scholarship application: waitlist', 'You are on the waitlist, ' . $first, $text, $url !== '' ? 'Join the WhatsApp group' : '', $url, 'info');
    if ($sent) run("UPDATE sch_applicants SET waitlist_mailed_at=? WHERE id=?", [now(), $id]);
    log_act('scholarship', $id, 'Moved to waitlist by ' . $by . ($url === '' ? ' (no WhatsApp group link is set yet)' : ''));
    return true;
}
/** Send the waitlist email again (with the WhatsApp group link) to someone already on the waitlist. */
function sch_waitlist_resend(int $id, string $by): bool {
    $a = q1("SELECT status FROM sch_applicants WHERE id=?", [$id]); if (!$a || $a['status'] !== 'Waitlisted') return false;
    return sch_waitlist($id, $by . ' (resend)');
}

/* ---------- support tickets ---------- */
function sch_ticket_create(array $d): string {
    $id = 0;
    $code = insert_with_code('TKT', 'sch_tickets', 'code', function ($code) use ($d, &$id) {
        $id = run("INSERT INTO sch_tickets(code,applicant_id,name,email,phone,kind,message,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,'Open',?,?)",
            [$code, $d['applicant_id'] ?: null, $d['name'], $d['email'], $d['phone'], $d['kind'], $d['message'], now(), now()]);
    });
    $to = trim(sch('support_email')) ?: NOTIFY_EMAIL;
    send_mail($to, "Scholarship support request $code: {$d['kind']}", "New scholarship support request\n\nTicket: $code\nType: {$d['kind']}\nName: {$d['name']}\nEmail: {$d['email']}\nPhone: {$d['phone']}\nApplication no.: " . ($d['app_code'] ?: 'not given') . "\n\n{$d['message']}\n\nOpen it in the admin: " . sch_url('admin/support-tickets.php?id=' . $id), $d['email']);
    if (NOTIFY_EMAIL && strtolower(NOTIFY_EMAIL) !== strtolower($to)) send_mail(NOTIFY_EMAIL, "Scholarship support request $code", "A scholarship support request ($code) was submitted by {$d['name']}. Open it: " . sch_url('admin/support-tickets.php?id=' . $id));
    log_act('scholarship', (int)($d['applicant_id'] ?: 0), "Support request $code ({$d['kind']})");
    return $code;
}
function sch_wa_help_link(string $code = ''): string { return wa_link('Hello Empre Academy, I need help with my scholarship assessment' . ($code ? " ($code)." : '.')); }
function sch_status_badge(array $a): string {
    $s = $a['status'];
    if ($s === 'Invited' && $a['token_expires'] && strtotime($a['token_expires']) < time()) $s = 'Link expired';
    return badge($s) . (!empty($a['exception']) ? ' <span class="b b-pending" title="' . e((string)($a['exception_note'] ?? '')) . '">⭐ Exception</span>' : '');
}
