<?php
/**
 * Profiles, account security, badges and prizes.
 *   - Tutor sign-up, approval and tutor profiles
 *   - Two-step sign-in (authenticator app, TOTP) and recovery codes, for staff AND students
 *   - Self-deactivation (reversible by the owner; only an admin can delete permanently)
 *   - Achievement badges (grade bands + challenges), community activity, cohort prizes
 */

const BADGE_BANDS = [   // minimum % => [name, emoji, colour]
    100 => ['Perfect Score',     '🏆', '#F77F00'],
    90  => ['Diamond Scholar',   '💎', '#2B7BB9'],
    80  => ['Platinum Scholar',  '💠', '#5B6C8F'],
    70  => ['Gold Learner',      '🥇', '#C99A06'],
    60  => ['Silver Learner',    '🥈', '#8A8F98'],
    50  => ['Bronze Learner',    '🥉', '#B4713B'],
];
const SKILL_LEVELS = ['Beginner', 'Intermediate', 'Advanced', 'Expert'];
const TUTOR_PHOTO = ['png', 'jpg', 'jpeg'];
const COMMUNITY_POINTS = ['post' => 3, 'reply' => 2, 'reaction' => 1];

/* ------------------------------------------------------------------ schema */
function profile_schema(PDO $pdo): void {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS tutor_profile(admin_id INTEGER PRIMARY KEY REFERENCES admins(id) ON DELETE CASCADE, photo TEXT, about TEXT, phone TEXT, gender TEXT, dob TEXT, location TEXT, country TEXT DEFAULT 'Nigeria', linkedin TEXT, updated_at TEXT);
    CREATE TABLE IF NOT EXISTS tutor_history(id INTEGER PRIMARY KEY, admin_id INTEGER NOT NULL REFERENCES admins(id) ON DELETE CASCADE, kind TEXT NOT NULL, title TEXT, org TEXT, from_year TEXT, to_year TEXT, note TEXT);
    CREATE TABLE IF NOT EXISTS tutor_skills(id INTEGER PRIMARY KEY, admin_id INTEGER NOT NULL REFERENCES admins(id) ON DELETE CASCADE, kind TEXT NOT NULL, name TEXT NOT NULL, level TEXT DEFAULT '');
    CREATE TABLE IF NOT EXISTS tutor_certs(id INTEGER PRIMARY KEY, admin_id INTEGER NOT NULL REFERENCES admins(id) ON DELETE CASCADE, name TEXT NOT NULL, issuer TEXT, year TEXT, url TEXT);
    CREATE TABLE IF NOT EXISTS badges(id INTEGER PRIMARY KEY, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE, enrollment_id INTEGER, kind TEXT NOT NULL,
        name TEXT NOT NULL, emoji TEXT, pct REAL, submission_id INTEGER, challenge_id INTEGER, cohort TEXT DEFAULT '', note TEXT, awarded_by INTEGER, awarded_at TEXT);
    CREATE UNIQUE INDEX IF NOT EXISTS ux_badge_sub ON badges(submission_id) WHERE submission_id IS NOT NULL;
    CREATE UNIQUE INDEX IF NOT EXISTS ux_badge_chal ON badges(student_id, challenge_id) WHERE challenge_id IS NOT NULL;
    CREATE INDEX IF NOT EXISTS ix_badge_student ON badges(student_id);
    CREATE TABLE IF NOT EXISTS challenges(id INTEGER PRIMARY KEY, title TEXT NOT NULL, brief TEXT, course_id INTEGER, created_by INTEGER, badge_name TEXT, badge_emoji TEXT DEFAULT '🎯', due_date TEXT, active INTEGER DEFAULT 1, created_at TEXT);
    CREATE TABLE IF NOT EXISTS challenge_entries(id INTEGER PRIMARY KEY, challenge_id INTEGER NOT NULL REFERENCES challenges(id) ON DELETE CASCADE, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        enrollment_id INTEGER, proof TEXT, link TEXT, status TEXT DEFAULT 'Submitted', reviewer_note TEXT, reviewed_by INTEGER, reviewed_at TEXT, created_at TEXT, UNIQUE(challenge_id, student_id));
    CREATE TABLE IF NOT EXISTS password_resets(id INTEGER PRIMARY KEY, kind TEXT NOT NULL, user_id INTEGER NOT NULL, token_hash TEXT NOT NULL UNIQUE, expires_at TEXT NOT NULL, used_at TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS prizes(id INTEGER PRIMARY KEY, cohort TEXT DEFAULT '', category TEXT NOT NULL, student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE, title TEXT NOT NULL, note TEXT, awarded_by TEXT, awarded_at TEXT);
    ");
    learn_add_cols($pdo, 'admins', ['status' => "TEXT DEFAULT 'active'", 'phone' => 'TEXT', 'self_deactivated' => 'INTEGER DEFAULT 0', 'signup_at' => 'TEXT', 'approved_at' => 'TEXT', 'approved_by' => 'TEXT', 'signup_note' => 'TEXT', 'first_login_at' => 'TEXT',
        'totp_secret' => 'TEXT', 'totp_enabled' => 'INTEGER DEFAULT 0', 'totp_last' => 'INTEGER DEFAULT 0', 'recovery_codes' => 'TEXT']);
    learn_add_cols($pdo, 'badges', ['code' => 'TEXT', 'category' => 'TEXT']);
    learn_add_cols($pdo, 'challenges', ['category' => "TEXT DEFAULT 'Course'", 'creator_type' => "TEXT DEFAULT 'a'", 'status' => "TEXT DEFAULT 'live'", 'reviewed_by' => 'INTEGER', 'student_by' => 'INTEGER']);
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS ux_badge_code ON badges(student_id, code) WHERE code IS NOT NULL");
    $pdo->exec("UPDATE badges SET category='grade' WHERE category IS NULL AND kind='grade'; UPDATE badges SET category='challenge' WHERE category IS NULL AND kind='challenge'");
    learn_add_cols($pdo, 'students', ['instagram' => 'TEXT', 'facebook' => 'TEXT', 'x_handle' => 'TEXT', 'self_deactivated' => 'INTEGER DEFAULT 0', 'deactivated_at' => 'TEXT',
        'totp_secret' => 'TEXT', 'totp_enabled' => 'INTEGER DEFAULT 0', 'totp_last' => 'INTEGER DEFAULT 0', 'recovery_codes' => 'TEXT']);
    // one-time: give every grade already awarded its badge
    if (!$pdo->query("SELECT 1 FROM settings WHERE k='badges_backfilled'")->fetch()) {
        $pdo->exec("INSERT OR IGNORE INTO settings(k,v) VALUES('badges_backfilled','1')");
        foreach ($pdo->query("SELECT id FROM submissions WHERE status='Graded' AND score IS NOT NULL")->fetchAll() as $r) badge_sync_submission((int)$r['id'], $pdo);
    }
}

/* ------------------------------------------------------------------ small helpers */
function profile_upload_ok(string $field, array $allowed): array {
    [$file, $fname, $err] = store_upload($_FILES[$field] ?? null, $allowed);
    return [$file, $err === 'nofile' ? 'Choose a file first.' : $err];
}
function social_url(string $v, string $kind): string {   // accepts a full link or a handle
    $v = trim($v); if ($v === '') return '';
    if (preg_match('~^https?://~i', $v)) return $v;
    $h = ltrim($v, '@/ ');
    $base = ['instagram' => 'https://instagram.com/', 'x' => 'https://x.com/', 'facebook' => 'https://facebook.com/', 'linkedin' => 'https://linkedin.com/in/', 'github' => 'https://github.com/'][$kind] ?? '';
    return $base !== '' && preg_match('/^[A-Za-z0-9._-]{2,60}$/', $h) ? $base . $h : $v;
}
function progress_bar_html(int $pct, string $label = 'Profile complete'): string {
    $c = $pct >= 100 ? '#1A7F4B' : '#F77F00';
    return '<div class="pf-prog" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '" aria-label="' . e($label) . '" style="margin:6px 0 14px"><div style="display:flex;justify-content:space-between;font-weight:700;font-size:14px;margin-bottom:6px"><span>' . e($label) . '</span><span id="pfPct">' . $pct . '%' . ($pct >= 100 ? ' ✓' : '') . '</span></div>'
        . '<div style="height:12px;background:#ece7e2;border-radius:99px;overflow:hidden"><i style="display:block;height:100%;width:' . $pct . '%;background:' . $c . ';border-radius:99px;transition:width .4s"></i></div></div>';
}
function completeness_pct(array $items): int {
    $n = count($items); if (!$n) return 0; $d = 0; foreach ($items as $v) if ($v[1]) $d++;
    return (int)floor(100 * $d / $n);
}

/* ------------------------------------------------------------------ TOTP (RFC 6238) */
function b32_encode(string $bin): string {
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $o = '';
    foreach (str_split($bin) as $ch) $bits .= str_pad(decbin(ord($ch)), 8, '0', STR_PAD_LEFT);
    foreach (str_split($bits, 5) as $c) $o .= $a[bindec(str_pad($c, 5, '0'))];
    return $o;
}
function b32_decode(string $s): string {
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s)); $bits = '';
    foreach (str_split($s) as $ch) $bits .= str_pad(decbin(strpos($a, $ch)), 5, '0', STR_PAD_LEFT);
    $o = ''; foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $o .= chr(bindec($b));
    return $o;
}
function totp_at(string $secret, int $step): string {
    $h = hash_hmac('sha1', pack('N*', 0) . pack('N*', $step), b32_decode($secret), true);
    $o = ord($h[19]) & 15;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}
/** Returns the matching time step, or 0. */
function totp_match(string $secret, string $code, int $now = 0): int {
    $code = preg_replace('/\D/', '', $code); if (strlen($code) !== 6) return 0;
    $cur = intdiv($now ?: time(), 30);
    for ($d = -1; $d <= 1; $d++) if (hash_equals(totp_at($secret, $cur + $d), $code)) return $cur + $d;
    return 0;
}
function mfa_new_secret(): string { return b32_encode(random_bytes(20)); }
function mfa_uri(string $secret, string $account): string {
    return 'otpauth://totp/' . rawurlencode('Empre Technologies:' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode('Empre Technologies') . '&algorithm=SHA1&digits=6&period=30';
}
function mfa_make_recovery(): array {   // [plain codes, json of hashes]
    $plain = []; $hash = [];
    for ($i = 0; $i < 8; $i++) { $c = strtoupper(bin2hex(random_bytes(2)) . '-' . bin2hex(random_bytes(2))); $plain[] = $c; $hash[] = hash('sha256', $c); }
    return [$plain, json_encode($hash)];
}
function mfa_table(string $t): string { return in_array($t, ['admins', 'partners'], true) ? $t : 'students'; }
/** Checks an authenticator code or a one-time recovery code for this account. */
function mfa_check(string $table, int $id, string $input): bool {
    $table = mfa_table($table); $u = q1("SELECT totp_secret,totp_last,recovery_codes FROM $table WHERE id=?", [$id]); if (!$u || !$u['totp_secret']) return false;
    $step = totp_match((string)$u['totp_secret'], $input);
    if ($step && $step > (int)$u['totp_last']) { run("UPDATE $table SET totp_last=? WHERE id=?", [$step, $id]); return true; }   // each code works once
    $c = strtoupper(preg_replace('/\s+/', '', $input)); $list = json_decode((string)$u['recovery_codes'], true) ?: [];
    if (preg_match('/^[0-9A-F]{4}-[0-9A-F]{4}$/', $c)) { $h = hash('sha256', $c); $k = array_search($h, $list, true);
        if ($k !== false) { unset($list[$k]); run("UPDATE $table SET recovery_codes=? WHERE id=?", [json_encode(array_values($list)), $id]); return true; } }
    return false;
}
function mfa_enable(string $table, int $id, string $secret, string $code): ?array {
    $table = mfa_table($table); $step = totp_match($secret, $code); if (!$step) return null;
    [$plain, $json] = mfa_make_recovery();
    run("UPDATE $table SET totp_secret=?, totp_enabled=1, totp_last=?, recovery_codes=? WHERE id=?", [$secret, $step, $json, $id]);
    return $plain;
}
function mfa_disable(string $table, int $id): void { $table = mfa_table($table); run("UPDATE $table SET totp_secret=NULL, totp_enabled=0, totp_last=0, recovery_codes=NULL WHERE id=?", [$id]); }
function mfa_codes_left(array $u): int { return count(json_decode((string)($u['recovery_codes'] ?? ''), true) ?: []); }

/* ------------------------------------------------------------------ sign-in gate shared by staff and students */
/** Why this account cannot sign in at all (null = it may continue). */
function acct_block_reason(string $table, array $u): ?string {
    if ($table === 'admins') {
        $st = (string)($u['status'] ?? 'active');
        if ($st === 'pending') return 'Your tutor application is waiting for approval. We will email you as soon as it is approved. You cannot sign in until then.';
        if ($st === 'declined' && ($u['role'] ?? '') === 'staff') return 'Your request to join the Empre team was not approved. Please contact the Empre team if you have questions.';
        if ($st === 'declined') return 'Your tutor application was not approved. Please contact the Empre team if you have questions.';
        if ((int)$u['active'] !== 1 && !(int)($u['self_deactivated'] ?? 0)) return 'This account has been suspended. Please contact the Super Admin.';
    }
    return null;
}
function login_pre_set(string $table, array $u): void {
    $_SESSION['pre'] = ['t' => $table, 'id' => (int)$u['id'], 'at' => time(), 'mfa' => (int)($u['totp_enabled'] ?? 0) === 1, 'mfa_ok' => false, 'react' => (int)($u['self_deactivated'] ?? 0) === 1, 'react_ok' => false];
}
function login_pre(string $table): ?array {
    $p = $_SESSION['pre'] ?? null;
    if (!$p || $p['t'] !== $table || time() - (int)$p['at'] > 600) { unset($_SESSION['pre']); return null; }
    return $p;
}
/** 'mfa' | 'react' | 'done' | '' (nothing pending) */
function login_state(string $table): string {
    $p = login_pre($table); if (!$p) return '';
    if ($p['mfa'] && !$p['mfa_ok']) return 'mfa';
    if ($p['react'] && !$p['react_ok']) return 'react';
    return 'done';
}
function login_submit_code(string $table, string $code): bool {
    $p = login_pre($table); if (!$p) return false;
    $key = 'mfa:' . $table . ':' . $p['id'];
    if (throttled($key, 6, 600)) return false;
    if (mfa_check($table, (int)$p['id'], $code)) { $_SESSION['pre']['mfa_ok'] = true; return true; }
    throttle_hit($key); return false;
}
function login_mfa_locked(string $table): bool { $p = login_pre($table); return $p && throttled('mfa:' . $table . ':' . $p['id'], 6, 600); }

/* ------------------------------------------------------------------ tutor profile */
function tutor_profile(int $aid): array {
    $p = q1("SELECT * FROM tutor_profile WHERE admin_id=?", [$aid]);
    if (!$p) { run("INSERT OR IGNORE INTO tutor_profile(admin_id,updated_at) VALUES(?,?)", [$aid, now()]); $p = q1("SELECT * FROM tutor_profile WHERE admin_id=?", [$aid]); }
    return $p;
}
function tutor_items(int $aid): array {   // [label, done, tab anchor]
    $a = q1("SELECT * FROM admins WHERE id=?", [$aid]) ?: []; $p = tutor_profile($aid);
    $cnt = fn($t, $w = '') => (int)qv("SELECT COUNT(*) FROM $t WHERE admin_id=?$w", [$aid]);
    return [
        ['Profile picture', !empty($p['photo'])], ['Full name', mb_strlen(trim((string)($a['name'] ?? ''))) >= 3 && str_contains(trim((string)$a['name']), ' ')],
        ['About me', mb_strlen(trim((string)$p['about'])) >= 30], ['Phone number', trim((string)($p['phone'])) !== ''], ['Gender', trim((string)$p['gender']) !== ''],
        ['Date of birth', trim((string)$p['dob']) !== ''], ['Location', trim((string)$p['location']) !== ''],
        ['Education or work history', $cnt('tutor_history') > 0], ['Basic skills', $cnt('tutor_skills', " AND kind='skill'") > 0],
        ['Competence', $cnt('tutor_skills', " AND kind='competence'") > 0], ['Certification', $cnt('tutor_certs') > 0], ['LinkedIn profile', trim((string)$p['linkedin']) !== ''],
    ];
}
function tutor_photo_html(int $aid, int $size = 72): string {
    $p = q1("SELECT photo FROM tutor_profile WHERE admin_id=?", [$aid]); $n = (string)qv("SELECT name FROM admins WHERE id=?", [$aid]);
    if (!empty($p['photo'])) return '<img style="width:' . $size . 'px;height:' . $size . 'px;border-radius:50%;object-fit:cover" src="profile-file.php?id=' . $aid . '&amp;v=' . substr(md5((string)$p['photo']), 0, 6) . '" alt="">';
    return '<span style="width:' . $size . 'px;height:' . $size . 'px;border-radius:50%;background:#F77F00;color:#fff;display:inline-grid;place-items:center;font-weight:800;font-size:' . (int)($size / 2.6) . 'px">' . e(student_initials($n ?: '?')) . '</span>';
}

/* ------------------------------------------------------------------ tutor sign-up and approval */
function tutor_notify_new(int $aid): void {
    $a = q1("SELECT * FROM admins WHERE id=?", [$aid]); if (!$a) return;
    $cs = implode(', ', array_column(q("SELECT c.title FROM tutor_courses t JOIN courses c ON c.id=t.course_id WHERE t.admin_id=? ORDER BY c.title", [$aid]), 'title'));
    $body = "A new tutor has applied and is waiting for your approval.\n\nName: {$a['name']}\nEmail: {$a['email']}\nPhone: {$a['phone']}\nWants to teach: $cs\n" . ($a['signup_note'] ? "Note: {$a['signup_note']}\n" : '') . "\nReview and approve: " . site_url('admin/staff.php');
    $to = [NOTIFY_EMAIL]; foreach (q("SELECT email FROM admins WHERE active=1 AND role='super_admin' AND email<>''") as $r) $to[] = $r['email'];
    foreach (array_unique($to) as $t) send_mail($t, 'New tutor application: ' . $a['name'], $body);
}
function tutor_autoassign(): void {   // active students with no tutor on a course that has exactly one tutor go to that tutor
    foreach (q("SELECT id FROM courses") as $c) { $t = tutors_for_course((int)$c['id']); if (count($t) === 1) run("UPDATE enrollments SET tutor_id=? WHERE course_id=? AND tutor_id IS NULL AND status='Active'", [$t[0]['id'], $c['id']]); }
}
function tutor_approve(int $aid, string $by): bool {
    $a = q1("SELECT * FROM admins WHERE id=? AND status='pending'", [$aid]); if (!$a) return false;
    run("UPDATE admins SET status='active', active=1, approved_at=?, approved_by=? WHERE id=?", [now(), $by, $aid]);
    tutor_autoassign(); log_act('staff', $aid, 'Tutor application approved by ' . $by);
    $html = brand_mail_html('Welcome to the team, ' . explode(' ', $a['name'])[0] . '!', "Your tutor account has been approved and is now active. Sign in to manage your profile, your courses and your students.", 'Sign in', site_url('admin/login.php'), 'good', 'Tutor account approved', '', 'You are receiving this because you applied to teach at Empre Technologies Academy.');
    $ok = brand_send_html($a['email'], 'Your Empre tutor account is approved', $html, "Your tutor account has been approved. Sign in: " . site_url('admin/login.php'));
    log_mail($a['email'], 'Your Empre tutor account is approved', 'tutor', $ok ? 'sent' : 'failed', $html, 'Tutor approved');
    return true;
}
function tutor_decline(int $aid, string $by): bool {
    $a = q1("SELECT * FROM admins WHERE id=? AND status='pending'", [$aid]); if (!$a) return false;
    run("UPDATE admins SET status='declined', active=0 WHERE id=?", [$aid]); log_act('staff', $aid, 'Tutor application declined by ' . $by);
    send_mail($a['email'], 'Your Empre tutor application', "Hello {$a['name']},\n\nThank you for your interest in teaching with Empre Technologies Academy. We are unable to approve your application at this time.\n\nYou are welcome to contact us if you have any questions.");
    return true;
}

/* ------------------------------------------------------------------ staff sign-up and approval
 * A person who joins as staff gets the 'staff' access level: they can sign in and complete their own
 * profile, nothing else. An admin approves them by giving a real access level. */
function staff_notify_new(int $aid): void {
    $a = q1("SELECT * FROM admins WHERE id=?", [$aid]); if (!$a) return;
    $body = "Someone has joined as staff and is waiting for you to give them access.\n\nName: {$a['name']}\nEmail: {$a['email']}\nPhone: {$a['phone']}\n" . ($a['title'] ? "Job title: {$a['title']}\n" : '') . ($a['signup_note'] ? "Note: {$a['signup_note']}\n" : '') . "\nUntil you approve them they can only see their own profile.\nReview and approve: " . site_url('admin/staff.php');
    $to = [NOTIFY_EMAIL]; foreach (q("SELECT email FROM admins WHERE active=1 AND role='super_admin' AND email<>''") as $r) $to[] = $r['email'];
    foreach (array_unique($to) as $t) send_mail($t, 'New staff sign-up: ' . $a['name'], $body);
}
function staff_approve(int $aid, string $role, string $title, string $by): bool {
    $a = q1("SELECT * FROM admins WHERE id=? AND role='staff' AND status='active'", [$aid]);
    if (!$a || !isset(ROLES[$role]) || in_array($role, ['staff', 'super_admin'], true)) return false;
    run("UPDATE admins SET role=?, title=?, active=1, approved_at=?, approved_by=? WHERE id=?", [$role, $title !== '' ? $title : (string)$a['title'], now(), $by, $aid]);
    if ($role === 'tutor') tutor_autoassign();
    log_act('staff', $aid, 'Staff sign-up approved by ' . $by . ' · Access level: ' . role_label($role));
    $html = brand_mail_html('Welcome to the team, ' . explode(' ', $a['name'])[0] . '!', "Your staff account has been approved. Your access level is " . role_label($role) . ". Sign in to see what you can now do.", 'Sign in', site_url('admin/login.php'), 'good', 'Staff account approved', '', 'You are receiving this because you joined the Empre Technologies team.');
    $ok = brand_send_html($a['email'], 'Your Empre staff account is approved', $html, "Your staff account has been approved (" . role_label($role) . "). Sign in: " . site_url('admin/login.php'));
    log_mail($a['email'], 'Your Empre staff account is approved', 'staff', $ok ? 'sent' : 'failed', $html, 'Staff approved');
    return true;
}
function staff_decline(int $aid, string $by): bool {
    $a = q1("SELECT * FROM admins WHERE id=? AND role='staff' AND status='active'", [$aid]); if (!$a) return false;
    run("UPDATE admins SET status='declined', active=0 WHERE id=?", [$aid]); log_act('staff', $aid, 'Staff sign-up declined by ' . $by);
    send_mail($a['email'], 'Your Empre staff sign-up', "Hello {$a['name']},\n\nThank you for your interest in joining the Empre Technologies team. We are unable to approve your account at this time.\n\nYou are welcome to contact us if you have any questions.");
    return true;
}

/* ------------------------------------------------------------------ badges */
function badge_for_pct(float $pct): ?array {
    foreach (BADGE_BANDS as $min => $b) if ($pct + 1e-9 >= $min) return [$min, $b[0], $b[1], $b[2]];
    return null;
}
/** Create, change or remove the grade badge for one submission, based on its current score. */
function badge_sync_submission(int $subId, ?PDO $pdo = null): void {
    $pdo = $pdo ?: db();
    $s = $pdo->prepare("SELECT x.id, x.status, x.score, x.enrollment_id, w.max_score, w.title, e.student_id, e.cohort FROM submissions x JOIN work_items w ON w.id=x.work_item_id JOIN enrollments e ON e.id=x.enrollment_id WHERE x.id=?");
    $s->execute([$subId]); $r = $s->fetch(); if (!$r) return;
    $pdo->prepare("DELETE FROM badges WHERE submission_id=?")->execute([$subId]);
    if ($r['status'] !== 'Graded' || $r['score'] === null || $r['score'] === '') return;
    $pct = round(100 * (float)$r['score'] / max(0.0001, (float)$r['max_score']), 1);
    $b = badge_for_pct($pct); if (!$b) return;
    $pdo->prepare("INSERT OR IGNORE INTO badges(student_id,enrollment_id,kind,name,emoji,pct,submission_id,cohort,note,awarded_at,category) VALUES(?,?,?,?,?,?,?,?,?,?,'grade')")
        ->execute([$r['student_id'], $r['enrollment_id'], 'grade', $b[1], $b[2], $pct, $subId, (string)$r['cohort'], $r['title'], now()]);
}
function badge_award_challenge(int $challengeId, int $studentId, ?int $enId, ?int $by, string $note = ''): bool {
    $c = q1("SELECT * FROM challenges WHERE id=?", [$challengeId]); if (!$c) return false;
    $cohort = (string)($enId ? qv("SELECT cohort FROM enrollments WHERE id=?", [$enId]) : qv("SELECT cohort FROM enrollments WHERE student_id=? ORDER BY id DESC LIMIT 1", [$studentId]));
    $st = db()->prepare("INSERT OR IGNORE INTO badges(student_id,enrollment_id,kind,name,emoji,challenge_id,cohort,note,awarded_by,awarded_at,category) VALUES(?,?,?,?,?,?,?,?,?,?,'challenge')");
    $st->execute([$studentId, $enId, 'challenge', $c['badge_name'] ?: $c['title'], $c['badge_emoji'] ?: '🎯', $challengeId, $cohort, $note !== '' ? $note : $c['title'], $by, now()]);
    return $st->rowCount() > 0;
}
function student_badges(int $sid): array { return q("SELECT * FROM badges WHERE student_id=? ORDER BY awarded_at DESC, id DESC", [$sid]); }
function student_badge_count(int $sid): int { return (int)qv("SELECT COUNT(*) FROM badges WHERE student_id=?", [$sid]); }
/** Which challenges can this student see/enter? Their own courses' challenges plus all-course ones. */
function student_challenges(int $sid): array {
    return q("SELECT ch.*, c.title ctitle, (SELECT status FROM challenge_entries x WHERE x.challenge_id=ch.id AND x.student_id=?) entry_status,
              (SELECT reviewer_note FROM challenge_entries x WHERE x.challenge_id=ch.id AND x.student_id=?) entry_note,
              (SELECT winner FROM challenge_entries x WHERE x.challenge_id=ch.id AND x.student_id=?) entry_winner,
              (SELECT entry_id FROM challenge_votes v WHERE v.challenge_id=ch.id AND v.voter_id=?) my_vote
              FROM challenges ch LEFT JOIN courses c ON c.id=ch.course_id
              WHERE ch.active=1 AND ch.status='live' AND (ch.course_id IS NULL OR ch.course_id IN (SELECT course_id FROM enrollments WHERE student_id=? AND status IN ('Active','Completed')))
              AND (ch.student_by IS NULL OR ch.student_by<>?)
              ORDER BY ch.id DESC", [$sid, $sid, $sid, $sid, $sid, $sid]);
}
function can_review_challenge(array $c): bool {
    $u = admin_user(); if (!$u) return false;
    if ($u['role'] === 'super_admin' || (int)$c['created_by'] === (int)$u['id']) return true;
    if ($u['role'] !== 'tutor') return false;
    return !$c['course_id'] || in_array((int)$c['course_id'], my_course_ids(), true);   // general challenges: any tutor; course challenges: that course's tutors
}

/* ------------------------------------------------------------------ community activity and cohorts */
function student_cohort(int $sid): string { return (string)qv("SELECT cohort FROM enrollments WHERE student_id=? AND cohort<>'' ORDER BY id DESC LIMIT 1", [$sid]); }
function community_points(int $sid): array {
    $posts = (int)qv("SELECT COUNT(*) FROM posts WHERE who_type='s' AND who_id=? AND parent_id IS NULL AND deleted=0", [$sid]);
    $replies = (int)qv("SELECT COUNT(*) FROM posts WHERE who_type='s' AND who_id=? AND parent_id IS NOT NULL AND deleted=0", [$sid]);
    $react = (int)qv("SELECT COUNT(*) FROM reactions WHERE who_type='s' AND who_id=?", [$sid]);
    return ['posts' => $posts, 'replies' => $replies, 'reactions' => $react, 'points' => $posts * COMMUNITY_POINTS['post'] + $replies * COMMUNITY_POINTS['reply'] + $react * COMMUNITY_POINTS['reaction']];
}
/** Everyone in a cohort ranked by community activity. pct = share of all the cohort's activity. */
function cohort_activity(string $cohort): array {
    $ids = array_map('intval', array_column(q("SELECT DISTINCT e.student_id FROM enrollments e WHERE e.cohort=? AND e.status IN ('Active','Completed')", [$cohort]), 'student_id'));
    $rows = []; $tot = 0;
    foreach ($ids as $id) { $p = community_points($id); $n = (string)qv("SELECT name FROM students WHERE id=?", [$id]); $rows[] = ['student_id' => $id, 'name' => $n] + $p; $tot += $p['points']; }
    foreach ($rows as &$r) $r['pct'] = $tot > 0 ? round(100 * $r['points'] / $tot, 1) : 0.0; unset($r);
    usort($rows, fn($a, $b) => [$b['points'], $a['name']] <=> [$a['points'], $b['name']]);
    return $rows;
}
function cohort_badge_board(string $cohort): array {
    $ids = array_map('intval', array_column(q("SELECT DISTINCT e.student_id FROM enrollments e WHERE e.cohort=? AND e.status IN ('Active','Completed')", [$cohort]), 'student_id'));
    $rows = [];
    foreach ($ids as $id) $rows[] = ['student_id' => $id, 'name' => (string)qv("SELECT name FROM students WHERE id=?", [$id]), 'badges' => student_badge_count($id), 'grade' => (int)qv("SELECT COUNT(*) FROM badges WHERE student_id=? AND kind='grade'", [$id]), 'activity' => (int)qv("SELECT COUNT(*) FROM badges WHERE student_id=? AND kind='activity'", [$id]), 'challenge' => (int)qv("SELECT COUNT(*) FROM badges WHERE student_id=? AND kind='challenge'", [$id])];
    usort($rows, fn($a, $b) => [$b['badges'], $a['name']] <=> [$a['badges'], $b['name']]);
    return $rows;
}
function student_prizes(int $sid): array { return q("SELECT * FROM prizes WHERE student_id=? ORDER BY id DESC", [$sid]); }

/* ------------------------------------------------------------------ student profile completeness */
function student_items(array $s): array {
    $soc = trim((string)($s['linkedin'] ?? '')) . trim((string)($s['github'] ?? '')) . trim((string)($s['instagram'] ?? '')) . trim((string)($s['facebook'] ?? '')) . trim((string)($s['x_handle'] ?? ''));
    return [
        ['Profile picture', !empty($s['photo'])], ['Full name', mb_strlen(trim((string)$s['name'])) >= 3 && str_contains(trim((string)$s['name']), ' ')], ['About me', mb_strlen(trim((string)($s['bio'] ?? ''))) >= 30],
        ['Phone number', trim((string)$s['phone']) !== ''], ['Gender', in_array($s['sex'] ?? '', SEXES, true)], ['Date of birth', trim((string)($s['dob'] ?? '')) !== ''],
        ['Address or location', trim((string)($s['address'] ?? '')) !== '' || trim((string)($s['state'] ?? '')) !== ''], ['Current occupation', trim((string)($s['occupation'] ?? '')) !== ''],
        ['Education or work history', (int)qv("SELECT COUNT(*) FROM student_history WHERE student_id=?", [$s['id']]) > 0], ['A social media link', $soc !== ''],
    ];
}

/* ------------------------------------------------------------------ account security (password, two-step sign-in, deactivate) */
/** Handles a POST from a security panel. $table is 'admins' or 'students'. Returns [type 'ok'|'err', message, ?recovery codes, ?signed out]. */
function security_post(string $table, array $row, int $minPw): array {
    $table = mfa_table($table); $id = (int)$row['id']; $act = post('action', 20); $sk = 'mfa_secret_' . $table;
    $needPw = fn() => password_verify((string)($_POST['current'] ?? ''), (string)$row['password_hash']);
    switch ($act) {
    case 'password':
        if (!$needPw()) return ['err', 'Your current password is not correct.'];
        $n = (string)($_POST['new'] ?? ''); if (strlen($n) < $minPw) return ['err', "The new password must be at least $minPw characters."];
        if ($n !== ($_POST['new2'] ?? '')) return ['err', 'The new passwords do not match.'];
        if ($n === (string)($_POST['current'] ?? '')) return ['err', 'Choose a password that is different from the current one.'];
        run("UPDATE $table SET password_hash=? WHERE id=?", [password_hash($n, PASSWORD_DEFAULT), $id]);
        return ['ok', 'Password changed.'];
    case 'mfa_start':
        if ((int)$row['totp_enabled']) return ['err', 'Two-step sign-in is already on.'];
        $_SESSION[$sk] = mfa_new_secret(); return ['ok', 'Scan the code with your authenticator app, then enter the 6-digit code to finish.'];
    case 'mfa_cancel': unset($_SESSION[$sk]); return ['ok', 'Setup cancelled.'];
    case 'mfa_confirm':
        $sec = (string)($_SESSION[$sk] ?? ''); if ($sec === '') return ['err', 'Start the setup again.'];
        if (throttled('mfaset:' . $table . $id, 8, 600)) return ['err', 'Too many tries. Please wait a few minutes.'];
        $codes = mfa_enable($table, $id, $sec, (string)($_POST['code'] ?? ''));
        if (!$codes) { throttle_hit('mfaset:' . $table . $id); return ['err', 'That code is not correct. Make sure your phone clock is right and try the newest code.']; }
        unset($_SESSION[$sk]); return ['ok', 'Two-step sign-in is now ON. Save your recovery codes below.', $codes];
    case 'mfa_off':
        if (!$needPw()) return ['err', 'Enter your current password to turn off two-step sign-in.'];
        mfa_disable($table, $id); return ['ok', 'Two-step sign-in is now OFF.'];
    case 'mfa_codes':
        if (!$needPw()) return ['err', 'Enter your current password to make new recovery codes.'];
        if (!(int)$row['totp_enabled']) return ['err', 'Turn on two-step sign-in first.'];
        [$plain, $json] = mfa_make_recovery(); run("UPDATE $table SET recovery_codes=? WHERE id=?", [$json, $id]);
        return ['ok', 'New recovery codes created. The old ones no longer work.', $plain];
    case 'deactivate':
        if (!$needPw()) return ['err', 'Enter your current password to deactivate your account.'];
        if ($table === 'admins') {
            if ($row['role'] === 'super_admin') return ['err', 'A Super Admin account cannot be deactivated here. Ask another Super Admin.'];
            run("UPDATE admins SET active=0, self_deactivated=1 WHERE id=?", [$id]); log_act('staff', $id, 'Account deactivated by its owner');
            unset($_SESSION['admin']);
        } else {
            run("UPDATE students SET self_deactivated=1, deactivated_at=? WHERE id=?", [now(), $id]); log_act('student', $id, 'Account deactivated by the student');
            unset($_SESSION['student']);
        }
        return ['ok', 'Your account has been deactivated. Sign in again whenever you want to reactivate it.', null, true];
    }
    return ['err', 'Unknown action.'];
}
/** The security panel. $v = 'admin' or 'student' (markup differs a little). */
function security_panel_html(string $table, array $row, string $v, ?array $codes, int $minPw, string $accountLabel): string {
    $a = $v === 'admin'; $card = $a ? 'card' : 'sd-card'; $f = $a ? 'f' : 'field'; $b = $a ? 'btn' : 'btn btn-primary'; $bs = $a ? 'btn sm ghost' : 'btn btn-outline-dark sm'; $bd = $a ? 'btn sm danger' : 'btn btn-outline-dark sm';
    $csrf = csrf_field(); $secret = (string)($_SESSION['mfa_secret_' . mfa_table($table)] ?? ''); $on = (int)$row['totp_enabled'] === 1;
    $pw = fn($name, $label, $ac) => '<div class="' . $f . '"><label for="' . $name . '">' . e($label) . '</label><input id="' . $name . '" name="' . $name . '" type="password" autocomplete="' . $ac . '" required></div>';
    $o = '<div class="' . $card . '" id="pw"><h' . ($a ? 3 : 2) . '>Change password</h' . ($a ? 3 : 2) . '><form method="post">' . $csrf . '<input type="hidden" name="action" value="password">' . $pw('current', 'Current password', 'current-password')
        . '<div class="' . ($a ? 'row' : 'form-row') . '"><div class="' . $f . '"><label for="new">New password <small class="muted">(at least ' . $minPw . ' characters)</small></label><input id="new" name="new" type="password" minlength="' . $minPw . '" autocomplete="new-password" required></div>'
        . '<div class="' . $f . '"><label for="new2">Confirm new password</label><input id="new2" name="new2" type="password" minlength="' . $minPw . '" autocomplete="new-password" required></div></div><button class="' . $b . '">Change password</button></form></div>';
    $o .= '<div class="' . $card . '" id="mfa"><h' . ($a ? 3 : 2) . '>Two-step sign-in (MFA) ' . ($on ? '<span class="b b-active" style="font-size:12px;margin-left:6px">ON</span>' : '<span class="b b-pending" style="font-size:12px;margin-left:6px">OFF</span>') . '</h' . ($a ? 3 : 2) . '>';
    if ($codes) {
        $o .= '<div class="' . ($a ? 'flash ok' : 'alert ok') . '"><b>Save these recovery codes now.</b> Each works once if you lose your phone. They will not be shown again.</div><div id="rcodes" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px;font-family:monospace;font-size:16px;margin:10px 0">';
        foreach ($codes as $c) $o .= '<code style="background:#f4f0ec;padding:8px 10px;border-radius:8px;text-align:center">' . e($c) . '</code>';
        $o .= '</div>';
    }
    if ($on) {
        $o .= '<p class="muted">Your account asks for a code from your authenticator app each time you sign in. Recovery codes left: <b>' . mfa_codes_left($row) . '</b>.</p>'
            . '<form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">' . $csrf . '<div class="' . $f . '" style="margin:0"><label for="mc">Current password</label><input id="mc" name="current" type="password" autocomplete="current-password" required></div>'
            . '<button class="' . $bs . '" name="action" value="mfa_codes">Make new recovery codes</button><button class="' . $bd . '" name="action" value="mfa_off" data-confirm-msg="Turn off two-step sign-in?">Turn off</button></form>';
    } elseif ($secret !== '') {
        $uri = mfa_uri($secret, $accountLabel);
        $o .= '<p>1. Open an authenticator app (Google Authenticator, Microsoft Authenticator, Authy…) and scan this code.</p><div id="mfaQr" style="background:#fff;display:inline-block;padding:10px;border:1px solid #e5dfd9;border-radius:12px" data-uri="' . e($uri) . '"></div>'
            . '<p class="muted small">Cannot scan? Enter this key by hand: <code id="mfaKey" style="font-size:15px;letter-spacing:.08em;word-break:break-all">' . e(trim(chunk_split($secret, 4, ' '))) . '</code></p>'
            . '<p>2. Enter the 6-digit code the app shows.</p><form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">' . $csrf . '<div class="' . $f . '" style="margin:0"><label for="mcode">6-digit code</label><input id="mcode" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" required></div>'
            . '<button class="' . $b . '" name="action" value="mfa_confirm">Turn on</button><button class="' . $bs . '" name="action" value="mfa_cancel" formnovalidate>Cancel</button></form>'
            . '<script src="' . ($a ? '../' : '') . 'assets/js/qrcode.js"></script><script>(function(){var el=document.getElementById("mfaQr");if(!el||typeof qrcode==="undefined")return;var q=qrcode(0,"M");q.addData(el.dataset.uri);q.make();el.innerHTML=q.createSvgTag(5,0)})();</script>';
    } else {
        $o .= '<p class="muted">Add a second step to your sign-in. After your password, you enter a 6-digit code from an authenticator app on your phone. This keeps your account safe even if someone learns your password.</p>'
            . '<form method="post">' . $csrf . '<button class="' . $b . '" name="action" value="mfa_start">Set up two-step sign-in</button></form>';
    }
    $o .= '</div>';
    $o .= '<div class="' . $card . '" id="deact"><h' . ($a ? 3 : 2) . '>Deactivate my account</h' . ($a ? 3 : 2) . '><p class="muted">Deactivating signs you out and hides your account until you sign in again and choose <b>Reactivate</b>. Nothing is deleted. Only an Empre administrator can delete an account permanently.</p>'
        . '<form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end" data-confirm="Deactivate your account now?">' . $csrf . '<div class="' . $f . '" style="margin:0"><label for="dc">Current password</label><input id="dc" name="current" type="password" autocomplete="current-password" required></div>'
        . '<button class="' . $bd . '" name="action" value="deactivate">Deactivate my account</button></form></div>';
    return $o;
}

/* ------------------------------------------------------------------ the badge catalogue (one uniform system) */
const BADGE_CATS = ['grade' => ['Grades', '#F77F00', 'Earned for the score on every graded assignment or assessment'], 'course' => ['Course activities', '#2B9348', 'Earned for how you work through your course'],
                    'community' => ['Community', '#7B2CBF', 'Earned for taking part in the Empre community'], 'challenge' => ['Challenges', '#C2185B', 'Earned by completing or winning challenges, academic or everyday life'],
                    'weekly' => ['Weekly & cohort stars', '#0B7285', 'Earned by being the Face of Empre Academy of the week, or the cohort champion or runner-up']];
const BADGE_CATALOG = [   // code => [category, name, emoji, how it is earned, tier]
    'course_first_step'  => ['course', 'First Step',          '👣', 'Submit your first assignment or assessment', 1],
    'course_punctual'    => ['course', 'Punctual',            '⏰', 'Submit 3 pieces of work on or before their due dates', 2],
    'course_hard_worker' => ['course', 'Hard Worker',         '💼', 'Submit 5 pieces of work', 2],
    'course_task_master' => ['course', 'Task Master',         '🧰', 'Submit 10 pieces of work', 3],
    'course_honour_roll' => ['course', 'Honour Roll',         '📜', 'Average 80% or more across at least 3 graded works', 3],
    'course_capstone'    => ['course', 'Capstone Builder',    '🏗️', 'Submit your capstone project', 3],
    'course_graduate'    => ['course', 'Graduate',            '🎓', 'Earn your course certificate', 4],
    'comm_first_post'    => ['community', 'First Hello',          '👋', 'Make your first post in the community', 1],
    'comm_starter'       => ['community', 'Conversation Starter', '🗣️', 'Make 5 posts', 2],
    'comm_helper'        => ['community', 'Helpful Replier',      '🤝', 'Write 10 replies or comments', 2],
    'comm_reactor'       => ['community', 'Cheerleader',          '📣', 'Give 25 reactions', 2],
    'comm_star'          => ['community', 'Community Star',       '🌟', 'Reach 50 community activity points', 3],
    'comm_legend'        => ['community', 'Community Legend',     '👑', 'Reach 150 community activity points', 4],
];
const CHALLENGE_CATEGORIES = ['Course', 'Wellness & Health', 'Love & Relationships', 'Career & Money', 'Faith & Purpose', 'Creativity & Fun', 'Kindness & Community', 'Personal Growth', 'Other'];
const MFA_GRACE_DAYS = 5;

/** Awards every activity badge the student has now earned. Safe to call as often as you like. */
function badge_check_student(int $sid): int {
    $have = array_column(q("SELECT code FROM badges WHERE student_id=? AND code IS NOT NULL", [$sid]), 'code', 'code'); $new = [];
    $subs = (int)qv("SELECT COUNT(*) FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id WHERE e.student_id=? AND x.submitted_at IS NOT NULL", [$sid]);
    $punct = (int)qv("SELECT COUNT(*) FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id JOIN work_items w ON w.id=x.work_item_id WHERE e.student_id=? AND x.submitted_at IS NOT NULL AND w.due_date IS NOT NULL AND w.due_date<>'' AND date(x.submitted_at)<=date(w.due_date)", [$sid]);
    $gr = q("SELECT x.score, w.max_score FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id JOIN work_items w ON w.id=x.work_item_id WHERE e.student_id=? AND x.status='Graded' AND x.score IS NOT NULL", [$sid]);
    $avg = $gr ? array_sum(array_map(fn($r) => 100 * (float)$r['score'] / max(0.0001, (float)$r['max_score']), $gr)) / count($gr) : 0;
    $cap = (int)qv("SELECT COUNT(*) FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id JOIN work_items w ON w.id=x.work_item_id WHERE e.student_id=? AND w.kind='capstone' AND x.submitted_at IS NOT NULL", [$sid]);
    $grad = (int)qv("SELECT COUNT(*) FROM enrollments WHERE student_id=? AND cert_no IS NOT NULL", [$sid]);
    $cm = community_points($sid);
    $earned = ['course_first_step' => $subs >= 1, 'course_punctual' => $punct >= 3, 'course_hard_worker' => $subs >= 5, 'course_task_master' => $subs >= 10, 'course_honour_roll' => count($gr) >= 3 && $avg >= 80, 'course_capstone' => $cap >= 1, 'course_graduate' => $grad >= 1,
               'comm_first_post' => $cm['posts'] >= 1, 'comm_starter' => $cm['posts'] >= 5, 'comm_helper' => $cm['replies'] >= 10, 'comm_reactor' => $cm['reactions'] >= 25, 'comm_star' => $cm['points'] >= 50, 'comm_legend' => $cm['points'] >= 150];
    $cohort = student_cohort($sid); $n = 0;
    foreach ($earned as $code => $yes) {
        if (!$yes || isset($have[$code])) continue; $c = BADGE_CATALOG[$code];
        $st = db()->prepare("INSERT OR IGNORE INTO badges(student_id,kind,name,emoji,code,category,cohort,note,awarded_at) VALUES(?,'activity',?,?,?,?,?,?,?)"); $st->execute([$sid, $c[1], $c[2], $code, $c[0], $cohort, $c[3], now()]); $n += $st->rowCount();
    }
    return $n;
}
function badge_rarity(int $holders, int $students): array {   // [label, css class]
    $share = $students > 0 ? 100 * $holders / $students : 0;
    return $holders === 0 ? ['Unclaimed', 'r-none'] : ($share >= 40 ? ['Common', 'r-common'] : ($share >= 10 ? ['Rare', 'r-rare'] : ['Epic', 'r-epic']));
}
function badge_holders(string $key, string $val): int {
    $col = ['name' => 'name', 'code' => 'code', 'challenge' => 'challenge_id'][$key]; return (int)qv("SELECT COUNT(DISTINCT student_id) FROM badges WHERE $col=?", [$val]);
}
function badge_colour(array $b): string {   // every badge has one colour: category colour, or a unique one for each challenge
    $cat = $b['category'] ?? ($b['kind'] === 'activity' ? 'course' : $b['kind']);
    if ($cat === 'challenge' && !empty($b['challenge_id'])) return 'hsl(' . (((int)$b['challenge_id'] * 47) % 360) . ' 62% 42%)';
    return BADGE_CATS[$cat][1] ?? '#F77F00';
}
/** One uniform medal. $b needs name, emoji, category|kind; $earned=false shows it locked. */
function medal_html(array $b, bool $earned = true, string $sub = '', string $rarity = ''): string {
    $col = badge_colour($b); $cat = $b['category'] ?? ($b['kind'] === 'activity' ? 'course' : $b['kind']);
    return '<div class="medal' . ($earned ? '' : ' locked') . '" style="--mc:' . e($col) . '" title="' . e(BADGE_CATS[$cat][0] ?? '') . '"><span class="medal-disc"><span class="medal-e">' . e((string)$b['emoji']) . '</span></span><b>' . e((string)$b['name']) . '</b>'
        . ($sub !== '' ? '<small>' . e($sub) . '</small>' : '') . ($rarity !== '' ? '<small class="rar ' . e($rarity) . '">' . e(['r-none' => 'Unclaimed', 'r-common' => 'Common', 'r-rare' => 'Rare', 'r-epic' => 'Epic'][$rarity] ?? '') . '</small>' : '') . ($earned ? '' : '<small class="lk">🔒 Locked</small>') . '</div>';
}

/* ------------------------------------------------------------------ forgotten passwords */
function pw_reset_url(string $kind, string $token): string { return site_url(($kind === 'admins' ? 'admin/reset-password' : 'student-reset') . '?t=' . $token); }
/** Creates a one-hour reset link and emails it. Always returns quietly so the page never reveals whether an email is registered. */
function pw_reset_request(string $table, string $email, bool $loggedIn = false): void {
    $table = mfa_table($table); $email = strtolower(trim($email));
    $key = 'pwreset:' . $table . ':' . $email; if (!$loggedIn && (throttled($key, 3, 3600) || throttled('pwreset:ip:' . client_ip(), 10, 3600))) return;
    throttle_hit($key); throttle_hit('pwreset:ip:' . client_ip());
    $u = $table === 'admins' ? q1("SELECT id,name,email,status,active,self_deactivated FROM admins WHERE lower(email)=?", [$email]) : q1("SELECT id,name,email,status FROM students WHERE lower(email)=? AND password_hash IS NOT NULL ORDER BY id DESC LIMIT 1", [$email]);
    if (!$u) return;
    if ($table === 'admins' && ($u['status'] ?? 'active') !== 'active') return;   // pending or declined tutors have nothing to reset yet
    $token = bin2hex(random_bytes(24));
    run("UPDATE password_resets SET used_at=? WHERE kind=? AND user_id=? AND used_at IS NULL", [now(), $table, $u['id']]);
    run("INSERT INTO password_resets(kind,user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?,?)", [$table, $u['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), now()]);
    $first = explode(' ', trim($u['name']))[0]; $url = pw_reset_url($table, $token);
    $html = brand_mail_html('Reset your password', "Hello $first,\n\nWe received a request to reset the password for your Empre account. Use the button below to choose a new one. The link works once and expires in one hour.\n\nIf you did not ask for this, you can ignore this email. Your password will not change.", 'Choose a new password', $url, 'info', 'Password reset', '', 'You are receiving this because a password reset was requested for your Empre account.');
    $ok = brand_send_html($u['email'], 'Reset your Empre password', $html, "Reset your password (valid for one hour): $url");
    log_mail($u['email'], 'Reset your Empre password', 'reset', $ok ? 'sent' : 'failed', $html, 'Password reset link');
}
function pw_reset_find(string $table, string $token): ?array {
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) return null;
    $r = q1("SELECT * FROM password_resets WHERE kind=? AND token_hash=? AND used_at IS NULL AND expires_at>?", [mfa_table($table), hash('sha256', $token), now()]);
    return $r ?: null;
}
function pw_reset_apply(array $r, string $new): void {
    $t = mfa_table($r['kind']); run("UPDATE $t SET password_hash=? WHERE id=?", [password_hash($new, PASSWORD_DEFAULT), $r['user_id']]);
    run("UPDATE password_resets SET used_at=? WHERE kind=? AND user_id=?", [now(), $r['kind'], $r['user_id']]);
    log_act($t === 'admins' ? 'staff' : 'student', (int)$r['user_id'], 'Password reset using an emailed link');
}

/* ------------------------------------------------------------------ MFA must be switched on within 5 days (tutors) */
function mfa_deadline(array $u): ?int {   // timestamp, or null when it does not apply / is already on
    if (($u['role'] ?? '') !== 'tutor' || (int)($u['totp_enabled'] ?? 0) === 1) return null;
    $start = (string)(($u['first_login_at'] ?? '') ?: ''); if ($start === '') return time() + MFA_GRACE_DAYS * 86400;   // clock starts at the first sign-in
    return strtotime($start) + MFA_GRACE_DAYS * 86400;
}
function mfa_days_left(array $u): ?int { $d = mfa_deadline($u); return $d === null ? null : max(0, (int)ceil(($d - time()) / 86400)); }
/** Called on every admin page: after the grace period a tutor must set up MFA before doing anything else. */
function mfa_enforce(): void {
    $u = admin_user(); if (!$u) return; $full = q1("SELECT role,totp_enabled,first_login_at FROM admins WHERE id=?", [$u['id']]);
    $d = mfa_deadline($full ?: []); if ($d === null || time() < $d) return;
    $me = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')); if (in_array($me, ['my-security.php', 'logout.php', 'login.php', 'profile-file.php'], true)) return;
    flash('Two-step sign-in (MFA) is now required. Please set it up to continue.', 'err'); redirect('my-security.php#mfa');
}

/** What a visitor sees at /admin: two clear doors. */
function admin_gateway_page(): void {
    ?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Empre Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="../assets/css/admin.css">
<style>.gw{max-width:980px;margin:0 auto;padding:40px 18px}.gw-top{text-align:center;margin-bottom:22px}.gw-top img{width:54px}.gw-top h1{margin:10px 0 4px}.gw-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px}@media(max-width:640px){.gw-grid{grid-template-columns:1fr}}
.gw-card{background:#fff;border:1px solid #e8e4df;border-radius:16px;padding:24px;text-align:center;display:flex;flex-direction:column;gap:10px}.gw-card .ic{font-size:38px}.gw-card h2{margin:0;font-size:20px}.gw-card p{margin:0;color:#6b6767;font-size:14px;flex:1}.gw-card .btn{display:block;padding:12px 16px;box-sizing:border-box;text-align:center}.gw-mfa{margin-top:18px;background:#fff7ea;border:1px solid #f5d9a8;border-radius:12px;padding:14px 16px;font-size:14px;color:#373434}</style></head><body style="background:#faf8f5">
<div class="gw"><div class="gw-top"><img src="../assets/img/logo-icon.png" alt=""><h1>Empre Admin</h1><p class="muted" style="margin:0">Choose how you would like to continue</p></div>
<div class="gw-grid">
<div class="gw-card"><div class="ic">🔑</div><h2>Existing staff</h2><p>Sign in to your Empre dashboard. Approved tutors sign in here too.</p><a class="btn" href="login.php">Log in</a></div>
<div class="gw-card"><div class="ic">🛠</div><h2>Join as staff</h2><p>Part of the Empre team? Sign up and complete your profile. An admin approves your account to unlock your features.</p><a class="btn ghost" href="../staff-signup.php">Join as staff</a></div>
<div class="gw-card"><div class="ic">🎓</div><h2>Become a tutor</h2><p>New here? Sign up, choose the courses you would like to teach, and we will approve your account.</p><a class="btn ghost" href="../tutor-signup.php">Sign up as a tutor</a></div></div>
<p class="muted" style="text-align:center;margin-top:16px">Funding or referring scholars? <a href="../partner.php"><b>Partner portal</b></a> · Student? <a href="../student-login.php"><b>Student sign in</b></a> · Not sure? <a href="../signin.php"><b>Choose your path</b></a></p>
<div class="gw-mfa">🔐 <b>MFA is important.</b> Two-step sign-in keeps your account and your students' data safe. Staff and tutors can switch it on in <b>Account security</b>. If you skip it, it becomes <b>required <?= MFA_GRACE_DAYS ?> days after your first sign-in</b>.</div></div></body></html><?php
}
/** A reminder strip on every admin page for tutors who have not switched MFA on yet. */
function mfa_banner_html(): string {
    $u = admin_user(); if (!$u) return ''; $f = q1("SELECT role,totp_enabled,first_login_at FROM admins WHERE id=?", [$u['id']]);
    $left = mfa_days_left($f ?: []); if ($left === null) return '';
    $msg = $left <= 0 ? 'Two-step sign-in (MFA) is now required.' : "Switch on two-step sign-in (MFA). It will be required in <b>$left day" . ($left === 1 ? '' : 's') . '</b>.';
    return '<div class="flash err" style="margin:0 0 14px">🔐 ' . $msg . ' <a href="my-security.php#mfa"><b>Set it up now</b></a></div>';
}

/** Every badge name is unique: not used by another challenge, a grade badge or a catalogue badge. */
function badge_name_taken(string $name, int $exceptChallenge = 0): bool {
    $n = mb_strtolower(trim($name)); if ($n === '') return false;
    foreach (BADGE_BANDS as $b) if (mb_strtolower($b[0]) === $n) return true;
    foreach (BADGE_CATALOG as $b) if (mb_strtolower($b[1]) === $n) return true;
    return (bool)qv("SELECT 1 FROM challenges WHERE id<>? AND lower(COALESCE(NULLIF(badge_name,''),title))=?", [$exceptChallenge, $n]);
}
function challenge_cat(string $c): string { return in_array($c, CHALLENGE_CATEGORIES, true) ? $c : 'Other'; }
