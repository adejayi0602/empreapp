<?php
/* =====================================================================
 * PARTNERS: scholarship funders and referrers ("Edu Program Partner").
 *  - sign up at /partner, locked until an admin approves
 *  - each partner gets a "<Name> Fellowship" link (/fellowship/<slug>)
 *  - read-only statistics (summary figures only, Agreement section 7)
 *  - offerings (fund / refer / gadgets) and a signed Partner Agreement
 * ===================================================================== */
const PARTNER_TYPES = ['edu_program' => 'Edu Program Partner'];   // add more programme types here later
const PARTNER_AGR_VERSION = 'Scholarship Partnership Agreement, Cohort 1, 2027 (v1)';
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
    learn_add_cols($pdo, 'sch_applicants', ['partner_id' => 'INTEGER', 'id_flag' => "TEXT DEFAULT ''"]);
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
    $s = substr($s, 0, 40); $base = $s; $i = 1;
    while (q1("SELECT 1 FROM partners WHERE slug=?", [$s]) || in_array($s, ['admin', 'partner', 'tutor', 'staffs', 'signin'], true)) $s = $base . '-' . (++$i);
    return $s;
}
function partner_fellowship_url(array $p): string { return site_url('fellowship/' . $p['slug']); }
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
function partner_cohort_of(array $a): string { return cohort_for_date((string)$a['applied_at']) ?: 'Unassigned'; }
function partner_stats(int $pid): array {
    $apps = q("SELECT a.id, a.status, a.score, a.applied_at, a.student_id FROM sch_applicants a WHERE a.partner_id=? AND a.status<>'Voided'", [$pid]);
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
    ['7. Personal Data', ['Empre handles applicant data under the Nigeria Data Protection Act 2023. Empre will not give the Partner individual applicant details. The Partner will receive only summary figures, unless an applicant agrees in writing to be identified.']],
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
    $tabs = ['partner-dash.php' => ['Overview', $ok], 'partner-offerings.php' => ['My offerings', $ok], 'partner-agreement.php' => ['Agreement', true], 'partner-profile.php' => ['My profile', true]];
    echo '<section class="sd-top"><div class="container"><div class="sd-id"><span class="sd-av ph" style="width:64px;height:64px;font-size:22px;font-weight:800">' . e(student_initials($p['name'])) . '</span><div><h1>' . e($p['name']) . '</h1><p><b>' . e($p['code']) . '</b> · ' . e(PARTNER_TYPES[$p['partner_type']] ?? 'Partner') . ' · '
        . ($ok ? '<span class="sd-pill ok">Approved</span>' : '<span class="sd-pill warn">' . e(PARTNER_STATUS[$p['status']] ?? $p['status']) . '</span>') . '</p></div>'
        . (partner_viewas() ? '<a class="sd-out" href="admin/partners.php?id=' . (int)$p['id'] . '&amp;exit=1">Exit view-as</a>' : '<a class="sd-out" href="partner-logout.php">Sign out</a>') . '</div><nav class="sd-tabs" aria-label="Partner portal">';
    foreach ($tabs as $f => [$label, $on]) echo $on ? '<a href="' . $f . '" class="' . ($active === $f ? 'on' : '') . '">' . e($label) . '</a>' : '<span class="lock" title="Unlocks when Empre approves your account">' . e($label) . ' 🔒</span>';
    echo '</nav></div></section>';
    if (partner_viewas()) echo '<div style="background:#1d3557;color:#fff;text-align:center;padding:10px 16px;font-weight:600">👁 Administrator view: you are looking at this portal exactly as ' . e($p['name']) . ' sees it. It is read-only.</div>';
    if ($p['status'] === 'pending') echo '<div style="background:#FFF1DC;border-bottom:1px solid #F8D9A8;color:#8a4b00;text-align:center;padding:12px 16px;font-weight:700">⏳ Account pending approval. Most features stay locked until Empre approves your account. You can complete your profile and sign the agreement meanwhile.</div>';
    if ($p['disengage_req'] && $p['status'] === 'approved') echo '<div style="background:#fdecea;border-bottom:1px solid #f5c2bd;color:#8a1c14;text-align:center;padding:12px 16px;font-weight:700">Your request to disengage is with the Empre team. Your profile is locked while it is reviewed.</div>';
}
function partner_page_start(array $p, string $active): void {
    include __DIR__ . '/../inc/head.php'; partner_bar($p, $active);
    echo '<section class="section sd"><div class="container">';
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="alert ' . ($t === 'ok' ? 'ok' : 'fail') . '">' . e($m) . '</div>'; unset($_SESSION['flash']);
}
function partner_page_end(): void { echo '</div></section>'; include __DIR__ . '/../inc/foot.php'; }

/** The partner behind a Fellowship link, only while they are approved and have signed the agreement. */
function partner_for_link(string $slug): ?array {
    $slug = strtolower(preg_replace('/[^a-z0-9-]/', '', $slug)); if ($slug === '') return null;
    $p = q1("SELECT * FROM partners WHERE slug=? AND status='approved'", [$slug]);
    return ($p && partner_signed((int)$p['id'])) ? $p : null;
}
