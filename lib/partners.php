<?php
/* =====================================================================
 * PARTNERS: scholarship funders and referrers ("Edu Program Partner").
 *  - sign up at /partner, locked until an admin approves
 *  - each partner gets a "<Name> Fellowship" link (/fellowship/<slug>)
 *  - read-only statistics (summary figures only, Agreement section 7)
 *  - offerings (fund / refer / gadgets) and a signed Partner Agreement
 * ===================================================================== */
const PARTNER_TYPES = ['edu_program' => 'Edu Program Partner'];   // add more programme types here later
const PARTNER_AGR_VERSION = 'Scholarship Partnership Agreement, Cohort 1, 2027 (v3)';
const PARTNER_GADGETS = ['Laptop', 'Tablet', 'Internet device (MiFi / router)', 'Data or airtime bundle', 'Notepad and stationery', 'Power bank', 'Headset', 'Others'];
const PARTNER_OFFER = ['fund' => 'Fund the Cohort', 'refer' => 'Refer Scholars', 'gadget' => 'Supply Study Gadget'];
const PARTNER_STATUS = ['pending' => 'Pending approval', 'approved' => 'Approved', 'suspended' => 'Suspended', 'disengaged' => 'Disengaged', 'terminated' => 'Agreement ended'];

function partners_schema(PDO $pdo): void {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS partners(id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, partner_type TEXT DEFAULT 'edu_program', name TEXT, contact_name TEXT, email TEXT, phone TEXT,
      password_hash TEXT, status TEXT DEFAULT 'pending', slug TEXT UNIQUE, fellowship_name TEXT, totp_secret TEXT, totp_enabled INTEGER DEFAULT 0, totp_last INTEGER DEFAULT 0, recovery_codes TEXT,
      self_deactivated INTEGER DEFAULT 0, disengage_req INTEGER DEFAULT 0, disengage_note TEXT DEFAULT '', id_flag TEXT DEFAULT '', admin_note TEXT DEFAULT '',
      created_at TEXT, approved_at TEXT, approved_by TEXT, last_login TEXT, signup_ip TEXT, updated_at TEXT);
    CREATE UNIQUE INDEX IF NOT EXISTS ux_partner_email ON partners(lower(email));
    CREATE TABLE IF NOT EXISTS partner_profile(partner_id INTEGER PRIMARY KEY, entity TEXT DEFAULT 'Individual', reg_no TEXT DEFAULT '', address TEXT DEFAULT '', city TEXT DEFAULT '', country TEXT DEFAULT 'Nigeria',
      dob TEXT DEFAULT '', sex TEXT DEFAULT '', title TEXT DEFAULT '', website TEXT DEFAULT '', linkedin TEXT DEFAULT '', bio TEXT DEFAULT '', updated_at TEXT);
    CREATE TABLE IF NOT EXISTS partner_history(id INTEGER PRIMARY KEY AUTOINCREMENT, partner_id INTEGER NOT NULL, kind TEXT NOT NULL, title TEXT, org TEXT, from_year TEXT, to_year TEXT, note TEXT);
    CREATE INDEX IF NOT EXISTS ix_ph ON partner_history(partner_id, kind);
    CREATE TABLE IF NOT EXISTS partner_offerings(id INTEGER PRIMARY KEY AUTOINCREMENT, partner_id INTEGER NOT NULL, cohort TEXT, kind TEXT, amount REAL, reason TEXT, refer_scholars INTEGER, audience TEXT,
      refer_count INTEGER, gadget TEXT, gadget_desc TEXT, qty INTEGER, status TEXT DEFAULT 'Submitted', admin_note TEXT DEFAULT '', created_at TEXT, updated_at TEXT);
    CREATE TABLE IF NOT EXISTS partner_agreements(id INTEGER PRIMARY KEY AUTOINCREMENT, partner_id INTEGER NOT NULL, version TEXT, signer_name TEXT, signer_title TEXT, sig_type TEXT, sig_file TEXT,
      partner_name TEXT, reg_no TEXT, address TEXT, contact TEXT, amount REAL, amount_words TEXT, form TEXT, pay_date TEXT, signed_at TEXT, ip TEXT, ua TEXT, empre_signer TEXT, empre_title TEXT, empre_signed_at TEXT, voided_at TEXT, void_reason TEXT);
    ");
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS partner_points(id INTEGER PRIMARY KEY AUTOINCREMENT, partner_id INTEGER NOT NULL, points INTEGER NOT NULL, reason TEXT, by_name TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS partner_rank_log(id INTEGER PRIMARY KEY AUTOINCREMENT, partner_id INTEGER NOT NULL, from_rank TEXT, to_rank TEXT, points INTEGER, why TEXT, created_at TEXT);
    CREATE TABLE IF NOT EXISTS partner_benefits(id INTEGER PRIMARY KEY AUTOINCREMENT, partner_id INTEGER NOT NULL, kind TEXT, title TEXT, details TEXT, value TEXT, status TEXT DEFAULT 'Offered', claim_note TEXT DEFAULT '', admin_note TEXT DEFAULT '',
      expires_on TEXT, created_by TEXT, created_at TEXT, claimed_at TEXT, fulfilled_at TEXT);
    CREATE INDEX IF NOT EXISTS ix_pben ON partner_benefits(partner_id, status);
    ");
    learn_add_cols($pdo, 'partners', ['rank_current' => "TEXT DEFAULT 'associate'", 'rank_override' => "TEXT DEFAULT ''", 'honor_reason' => "TEXT DEFAULT ''", 'rank_since' => 'TEXT', 'rank_points' => 'INTEGER DEFAULT 0']);
    learn_add_cols($pdo, 'students', ['delete_req_by' => 'TEXT', 'delete_req_at' => 'TEXT']);
    learn_add_cols($pdo, 'partner_profile', ['photo' => 'TEXT', 'photo_name' => 'TEXT']);
    $pdo->exec("CREATE TABLE IF NOT EXISTS partner_visits(id INTEGER PRIMARY KEY AUTOINCREMENT, partner_id INTEGER NOT NULL, visitor TEXT, visited_at TEXT); CREATE INDEX IF NOT EXISTS ix_pvis ON partner_visits(partner_id, visited_at);");
    learn_add_cols($pdo, 'sch_applicants', ['share_name' => 'INTEGER DEFAULT 0', 'partner_id' => 'INTEGER', 'id_flag' => "TEXT DEFAULT ''"]);
    $pdo->exec("CREATE INDEX IF NOT EXISTS ix_sch_partner ON sch_applicants(partner_id)");
}

/* ------------------------------------------------------------------ session */
function partner_user(): ?array {
    static $c = false; if ($c !== false) return $c; $c = null;
    $id = (int)($_SESSION['partner']['id'] ?? 0);
    if ($id) { $c = q1("SELECT * FROM partners WHERE id=?", [$id]) ?: null; if (!$c) unset($_SESSION['partner']); }
    return $c;
}
function partner_viewas(): bool { return !empty($_SESSION['partner']['viewas']); }
function partner_login(int $id): void { session_regenerate_id(true); $_SESSION['partner'] = ['id' => $id]; run("UPDATE partners SET last_login=? WHERE id=?", [now(), $id]); guard_trust_ip(); }
function require_partner(bool $needApproved = false): array {
    $p = partner_user();
    if (!$p) { flash('Please sign in to your partner portal.', 'err'); redirect('partner.php'); }
    if (partner_viewas() && $_SERVER['REQUEST_METHOD'] === 'POST') { flash('You are viewing this portal as an administrator, so nothing can be changed here.', 'err'); redirect('partner-dash.php'); }
    if (in_array($p['status'], ['suspended', 'disengaged', 'terminated'], true) && !partner_viewas()) {
        unset($_SESSION['partner']); flash('This partner account is ' . strtolower(PARTNER_STATUS[$p['status']]) . '. Please contact Empre Technologies if you have questions.', 'err'); redirect('partner.php');
    }
    if ($needApproved && $p['status'] !== 'approved') { flash('This feature unlocks once Empre approves your account.', 'err'); redirect('partner-profile.php'); }
    return $p;
}
function partner_profile(int $pid): array {
    $r = q1("SELECT * FROM partner_profile WHERE partner_id=?", [$pid]);
    if (!$r) { run("INSERT OR IGNORE INTO partner_profile(partner_id,updated_at) VALUES(?,?)", [$pid, now()]); $r = q1("SELECT * FROM partner_profile WHERE partner_id=?", [$pid]); }
    return $r;
}
function partner_slug(string $name): string {
    $s = strtolower(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string)((function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name) ?: $name))), '-')); if ($s === '') $s = 'partner';
    if (strlen($s) > 20) { $cut = substr($s, 0, 20); $s = (($k = strrpos($cut, '-')) !== false && $k >= 6) ? substr($cut, 0, $k) : $cut; }
    $base = $s; $i = 1;
    while (q1("SELECT 1 FROM partners WHERE slug=?", [$s]) || in_array($s, ['admin', 'partner', 'tutor', 'staffs', 'signin'], true)) $s = $base . '-' . (++$i);
    return $s;
}
function partner_fellowship_url(array $p): string { return site_url('f/' . $p['slug']); }   // short link; /fellowship/<name> keeps working
function partner_signed(int $pid): ?array { return q1("SELECT * FROM partner_agreements WHERE partner_id=? AND voided_at IS NULL ORDER BY id DESC LIMIT 1", [$pid]); }
function partner_can_edit(array $p): bool { return !$p['disengage_req'] && in_array($p['status'], ['pending', 'approved'], true) && !partner_viewas(); }

/* ------------------------------------------------------------------ mail */
function partner_mail(string $to, string $subject, string $headline, string $text, string $btn = '', string $url = ''): bool {
    $html = brand_mail_html($headline, $text, $btn, $url, 'info', 'Partner', '', 'You are receiving this because of your Empre Technologies partner account.');
    $ok = brand_send_html($to, $subject, $html, $headline . "\n\n" . $text . ($btn ? "\n\n" . $btn . ': ' . $url : ''));
    log_mail($to, $subject, 'partner', $ok ? 'sent' : 'failed', $html, $text); return (bool)$ok;
}
function partner_notify_admins(string $subject, string $body): void {
    $to = [NOTIFY_EMAIL]; foreach (q("SELECT email FROM admins WHERE active=1 AND role='super_admin' AND email<>''") as $r) $to[] = $r['email'];
    foreach (array_unique(array_filter($to)) as $t) send_mail($t, $subject, $body);
}

/* ------------------------------------------------------------------ registration */
/** Creates a pending partner. Returns [id|0, error|'', flagged-text]. */
function partner_register(array $v, string $pw): array {
    $idn = identity_check('partner', ['name' => $v['contact_name'], 'email' => $v['email'], 'phone' => $v['phone']]);
    if ($idn['verdict'] === 'block') return [0, 'dupe', ''];
    $flag = $idn['verdict'] === 'review' ? 'Possible match with partner #' . $idn['ref'] . ': ' . identity_signal_text($idn['signals']) : '';
    $id = 0;
    $code = insert_with_code('PTN', 'partners', 'code', function ($code) use ($v, $pw, $flag, &$id) {
        $id = run("INSERT INTO partners(code,partner_type,name,contact_name,email,phone,password_hash,status,slug,fellowship_name,id_flag,created_at,signup_ip,updated_at) VALUES(?,?,?,?,?,?,?,'pending',?,?,?,?,?,?)",
            [$code, $v['partner_type'], $v['name'], $v['contact_name'], strtolower($v['email']), $v['phone'], password_hash($pw, PASSWORD_DEFAULT), partner_slug($v['name']), $v['name'] . ' Fellowship', $flag, now(), client_ip(), now()]);
    });
    identity_record('partner', $id, ['name' => $v['contact_name'], 'email' => $v['email'], 'phone' => $v['phone']], $idn['log']);
    partner_profile($id);
    log_act('partner', $id, 'Partner registered: ' . $v['name']);
    partner_notify_admins('Partner approval needed: ' . $v['name'], "A new partner has registered and is waiting for your approval.\n\nPartner: {$v['name']}\nType: " . (PARTNER_TYPES[$v['partner_type']] ?? $v['partner_type']) . "\nContact: {$v['contact_name']}\nEmail: {$v['email']}\nPhone: {$v['phone']}\n" . ($flag ? "\nIDENTITY FLAG: $flag\n" : '') . "\nReview and approve: " . site_url('admin/partners.php?id=' . $id));
    partner_mail($v['email'], 'Welcome to the Empre partner portal', 'Thank you, ' . explode(' ', $v['contact_name'])[0], "Your partner account for {$v['name']} has been created and is waiting for approval by the Empre team. You can already sign in, complete your profile and sign the Partner Agreement. The rest of the portal unlocks as soon as we approve you.", 'Open my portal', site_url('partner'));
    return [$id, '', $flag];
}
function partner_approve(int $id, string $by): void {
    $p = q1("SELECT * FROM partners WHERE id=?", [$id]); if (!$p) return;
    run("UPDATE partners SET status='approved', approved_at=?, approved_by=?, updated_at=? WHERE id=?", [now(), $by, now(), $id]);
    log_act('partner', $id, 'Approved by ' . $by);
    partner_mail($p['email'], 'Your Empre partner account is approved', 'You are approved 🎉', "Welcome aboard, {$p['name']}. Your portal is fully open. Your Fellowship link is:\n\n" . partner_fellowship_url($p) . "\n\nShare it so people can apply for the scholarship through {$p['fellowship_name']}. Please remember to sign the Partner Agreement if you have not done so yet.", 'Open my portal', site_url('partner-dash'));
}

/* ------------------------------------------------------------------ statistics (summary figures only: Agreement section 7) */
/** An applicant counts for a partner only while the record is live in the Admin Center: not voided, and the linked student (if any) not deleted or withdrawn. Use with alias `a`. */
const PARTNER_LIVE = "a.status<>'Voided' AND (a.student_id IS NULL OR EXISTS(SELECT 1 FROM students sx WHERE sx.id=a.student_id AND sx.status<>'Withdrawn'))";
function partner_cohort_of(array $a): string { return cohort_for_date((string)$a['applied_at']) ?: 'Unassigned'; }
function partner_stats(int $pid): array {
    $apps = q("SELECT a.id, a.status, a.score, a.applied_at, a.student_id FROM sch_applicants a WHERE a.partner_id=? AND " . PARTNER_LIVE, [$pid]);
    $cur = cohort_default_for_new(); $by = [];
    $blank = fn() => ['registered' => 0, 'assessed' => 0, 'scoreSum' => 0.0, 'selected' => 0, 'enrolled' => 0, 'students' => [], 'subs' => 0, 'graded' => 0, 'gradeSum' => 0.0, 'expected' => 0];
    foreach ($apps as $a) {
        $c = partner_cohort_of($a); $by[$c] ??= $blank(); $r = &$by[$c];
        $r['registered']++;
        if ($a['score'] !== null) { $r['assessed']++; $r['scoreSum'] += (float)$a['score']; }
        if (in_array($a['status'], ['Invited', 'Enrolled'], true)) $r['selected']++;
        if ($a['status'] === 'Enrolled' || $a['student_id']) { $r['enrolled']++; if ($a['student_id']) $r['students'][] = (int)$a['student_id']; }
        unset($r);
    }
    foreach ($by as $c => &$r) {
        foreach ($r['students'] as $sid) foreach (q("SELECT e.id, e.course_id FROM enrollments e WHERE e.student_id=? AND e.status IN ('Active','Completed')", [$sid]) as $en) {
            $r['expected'] += (int)qv("SELECT COUNT(*) FROM work_items WHERE course_id=? AND published=1 AND required=1 AND (due_date IS NULL OR due_date='' OR due_date<=?)", [(int)$en['course_id'], date('Y-m-d')]);
            $r['subs'] += (int)qv("SELECT COUNT(*) FROM submissions x JOIN work_items w ON w.id=x.work_item_id WHERE x.enrollment_id=? AND x.submitted_at IS NOT NULL AND w.published=1", [(int)$en['id']]);
            foreach (q("SELECT x.score, w.max_score FROM submissions x JOIN work_items w ON w.id=x.work_item_id WHERE x.enrollment_id=? AND x.status='Graded' AND x.score IS NOT NULL", [(int)$en['id']]) as $g) { $r['graded']++; $r['gradeSum'] += 100 * (float)$g['score'] / max(0.0001, (float)$g['max_score']); }
        }
        $r['avgScore'] = $r['assessed'] ? round($r['scoreSum'] / $r['assessed'], 1) : null;
        $r['avgGrade'] = $r['graded'] ? round($r['gradeSum'] / $r['graded'], 1) : null;
        $r['completion'] = $r['expected'] ? min(100, (int)round(100 * $r['subs'] / $r['expected'])) : null;
        $r['active'] = count($r['students']);
    } unset($r);
    uksort($by, fn($a, $b) => ($a === $cur ? -1 : ($b === $cur ? 1 : strcmp($b, $a))));
    $t = ['registered' => 0, 'assessed' => 0, 'selected' => 0, 'enrolled' => 0, 'subs' => 0, 'graded' => 0, 'gradeSum' => 0.0, 'scoreSum' => 0.0, 'expected' => 0];
    foreach ($by as $r) foreach ($t as $k => $_) $t[$k] += $r[$k];
    $t['avgScore'] = $t['assessed'] ? round($t['scoreSum'] / $t['assessed'], 1) : null; $t['avgGrade'] = $t['graded'] ? round($t['gradeSum'] / $t['graded'], 1) : null;
    $t['completion'] = $t['expected'] ? min(100, (int)round(100 * $t['subs'] / $t['expected'])) : null;
    return ['cohorts' => $by, 'total' => $t, 'current' => $cur];
}

/* ------------------------------------------------------------------ agreement */
function partner_naira_words(int $n): string {
    if ($n === 0) return 'Zero naira';
    $u = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
    $t = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
    $h = function (int $x) use ($u, $t): string { $s = ''; if ($x >= 100) { $s .= $u[intdiv($x, 100)] . ' hundred'; $x %= 100; if ($x) $s .= ' and '; } if ($x >= 20) { $s .= $t[intdiv($x, 10)] . ($x % 10 ? '-' . $u[$x % 10] : ''); } elseif ($x) $s .= $u[$x]; return $s; };
    $parts = []; foreach ([[1000000000, 'billion'], [1000000, 'million'], [1000, 'thousand']] as [$d, $nm]) { if ($n >= $d) { $parts[] = $h(intdiv($n, $d)) . ' ' . $nm; $n %= $d; } }
    if ($n) $parts[] = (count($parts) && $n < 100 ? 'and ' : '') . $h($n);
    return ucfirst(implode(', ', $parts)) . ' naira only';
}
const PARTNER_AGR_SECTIONS = [
    ['1. Purpose', ['The parties agree to work together to support the Empre Technologies Academy scholarship, which gives people basic, in-demand tech skills at no tuition cost, so that money is not a barrier to learning.']],
    ['2. The Scholarship', ['#Tuition is waived for all courses listed at empretechnologies.com.ng/training. These are normally priced between ₦300,000 and ₦500,000.', '#Target: at least 500 scholars in the first quarter of 2027, scaling to 1,000 across Nigeria and other African countries after that.', '#Applications open on 23 December 2026 and close on 22 January 2027, with late registration to 30 January 2027. Orientation is on 10 February 2027. Classes are live and virtual, twice a week, for 3 to 4 months.', '#Applicants apply, take an assessment, are reviewed and scored, and are enrolled on the portal. They then pay a compulsory application fee of ₦25,000, after which the portal unlocks for classes. The fee and partnership together cover basic operating costs.']],
    ['3. The Partner’s Commitment', ['@contribution', '#The Partner will pay or provide the contribution above by the date shown.', '#Empre will use the contribution only for the operating costs of the scholarship, such as platform and tools, live-class delivery, tutors and administration.']],
    ['4. Empre’s Commitments', ['#Deliver the training to a high standard of quality, with live classes, graded work and certification.', '#Show the Partner’s name on certificates as “In collaboration with (Partner)”.', '#Give preference to applicants from the Partner who meet the requirements and pass the assessment.', '#Give the Partner a short report after the cohort on enrolment and completion, and on how the contribution was used.']],
    ['5. Selection and Independence', ['Admission is by assessment and review, including confirmation that each applicant has a working laptop and internet access. Preference for the Partner’s applicants does not guarantee admission. Empre makes the final selection. Completing the course does not guarantee a job.']],
    ['6. Name, Logo and Publicity', ['Each party may use the other’s name and logo only for this scholarship, and only in materials the other has approved in writing. Either party may withdraw this permission by written notice, and will stop new use within 7 days.']],
    ['7. Personal Data', ['Empre handles applicant data under the Nigeria Data Protection Act 2023. Empre will not give the Partner any applicant’s contact details. For people who apply through the Partner’s Fellowship link, the Partner will see only the applicant’s name, the date of application and the stage the application has reached (for example assessment taken, invited or enrolled), together with summary figures. Any other personal details are shared only if the applicant agrees in writing.']],
    ['8. Confidentiality and Relationship', ['Each party will keep the other’s non-public information confidential. This agreement creates a collaboration only. It does not create a joint venture, agency or employment, and neither party may bind the other.']],
    ['9. Term and Ending the Agreement', ['This agreement starts when both parties sign and runs until the end of Cohort 1 classes. Either party may end it with 14 days’ written notice. Amounts already used to deliver the programme are not refundable. Any unspent balance will be applied to the next cohort or returned, as the parties agree in writing.']],
    ['10. General', ['This is the whole agreement on this subject. Changes must be in writing and signed by both parties. It is governed by the laws of the Federal Republic of Nigeria. The parties will first try to settle any dispute by discussion, then by mediation, before going to court.']],
];
const PARTNER_CONSENTS = ['I have read and understood this agreement and the scholarship summary above.', 'I am authorised to sign for the Partner named above.', 'We consent to our name and logo being used for this scholarship as set out in section 6.', 'We understand that preference for our applicants is not a guarantee of admission or employment.', 'We agree to be contacted by Empre about this partnership and the scholarship.'];

function partner_sig_img(?array $sig): string {
    if (!$sig) return '';
    if ($sig['sig_type'] === 'upload' && $sig['sig_file'] && is_file(upload_dir() . '/' . $sig['sig_file'])) {
        $ext = strtolower(pathinfo($sig['sig_file'], PATHINFO_EXTENSION)); $mime = $ext === 'png' ? 'image/png' : 'image/jpeg';
        return '<img alt="Signature" style="max-height:60px;max-width:240px" src="data:' . $mime . ';base64,' . base64_encode((string)file_get_contents(upload_dir() . '/' . $sig['sig_file'])) . '">';
    }
    return '<span class="sig-typed">' . e($sig['signer_name']) . '</span>';
}
/** The agreement as HTML. $d holds the Partner block and contribution (from a signature row, or the sign form preview). */
function partner_agreement_html(array $d, ?array $sig, bool $preview = false): string {
    $o = '<div class="agr"><h1>Scholarship Partnership Agreement<br>and Consent Form</h1><p class="agr-sub">Empre Technologies Academy | Cohort 1, 2027</p><h2>Parties</h2><div class="agr-parties"><div><b>Empre Technologies Limited (“Empre”)</b><br>Represented by Adejayi Adetunji, Co-Founder &amp; CEO<br>info@empretechnologies.com.ng | +234 813 964 5973<br>empretechnologies.com.ng</div>'
        . '<div><b>The Partner</b><dl><dt>Name</dt><dd>' . e($d['partner_name'] ?: '________') . '</dd><dt>Registration no.</dt><dd>' . e($d['reg_no'] ?: 'N/A') . '</dd><dt>Address</dt><dd>' . e($d['address'] ?: '________') . '</dd><dt>Email / phone</dt><dd>' . e($d['contact'] ?: '________') . '</dd></dl></div></div>';
    foreach (PARTNER_AGR_SECTIONS as [$h, $items]) {
        $o .= '<h2>' . e($h) . '</h2>'; $ol = false;
        foreach ($items as $it) {
            if ($it === '@contribution') {
                $o .= '<table class="agr-contrib"><tr><th>Contribution (₦)</th><td>' . ((float)$d['amount'] > 0 ? number_format((float)$d['amount'], 2) : '________') . '</td><th>Form</th><td>' . e($d['form'] ?: '________') . '</td></tr><tr><th>In words</th><td>' . e($d['amount_words'] ?: '________') . '</td><th>Payment date</th><td>' . e($d['pay_date'] ? dt($d['pay_date']) : '________') . '</td></tr></table><p class="muted small">Form: cash, or in kind (describe). Payment details will be sent by Empre on request.</p>'; continue;
            }
            if ($it[0] === '#') { if (!$ol) { $o .= '<ol>'; $ol = true; } $o .= '<li>' . e(substr($it, 1)) . '</li>'; }
            else { if ($ol) { $o .= '</ol>'; $ol = false; } $o .= '<p>' . e($it) . '</p>'; }
        }
        if ($ol) $o .= '</ol>';
    }
    $o .= '<h2>Consent and Acknowledgement</h2><ul class="agr-consent">';
    foreach (PARTNER_CONSENTS as $c) $o .= '<li>' . ($sig ? '☑' : '☐') . ' ' . e($c) . '</li>';
    $o .= '</ul><h2>Signatures</h2><div class="agr-sigs"><div><b>For Empre Technologies Limited</b><dl><dt>Name</dt><dd>Adejayi Adetunji</dd><dt>Title</dt><dd>Co-Founder &amp; CEO</dd><dt>Signature</dt><dd><span class="sig-typed">Adejayi Adetunji</span></dd><dt>Date</dt><dd>' . e($sig ? dt($sig['empre_signed_at'] ?: $sig['signed_at']) : dt(now())) . '</dd></dl></div>'
        . '<div><b>For the Partner</b><dl><dt>Name</dt><dd>' . e($sig['signer_name'] ?? '________') . '</dd><dt>Title</dt><dd>' . e($sig['signer_title'] ?? '________') . '</dd><dt>Signature</dt><dd>' . ($sig ? partner_sig_img($sig) : '________') . '</dd><dt>Date</dt><dd>' . ($sig ? e(dt($sig['signed_at'])) : '________') . '</dd></dl></div></div>';
    $o .= '<p class="muted small">Each party keeps a signed copy. ' . ($sig ? 'Signed electronically on ' . e(dt($sig['signed_at'], 'j M Y, g:ia')) . ' (' . e($sig['version']) . ').' : '') . '</p></div>';
    return $o;
}
function partner_agreement_css(): string {
    return '<style>.agr{background:#fff;border:1px solid #e7e1da;border-radius:16px;padding:34px 38px;max-width:860px;margin:0 auto;line-height:1.6;color:#2b2827}.agr h1{font-size:26px;text-align:center;margin:0 0 4px}.agr-sub{text-align:center;color:#6c6663;margin:0 0 18px}.agr h2{font-size:15px;letter-spacing:.06em;text-transform:uppercase;color:#F77F00;margin:22px 0 6px}.agr p,.agr li{font-size:15px;margin:6px 0}.agr ol{padding-left:22px}'
        . '.agr-parties,.agr-sigs{display:grid;grid-template-columns:1fr 1fr;gap:24px;font-size:15px}.agr dl{display:grid;grid-template-columns:auto 1fr;gap:4px 14px;margin:8px 0 0}.agr dt{color:#6c6663}.agr dd{margin:0;border-bottom:1px solid #e7e1da;min-height:22px}.agr-contrib{width:100%;border-collapse:collapse;margin:8px 0}.agr-contrib th,.agr-contrib td{border:1px solid #e7e1da;padding:8px 10px;font-size:14px;text-align:left}.agr-contrib th{background:#faf8f5;width:22%}'
        . '.agr-consent{list-style:none;padding:0}.sig-typed{font-family:"Brush Script MT","Segoe Script","Snell Roundhand",cursive;font-size:24px;color:#1d3557}@media(max-width:640px){.agr{padding:20px}.agr-parties,.agr-sigs{grid-template-columns:1fr}}@media print{.agr{border:0;padding:0}.no-print,header,footer,.sd-top,.site-header,.site-footer{display:none!important}}</style>';
}

/* ------------------------------------------------------------------ portal chrome */
function partner_bar(array $p, string $active): void {
    $ok = $p['status'] === 'approved';
    $tabs = ['partner-dash.php' => ['Overview', $ok], 'partner-applicants.php' => ['👥 Applicants', $ok], 'partner-activity.php' => ['Link activity', $ok], 'partner-cohorts.php' => ['Cohort reports', $ok], 'partner-offerings.php' => ['My offerings', $ok], 'partner-rank.php' => ['🏅 Rank & benefits', $ok], 'partner-agreement.php' => ['Agreement', true], 'partner-me.php' => ['My profile', true], 'partner-profile.php' => ['Settings', true]];
    echo '<section class="sd-top"><div class="container"><div class="sd-id">' . partner_photo_html($p, 64) . '<div><h1>' . e($p['name']) . '</h1><p><b>' . e($p['code']) . '</b> · ' . e(PARTNER_TYPES[$p['partner_type']] ?? 'Partner') . ' · ' . partner_rank_badge($p['rank_current'] ?: 'associate', (string)$p['rank_override'] !== '' && $p['rank_override'] === $p['rank_current']) . ' · '
        . ($ok ? '<span class="sd-pill ok">Approved</span>' : '<span class="sd-pill warn">' . e(PARTNER_STATUS[$p['status']] ?? $p['status']) . '</span>') . '</p></div>'
        . (partner_viewas() ? '<a class="sd-out" href="admin/partners.php?id=' . (int)$p['id'] . '&amp;exit=1">Exit view-as</a>' : '<a class="sd-out" href="partner-logout.php">Sign out</a>') . '</div><nav class="sd-tabs" aria-label="Partner portal">';
    foreach ($tabs as $f => [$label, $on]) echo $on ? '<a href="' . $f . '" class="' . ($active === $f ? 'on' : '') . '">' . e($label) . '</a>' : '<span class="lock" title="Unlocks when Empre approves your account">' . e($label) . ' 🔒</span>';
    echo '</nav></div></section>';
    if (partner_viewas()) echo '<div style="background:#1d3557;color:#fff;text-align:center;padding:10px 16px;font-weight:600">👁 Administrator view: you are looking at this portal exactly as ' . e($p['name']) . ' sees it. It is read-only.</div>';
    if ($p['status'] === 'pending') echo '<div style="background:#FFF1DC;border-bottom:1px solid #F8D9A8;color:#8a4b00;text-align:center;padding:12px 16px;font-weight:700">⏳ Account pending approval. Most features stay locked until Empre approves your account. You can complete your profile and sign the agreement meanwhile.</div>';
    if ($p['disengage_req'] && $p['status'] === 'approved') echo '<div style="background:#fdecea;border-bottom:1px solid #f5c2bd;color:#8a1c14;text-align:center;padding:12px 16px;font-weight:700">Your request to disengage is with the Empre team. Your profile is locked while it is reviewed.</div>';
}
function partner_css(): string {
    return '<style>.p-h{font-size:18px;margin:26px 0 10px;color:#373434}.p-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin:0 0 6px}.p-tile{background:#fff;border:1px solid #e7e1da;border-radius:16px;padding:16px;display:flex;flex-direction:column;gap:2px}.p-tile b{font-size:30px;line-height:1.1;color:#373434}.p-tile span:last-child{font-size:13px;color:#7a7370}.p-ico{font-size:20px}'
      . '.p-imp{border:2px solid #F77F00;background:#fff7ec;border-radius:18px;padding:16px 18px;margin-bottom:16px}.p-imp h2{margin:0 0 4px;font-size:17px;color:#b45f00}.p-imp-r{display:flex;gap:14px;justify-content:space-between;align-items:center;flex-wrap:wrap;padding:10px 0;border-top:1px solid #f3d9b5}.p-imp-r>div{flex:1;min-width:240px}'
      . '.p-pills{display:flex;gap:8px;flex-wrap:wrap}.p-pills a{padding:7px 14px;border-radius:99px;border:1px solid #e7e1da;background:#fff;color:#373434;font-weight:600;font-size:14px;text-decoration:none}.p-pills a i{font-style:normal;background:#f1ece6;border-radius:99px;padding:1px 8px;margin-left:4px;font-size:12px}.p-pills a.on{background:#373434;color:#fff;border-color:#373434}.p-pills a.on i{background:#F77F00;color:#fff}'
      . '.p-bars{display:flex;align-items:flex-end;gap:6px;height:120px}.p-bars>div{flex:1;height:100%;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;gap:4px}.p-bars i{display:block;width:100%;background:#F77F00;border-radius:6px 6px 2px 2px;min-height:3px}.p-bars span{font-size:11px;color:#8a8480}'
      . '.sd-tabs{flex-wrap:wrap}'
      . '.p-rank{display:inline-block;padding:3px 12px;border-radius:99px;font-size:12.5px;font-weight:800;background:#fff;color:var(--rc,#6c6663);border:1.5px solid var(--rc,#6c6663)}'
      . '.p-cover{background:linear-gradient(135deg,#373434,#4a4545 60%,#F77F00);border-radius:22px;color:#fff;padding:30px;display:flex;gap:24px;align-items:center;flex-wrap:wrap}.p-cover .sd-av{border:4px solid #fff;box-shadow:0 8px 24px rgba(0,0,0,.25)}.p-cover h2{color:#fff;margin:0 0 6px;font-size:28px}.p-cover p{margin:4px 0;color:#f3efeb}.p-cover .p-rank{background:#fff}'
      . '.p-ladder{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}.p-step{border:2px solid var(--line,#e7e1da);border-radius:16px;padding:14px;text-align:center;background:#fff}.p-step.on{border-color:var(--rc);box-shadow:0 0 0 3px color-mix(in srgb,var(--rc) 20%,transparent)}.p-step.done{background:#faf8f5}.p-step b{display:block;font-size:20px}.p-step .e{font-size:30px}'
      . '.p-tbl{background:#fff;border:1px solid #e7e1da;border-radius:16px;overflow:auto}.p-tbl table{width:100%;border-collapse:collapse}.p-tbl th{text-align:left;font-size:13px;color:#7a7370;padding:12px 18px;border-bottom:1px solid #eee}.p-tbl td{padding:14px 18px;border-bottom:1px solid #f3eee8}.p-tbl tr:last-child td{border:0}.p-st-pill{display:inline-block;padding:4px 12px;border-radius:99px;font-size:13px;font-weight:700;background:#efe9e2;color:#5b5551}.p-st-pill.s3,.p-st-pill.s4{background:#fff0dd;color:#b45f00}.p-st-pill.s5{background:#e1f4e7;color:#1c7a3d}.p-tl{list-style:none;margin:0;padding:0}.p-tl li{display:flex;gap:14px;align-items:flex-start;padding:12px 0;border-bottom:1px solid #f3eee8}.p-tl li:last-child{border:0}.p-tl i{flex:none;width:26px;height:26px;border-radius:50%;display:grid;place-items:center;background:#efe9e2;color:#8a8480;font-style:normal;font-weight:700;font-size:13px}.p-tl li.done i{background:#2B9348;color:#fff}.p-tl li:not(.done){color:#8a8480}.p-tl .d{margin-left:auto;white-space:nowrap}.p-pt{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid #eee}.p-pt:last-child{border:0}@media(max-width:640px){.p-ladder{grid-template-columns:repeat(2,1fr)}}</style>';
}
function partner_page_start(array $p, string $active): void {
    if ($p['status'] === 'approved' && !partner_viewas()) { $c = partner_rank_refresh((int)$p['id']); if ($c) $p = q1("SELECT * FROM partners WHERE id=?", [(int)$p['id']]) ?: $p; }
    include __DIR__ . '/../inc/head.php'; echo partner_css(); partner_bar($p, $active);
    echo '<section class="section sd"><div class="container">';
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="alert ' . ($t === 'ok' ? 'ok' : 'fail') . '">' . e($m) . '</div>'; unset($_SESSION['flash']);
}
function partner_page_end(): void { echo '</div></section>'; include __DIR__ . '/../inc/foot.php'; }

/** The partner behind a Fellowship link while the partner is approved. Applicants are always attributed, so nobody is lost; the partner sees them and earns impact points once the agreement is signed. */
function partner_for_link(string $slug): ?array {
    $slug = strtolower(preg_replace('/[^a-z0-9-]/', '', $slug)); if ($slug === '') return null;
    $p = q1("SELECT * FROM partners WHERE slug=? AND status='approved'", [$slug]);
    return $p ?: null;
}

/* =====================================================================
 * PARTNER RANK: Associate → Master → Silver → Gold
 * Automatic, from points. Staff can also honour a partner with a rank
 * (honorary) and award bonus points for a special offering.
 * ===================================================================== */
const PARTNER_RANKS = [   // key => [label, default points needed, emoji, colour]
    'associate' => ['Associate', 0,   '🤝', '#6c6663'],
    'master'    => ['Master',    60,  '🎖', '#B8651B'],
    'silver'    => ['Silver',    150, '🥈', '#7B8794'],
    'gold'      => ['Gold',      300, '🥇', '#C99700'],
];
/** What earns points. Each line: [label, how it is earned, cap]. Change the numbers in partner_points_calc() and the text here together. */
const PARTNER_CRITERIA = [
    'contribution' => ['Contribution', '1 point for every ₦10,000 you have paid and Empre has confirmed', 200],
    'offerings'    => ['Offerings', '10 points for each confirmed fund or gadget offering, 8 for each confirmed referral commitment', 60],
    'commitment'   => ['Commitment', '10 points for signing the agreement, 10 for each cohort you have supported with a confirmed offering', 50],
    'duration'     => ['Duration', '2 points for every month since you were approved', 24],
    'impact'       => ['Impact', '1 point for each scholar who registers through your Fellowship, 3 more when that scholar starts learning', 90],
    'special'      => ['Special offering', 'Bonus points Empre awards for a special gift or outstanding support', 0],
];
function partner_rank_threshold(string $rank): int {
    if ($rank === 'associate') return 0;
    $v = eget('prank_' . $rank); return $v !== '' && ctype_digit($v) ? (int)$v : PARTNER_RANKS[$rank][1];
}
function partner_rank_index(string $r): int { $i = array_search($r, array_keys(PARTNER_RANKS), true); return $i === false ? 0 : (int)$i; }
function partner_rank_label(string $r): string { return PARTNER_RANKS[$r][0] ?? 'Associate'; }
function partner_rank_badge(string $r, bool $honorary = false): string {
    $d = PARTNER_RANKS[$r] ?? PARTNER_RANKS['associate'];
    return '<span class="p-rank" style="--rc:' . $d[3] . '">' . $d[2] . ' ' . e($d[0]) . ($honorary ? ' · honorary' : '') . '</span>';
}
/** Live points for one partner, with the breakdown shown on the portal. */
function partner_points_calc(array $p): array {
    $pid = (int)$p['id']; $cap = fn($v, $c) => $c > 0 ? min($c, $v) : $v;
    $done = q("SELECT * FROM partner_offerings WHERE partner_id=? AND status IN ('Confirmed','Received')", [$pid]);
    $cash = 0.0; $off = 0; $cohorts = [];
    foreach ($done as $o) { if ($o['kind'] === 'fund') { $cash += (float)$o['amount']; $off += 10; } elseif ($o['kind'] === 'gadget') $off += 10; else $off += 8; $cohorts[$o['cohort']] = 1; }
    $signed = (bool)partner_signed($pid); $months = 0;
    if ($p['approved_at']) $months = max(0, (int)floor((time() - strtotime($p['approved_at'])) / 2629800));
    $reg = (int)qv("SELECT COUNT(*) FROM sch_applicants a WHERE a.partner_id=? AND " . PARTNER_LIVE, [$pid]);
    $learn = (int)qv("SELECT COUNT(*) FROM sch_applicants a WHERE a.partner_id=? AND (a.status='Enrolled' OR a.student_id IS NOT NULL) AND " . PARTNER_LIVE, [$pid]);
    $bonus = (int)qv("SELECT COALESCE(SUM(points),0) FROM partner_points WHERE partner_id=?", [$pid]);
    $b = [
        'contribution' => $cap((int)floor($cash / 10000), PARTNER_CRITERIA['contribution'][2]),
        'offerings'    => $cap($off, PARTNER_CRITERIA['offerings'][2]),
        'commitment'   => $cap(($signed ? 10 : 0) + 10 * count($cohorts), PARTNER_CRITERIA['commitment'][2]),
        'duration'     => $cap($months * 2, PARTNER_CRITERIA['duration'][2]),
        'impact'       => $cap($reg + 3 * $learn, PARTNER_CRITERIA['impact'][2]),
        'special'      => $bonus,
    ];
    return ['parts' => $b, 'total' => max(0, array_sum($b)), 'cash' => $cash];
}
function partner_rank_for_points(int $pts): string {
    $r = 'associate'; foreach (PARTNER_RANKS as $k => $_) if ($pts >= partner_rank_threshold($k)) $r = $k; return $r;
}
/** Effective rank = the higher of the earned rank and any honorary rank. Records and announces a change. */
function partner_rank_refresh(int $pid, bool $announce = true): array {
    $p = q1("SELECT * FROM partners WHERE id=?", [$pid]); if (!$p) return [];
    $calc = partner_points_calc($p); $auto = $p['status'] === 'approved' || $p['status'] === 'pending' ? partner_rank_for_points($calc['total']) : ($p['rank_current'] ?: 'associate');
    $ov = (string)$p['rank_override']; $eff = ($ov !== '' && partner_rank_index($ov) > partner_rank_index($auto)) ? $ov : $auto;
    $calc['auto'] = $auto; $calc['rank'] = $eff; $calc['honorary'] = $eff === $ov && $ov !== '' && $ov !== $auto;
    if ($eff !== ($p['rank_current'] ?: 'associate') || (int)$p['rank_points'] !== $calc['total']) {
        run("UPDATE partners SET rank_current=?, rank_points=?, rank_since=CASE WHEN ?<>COALESCE(rank_current,'associate') THEN ? ELSE rank_since END WHERE id=?", [$eff, $calc['total'], $eff, now(), $pid]);
    }
    if ($eff !== ($p['rank_current'] ?: 'associate')) {
        run("INSERT INTO partner_rank_log(partner_id,from_rank,to_rank,points,why,created_at) VALUES(?,?,?,?,?,?)", [$pid, $p['rank_current'] ?: 'associate', $eff, $calc['total'], $calc['honorary'] ? 'Honoured by Empre. ' . $p['honor_reason'] : 'Earned with ' . $calc['total'] . ' points', now()]);
        log_act('partner', $pid, 'Rank: ' . partner_rank_label($p['rank_current'] ?: 'associate') . ' → ' . partner_rank_label($eff));
        if ($announce && partner_rank_index($eff) > partner_rank_index($p['rank_current'] ?: 'associate'))
            partner_mail($p['email'], 'You are now an Empre ' . partner_rank_label($eff) . ' Partner', 'Congratulations, ' . partner_rank_label($eff) . ' Partner ' . PARTNER_RANKS[$eff][2], ($calc['honorary'] ? "Empre Technologies has honoured {$p['name']} with the rank of " . partner_rank_label($eff) . ".\n\n" . ($p['honor_reason'] ? $p['honor_reason'] . "\n\n" : '') : "Your support has earned {$p['name']} the rank of " . partner_rank_label($eff) . " Partner.\n\n") . 'Thank you for what you do for our scholars. See your rank and benefits in your partner portal.', 'See my rank', site_url('partner-rank'));
    }
    return $calc;
}
function partner_rank_next(string $rank, int $pts): ?array {
    $keys = array_keys(PARTNER_RANKS); $i = partner_rank_index($rank); if ($i >= count($keys) - 1) return null;
    $n = $keys[$i + 1]; $need = partner_rank_threshold($n); $from = partner_rank_threshold($rank);
    return ['rank' => $n, 'need' => $need, 'left' => max(0, $need - $pts), 'pct' => $need > $from ? (int)min(100, max(0, round(100 * ($pts - $from) / ($need - $from)))) : 100];
}

/* ------------------------------------------------------------------ photo + benefits */
function partner_photo_html(array $p, int $size = 64): string {
    $pf = q1("SELECT photo FROM partner_profile WHERE partner_id=?", [(int)$p['id']]);
    if (!empty($pf['photo'])) return '<img class="sd-av" style="width:' . $size . 'px;height:' . $size . 'px" src="partner-file.php?id=' . (int)$p['id'] . '&amp;v=' . substr(md5((string)$pf['photo']), 0, 6) . '" alt="">';
    return '<span class="sd-av ph" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . (int)($size / 2.7) . 'px;font-weight:800">' . e(student_initials($p['name'])) . '</span>';
}
const PARTNER_BENEFIT_KINDS = ['Cash benefit', 'Gift item', 'Travel and tour', 'Recognition award', 'Other'];
/** Creates a package for one partner and tells them to claim it. */
function partner_benefit_create(int $pid, array $d, string $by): int {
    $p = q1("SELECT * FROM partners WHERE id=?", [$pid]); if (!$p) return 0;
    $id = run("INSERT INTO partner_benefits(partner_id,kind,title,details,value,status,expires_on,created_by,created_at) VALUES(?,?,?,?,?,'Offered',?,?,?)", [$pid, $d['kind'], $d['title'], $d['details'], $d['value'], $d['expires_on'] ?: null, $by, now()]);
    log_act('partner', $pid, 'Benefit offered: ' . $d['title']);
    partner_mail($p['email'], 'A partner benefit is waiting for you: ' . $d['title'], 'You have a benefit to claim 🎁', "Empre Technologies has prepared a benefit for {$p['name']}.\n\n{$d['kind']}: {$d['title']}\n" . ($d['details'] ? $d['details'] . "\n" : '') . (partner_signed($pid) ? '' : "\nNote: you must sign the Partner Agreement in your portal before you can claim it.\n") . ($d['expires_on'] ? "\nPlease claim it by " . dt($d['expires_on']) . '.' : "\nPlease claim it from your partner portal."), 'Claim my benefit', site_url('partner-rank'));
    return $id;
}

/** Counts one visit to a Fellowship link (once per visitor per day, never bots). */
function partner_log_visit(int $pid): void {
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? ''); if ($ua === '' || preg_match('/bot|crawl|spider|preview|facebookexternalhit|whatsapp|slurp|curl|wget/i', $ua)) return;
    $v = substr(hash_hmac('sha256', client_ip() . '|' . $ua . '|' . date('Y-m-d'), identity_pepper()), 0, 20);
    if (!q1("SELECT 1 FROM partner_visits WHERE partner_id=? AND visitor=?", [$pid, $v])) run("INSERT INTO partner_visits(partner_id,visitor,visited_at) VALUES(?,?,?)", [$pid, $v, now()]);
}

/** Where an applicant is on the road from registration to active learner. Returns [step 1-5, label, steps[]]. */
function partner_stage(array $a): array {
    $st = (string)$a['status']; $enrolled = $st === 'Enrolled' || !empty($a['student_id']); $active = !empty($a['activated_at']);
    $assess = $a['score'] !== null || in_array($st, ['Scored', 'Invited', 'Enrolled', 'Waitlisted'], true);
    $invited = in_array($st, ['Invited', 'Enrolled'], true) || $enrolled;
    $step = $active ? 5 : ($enrolled ? 4 : ($invited ? 3 : ($assess ? 2 : 1)));
    $label = $active ? 'Active learner · application fee confirmed' : ($enrolled ? 'Enrolled · application fee pending' : ($invited ? 'Invited to enrol' : ($st === 'Waitlisted' ? 'Under review (waiting list)' : ($assess ? 'Assessment completed' : ($st === 'Assessing' ? 'Assessment in progress' : 'Registered · assessment not started')))));
    return [$step, $label, [['Registered', true], ['Assessment', $assess], ['Invited', $invited], ['Enrolled', $enrolled], ['Active', $active]]];
}

/** Applicants attributed to a partner, with the facts needed to work out their stage. Names and dates only. */
function partner_apps(int $pid): array {
    return q("SELECT a.id, a.name, a.status, a.score, a.student_id, a.applied_at, a.scored_at, a.invited_at, a.waitlisted_at, a.enrolled_at, c.title ctitle, COALESCE(a.updated_at, a.applied_at) upd, s.activated_at FROM sch_applicants a LEFT JOIN courses c ON c.id=a.course_id LEFT JOIN students s ON s.id=a.student_id WHERE a.partner_id=? AND " . PARTNER_LIVE . " ORDER BY a.id DESC LIMIT 500", [$pid]);
}
/** The "sign the agreement" panel shown in place of applicant details until the agreement is signed. */
function partner_locked_panel(int $n): string {
    return '<div class="sd-card" style="text-align:center;padding:34px 20px"><div style="font-size:38px">🔒</div><h2 style="margin:6px 0">' . ($n ? $n . ' ' . ($n === 1 ? 'person has' : 'people have') . ' registered through your link' : 'Your applicants will appear here') . '</h2>'
        . '<p class="muted" style="max-width:520px;margin:0 auto 14px">Applicant names, stages and points are released once you have signed the Partner Agreement. Nobody is lost: everyone who uses your link is already recorded against your Partner ID.</p><a class="btn btn-primary" href="partner-agreement.php">Sign the agreement</a></div>';
}
/** Name · applied · current status, one row per applicant. Each name opens that applicant's full journey. */
function partner_list_html(array $apps): string {
    if (!$apps) return '';
    $h = '<div class="p-tbl"><table><thead><tr><th>Name</th><th>Applied</th><th>Current status</th></tr></thead><tbody>';
    foreach ($apps as $r) { [$step, $lab] = partner_stage($r);
        $h .= '<tr><td><a href="partner-applicant.php?id=' . (int)$r['id'] . '"><b>' . e($r['name']) . '</b></a></td><td class="muted">' . e(dt($r['applied_at'])) . '</td><td><span class="p-st-pill s' . $step . '">' . e($lab) . '</span></td></tr>';
    }
    return $h . '</tbody></table></div>';
}
/** The full journey of one applicant, with the date each step was reached. [label, reached, date|null, note] */
function partner_journey(array $a): array {
    [$step] = partner_stage($a); $st = (string)$a['status'];
    $assessNote = $st === 'Assessing' ? 'In progress' : '';
    return [
        ['Registered', true, $a['applied_at'], ''],
        ['Assessment taken', $step >= 2, $a['scored_at'] ?: null, $assessNote],
        ['Invited to enrol', $step >= 3, $a['invited_at'] ?: null, $st === 'Waitlisted' ? 'Under review (waiting list)' : ''],
        ['Enrolled', $step >= 4, $a['enrolled_at'] ?: null, ''],
        ['Application fee confirmed · active learner', $step >= 5, $a['activated_at'] ?: null, ''],
    ];
}

/** A small ⓘ next to a label; hover, focus or tap shows the explanation. The stylesheet is printed once per page. */
function tip(string $text): string {
    static $css = false; $o = '';
    if (!$css) { $css = true; $o = '<style>' . '.tip{position:relative;display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:50%;background:#efe9e2;color:#373434;font:700 12px/1 Georgia,serif;cursor:help;margin-left:6px;vertical-align:middle;font-style:normal}.tip:hover,.tip:focus{background:#F77F00;color:#fff;outline:0}.tip:after{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;content:attr(data-tip);position:absolute;left:50%;top:calc(100% + 8px);transform:translateX(-50%);width:max-content;max-width:min(280px,80vw);background:#373434;color:#fff;font-family:inherit;font-weight:500;font-size:13px;line-height:1.4;padding:9px 12px;border-radius:10px;text-align:left;white-space:normal;opacity:0;pointer-events:none;transition:opacity .12s;z-index:50;box-shadow:0 6px 20px rgba(0,0,0,.2)}.tip:hover:after,.tip:focus:after{opacity:1}' . '</style>'; }
    return $o . '<span class="tip" tabindex="0" role="note" data-tip="' . e($text) . '" aria-label="' . e($text) . '">i</span>';
}
