<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

const CONTACT_STATUSES = ['New', 'Contacted', 'Pending', 'Enrolled', 'Closed'];
const PAY_METHODS = ['Bank transfer', 'Cash', 'POS / Card', 'Online payment', 'Other'];

/* =====================================================================
 * ACCESS LEVELS  (edit ROLE_PERMS to change what each level can do)
 *   Job titles (CEO, Sales, …) are labels only. Access comes from the level.
 * ===================================================================== */
const ROLES = [
    'super_admin' => ['label' => 'Super Admin',                 'desc' => 'Full access: manage everything, delete records, assign tasks, manage staff and settings.'],
    'manager'     => ['label' => 'Level 1 · Administrator',     'desc' => 'Manage students, payments, contacts and courses. Can edit but can NOT delete anything.'],
    'billing'     => ['label' => 'Level 2 · Billing Officer',   'desc' => 'View students (read-only). Manage invoices, payments and receipts only. No creating/editing students, no deleting.'],
    'intake'      => ['label' => 'Level 3 · Intake Officer',    'desc' => 'Can only add new students. No billing and no other administration.'],
    'moderator'   => ['label' => 'Moderator',                   'desc' => 'Sees every student and tutor dashboard and manages the class schedule for all courses. Cannot grade, change fees, approve, issue certificates or change settings.'],
    'staff'       => ['label' => 'New staff · awaiting access', 'desc' => 'Joined through the staff sign-up page. Can sign in and complete their own profile only. An admin gives them a real access level to unlock features.'],
    'tutor'       => ['label' => 'Tutor',                       'desc' => 'Manages only the courses assigned to them: assessments, assignments, capstone, schedule and links, and grades only the students assigned to them.'],
];
const ROLE_PERMS = [
    'super_admin' => ['*'],
    'manager'     => ['dashboard', 'contacts.view', 'contacts.edit', 'students.view', 'students.create', 'students.edit',
                      'courses.view', 'courses.edit', 'billing.view', 'billing.manage', 'docs.view', 'tasks.viewall', 'seo.view', 'seo.pages', 'teach.view', 'assess.manage', 'partners.manage'],
    'billing'     => ['dashboard', 'students.view', 'billing.view', 'billing.manage', 'docs.view'],
    'intake'      => ['students.create'],
    'moderator'   => ['teach.view', 'schedule.manage'],
    'tutor'       => ['teach.own', 'schedule.manage'],
    'staff'       => [],
];
/* Permissions only the Super Admin has (via '*'):
 *   contacts.delete · students.delete · courses.delete · billing.delete (delete invoice/payment)
 *   seo.manage (business profile, technical SEO, redirects, tracking) · settings.manage · staff.manage · tasks.assign · services.manage (add/edit/hide/delete website services) */

/** The signed-in staff member, re-read from the database on every request so
 *  role changes and suspensions take effect immediately. */
function admin_user(): ?array {
    static $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    $id = (int)($_SESSION['admin']['id'] ?? 0);
    if ($id) {
        $u = q1("SELECT id,name,email,title,role,active,status FROM admins WHERE id=?", [$id]);
        if ($u && (int)$u['active'] === 1 && ($u['status'] ?? 'active') === 'active' && isset(ROLES[$u['role']])) { $cache = $u; $_SESSION['admin']['name'] = $u['name']; }
        else unset($_SESSION['admin']);
    }
    return $cache;
}
function can(string $perm): bool {
    $u = admin_user();
    if (!$u) return false;
    $p = ROLE_PERMS[$u['role']] ?? [];
    return in_array('*', $p, true) || in_array($perm, $p, true);
}
function is_super(): bool { return (admin_user()['role'] ?? '') === 'super_admin'; }
function role_label(string $r): string { return ROLES[$r]['label'] ?? $r; }
function home_page(): string {
    if ((admin_user()['role'] ?? '') === 'staff') return 'my-profile.php';
    if (in_array(admin_user()['role'] ?? '', ['tutor', 'moderator'], true)) return 'teach.php';
    return can('dashboard') ? 'index.php' : (can('students.create') ? 'student-new.php' : 'tasks.php');
}
function require_admin(): void {
    if (!qv("SELECT COUNT(*) FROM admins")) redirect('setup.php');
    if (!admin_user()) { flash('Please sign in.', 'err'); redirect('login.php'); }
    mfa_enforce();
}
function deny(): never {
    http_response_code(403);
    admin_head('Access denied');
    echo '<div class="card" style="max-width:640px"><h3>You do not have permission to do this</h3><p class="muted">Your access level (' . e(role_label(admin_user()['role'])) . ') does not include this action. Please contact the Super Admin if you need access.</p><a class="btn" href="' . e(home_page()) . '">Back to my dashboard</a></div>';
    admin_foot(); exit;
}
/** Use at the top of a page (view) or before a POST action (enforcement). */
function require_perm(string $perm): void { if (!can($perm)) deny(); }

function badge(string $s): string {
    return '<span class="b b-' . e(strtolower(preg_replace('/[^a-z0-9]+/i', '-', $s))) . '">' . e($s) . '</span>';
}
function opts(array $list, string $sel = ''): string {
    $o = '';
    foreach ($list as $v) $o .= '<option' . ($v === $sel ? ' selected' : '') . '>' . e($v) . '</option>';
    return $o;
}
/** Active staff as <option>s for task assignment. */
function staff_options(?int $sel = null, string $blank = 'Not assigned'): string {
    $o = '<option value="">' . e($blank) . '</option>';
    foreach (q("SELECT id,name,title FROM admins WHERE active=1 ORDER BY name") as $a)
        $o .= '<option value="' . $a['id'] . '"' . ($sel === (int)$a['id'] ? ' selected' : '') . '>' . e($a['name'] . ($a['title'] ? ' — ' . $a['title'] : '')) . '</option>';
    return $o;
}

function admin_head(string $title, string $active = ''): void {
    $u = admin_user();
    $myOpen = (int)qv("SELECT COUNT(*) FROM tasks WHERE assigned_to=? AND status='In Progress'", [$u['id'] ?? 0]);
    $nav = [];
    if (can('dashboard'))     $nav['dashboard'] = ['index.php', 'Dashboard', 0];
    if (can('contacts.view')) $nav['contacts']  = ['contacts.php', 'Contacts', (int)qv("SELECT COUNT(*) FROM contacts WHERE status='New'")];
    if (can('students.view')) $nav['students']  = ['students.php', 'Students', (int)qv("SELECT COUNT(*) FROM enrollments WHERE status='Pending'")];
    elseif (can('students.create')) $nav['studentnew'] = ['student-new.php', 'Add student', 0];
    if (can('billing.manage')) $nav['payq'] = ['pay-queue.php', '💳 Payments to confirm', (int)qv("SELECT COUNT(*) FROM payments WHERE by_student=1 AND status='Pending'")];
    if (can('courses.view'))  $nav['courses']   = ['courses.php', 'Courses', 0];
    if (can('assess.manage')) {
        $nav['_hs'] = ['', 'Scholarship intake', -1];
        $nav['assess'] = ['assessments.php', '📝 Assessments', (int)qv("SELECT COUNT(*) FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE a.status='Scored' AND a.score >= COALESCE(c.assess_cutoff, ?)", [(int)sch('cutoff')])];
        $nav['tickets'] = ['support-tickets.php', '🆘 Support requests', (int)qv("SELECT COUNT(*) FROM sch_tickets WHERE status='Open'")];
        $nav['qbank'] = ['assessment-questions.php', 'Question bank', 0];
        $nav['asettings'] = ['assessment-settings.php', 'Intake settings', 0];
        $nav['cohorts'] = ['cohorts.php', '👥 Cohorts', 0];
    }
    if (can('partners.manage')) $nav['partners'] = ['partners.php', '🤝 Partners', (int)qv("SELECT COUNT(*) FROM partners WHERE status='pending'") + (int)qv("SELECT COUNT(*) FROM partners WHERE disengage_req=1 AND status='approved'")];
    if (teach_level() !== '') {   // Teaching & learning: tutors and moderators live here; admins can reach it too
        $own = teach_level() === 'own';
        $nav['_ht'] = ['', 'Teaching & learning', -1];
        $nav['teach'] = ['teach.php', $own ? 'My dashboard' : 'Teaching overview', 0];
        $nav['teachstudents'] = ['teach-students.php', $own ? 'My students' : 'All students', 0];
        $nav['teachsched'] = ['teach-schedule.php', 'Class schedule', 0];
        $nav['announce'] = ['announcements.php', '📣 Announcements', 0];
        if (in_array(teach_level(), ['all', 'own'], true)) $nav['challenges'] = ['challenges.php', '🎯 Challenges & badges', (int)qv("SELECT COUNT(*) FROM challenge_entries WHERE status='Submitted'") + (int)qv("SELECT COUNT(*) FROM challenges WHERE status='pending'")];
        if (teach_level() !== '') $nav['badges'] = ['badges.php', '🏅 Badge catalogue', 0];
        $nav['cm'] = ['../community.php', '💬 Community', 0];
        if (in_array(admin_user()['role'] ?? '', ['super_admin', 'moderator'], true)) $nav['cmmanage'] = ['community.php', 'Community & channels', 0];
        if (is_super()) {
            $nav['learnsettings'] = ['learning-settings.php', 'Scholarship settings', 0];
            $nav['certs'] = ['certificates.php', 'Certificates', 0];
            $nav['prizes'] = ['prizes.php', '🏆 Cohort prizes', 0];
            $nav['weekly'] = ['weekly.php', '🌟 Weekly winners', 0];
            $nav['tutors'] = ['learning-tutors.php', 'Tutors & courses', 0];
        }
        if (!in_array(admin_user()['role'] ?? '', ['tutor', 'moderator'], true)) $nav['_hg'] = ['', 'Tasks & admin', -1];
    }
    if (!in_array($u['role'] ?? '', ['tutor', 'moderator', 'staff'], true)) $nav['tasks'] = ['tasks.php', can('tasks.viewall') ? 'Tasks' : 'My tasks', $myOpen];
    if (!in_array($u['role'] ?? '', ['tutor', 'moderator', 'staff'], true)) $nav['_h4'] = ['', 'Website & system', -1];
    if (can('assess.manage')) $nav['maillog'] = ['maillog.php', 'Email log', 0];
    if (can('settings.manage')) $nav['emailset'] = ['email-settings.php', 'Email settings', 0];
    if (can('seo.view')) $nav['seo'] = ['seo.php', 'SEO & Visibility', 0];
    if (can('services.manage')) $nav['services'] = ['services.php', 'Services', 0];
    if (is_super()) { $__sh = (function_exists('guard_health') ? guard_health() : ['level' => 'ok']); $nav['security'] = ['security.php', '🛡️ Security', in_array($__sh['level'], ['critical', 'high']) ? array_sum(array_intersect_key($__sh['open'] ?? [], ['critical' => 1, 'high' => 1])) : 0]; }
    if (can('staff.manage'))  $nav['staff']     = ['staff.php', 'Staff & access', (int)qv("SELECT COUNT(*) FROM admins WHERE status='pending' OR (role='staff' AND status='active' AND active=1)")];
    $nav['myprofile'] = ['my-profile.php', 'My profile', 0];
    $nav['mysecurity'] = ['my-security.php', 'Account security', 0];
    $nav['appearance'] = ['appearance.php', 'Appearance', 0];
    $nav['settings'] = ['settings.php', can('settings.manage') ? 'Settings' : 'My account', 0];
    header('X-Robots-Tag: noindex, nofollow');

    // WordPress-style menu: top-level items with icons; sub-items open under the active one.
    $groups = [
        ['dash',   'dashboard', 'Dashboard',   ['dashboard']],
        ['mail',   'contacts',  'Contacts',    ['contacts']],
        ['users',  'students',  'Students',    ['students', 'studentnew', 'payq']],
        ['book',   'courses',   'Courses',     ['courses', 'tutors', 'certs']],
        ['award',  'scholar',   'Scholarship', ['assess', 'tickets', 'qbank', 'asettings', 'cohorts', 'partners', 'learnsettings']],
        ['grad',   'teaching',  'Teaching',    ['teach', 'teachstudents', 'teachsched', 'announce']],
        ['trophy', 'engage',    'Engagement',  ['challenges', 'badges', 'cm', 'cmmanage', 'weekly', 'prizes']],
        ['check',  'tasks',     'Tasks',       ['tasks']],
        ['globe',  'website',   'Website',     ['services', 'seo', 'appearance']],
        ['gear',   'system',    'System',      ['security', 'maillog', 'emailset', 'staff', 'settings']],
        ['user',   'account',   'My account',  ['myprofile', 'mysecurity']],
    ];
    if (!is_super()) { $groups[8][3] = ['services', 'seo']; $groups[10][3][] = 'appearance'; }
    $strip = fn(string $l) => trim(preg_replace('/^[^\p{L}\p{N}]+/u', '', $l));
    $menuHtml = ''; $bell = 0;
    foreach ($groups as [$ico, $gid, $glabel, $keys]) {
        $kids = [];
        foreach ($keys as $k) if (isset($nav[$k]) && $nav[$k][2] !== -1) $kids[$k] = $nav[$k];
        if (!$kids) continue;
        $count = 0; foreach ($kids as $kk) $count += max(0, (int)$kk[2]);
        if ($gid !== 'account') $bell += $count;
        $open = isset($kids[$active]);
        $first = reset($kids);
        if (count($kids) === 1) { $glabel = $glabel === 'Dashboard' || $glabel === 'Contacts' || $glabel === 'Tasks' ? $glabel : $strip($first[1]); $first = reset($kids); }
        $menuHtml .= '<div class="mi' . ($open ? ' cur' : '') . (count($kids) > 1 ? ' has-kids' : '') . '"><a class="mt" href="' . e($first[0]) . '"><svg class="ai" aria-hidden="true" viewBox="0 0 24 24"><use href="#a-' . $ico . '"/></svg><span class="lbl">' . e($glabel) . '</span>' . ($count ? '<i class="bub">' . $count . '</i>' : '') . '</a>';
        if (count($kids) > 1) {
            $menuHtml .= '<div class="sub"><div class="sub-h">' . e($glabel) . '</div>';
            foreach ($kids as $k => [$href, $label, $n]) $menuHtml .= '<a href="' . e($href) . '" class="' . ($active === $k ? 'on' : '') . '">' . e($strip($label)) . ($n > 0 ? '<i class="bub">' . $n . '</i>' : '') . '</a>';
            $menuHtml .= '</div>';
        }
        $menuHtml .= '</div>';
    }
    $initial = strtoupper(mb_substr((string)($u['name'] ?? '?'), 0, 1));
    $icons = '<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>'
      . '<symbol id="a-dash" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></symbol>'
      . '<symbol id="a-mail" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></symbol>'
      . '<symbol id="a-users" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></symbol>'
      . '<symbol id="a-book" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V3H6.5A2.5 2.5 0 0 0 4 5.5z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/></symbol>'
      . '<symbol id="a-award" viewBox="0 0 24 24"><circle cx="12" cy="8" r="6"/><path d="M15.5 13.5 17 22l-5-3-5 3 1.5-8.5"/></symbol>'
      . '<symbol id="a-grad" viewBox="0 0 24 24"><path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></symbol>'
      . '<symbol id="a-trophy" viewBox="0 0 24 24"><path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/></symbol>'
      . '<symbol id="a-check" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="m8 12 3 3 5-6"/></symbol>'
      . '<symbol id="a-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></symbol>'
      . '<symbol id="a-gear" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></symbol>'
      . '<symbol id="a-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></symbol>'
      . '<symbol id="a-bell" viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></symbol>'
      . '<symbol id="a-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>'
      . '<symbol id="a-home" viewBox="0 0 24 24"><path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/></symbol>'
      . '<symbol id="a-menu" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></symbol>'
      . '<symbol id="a-collapse" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m13 8-4 4 4 4"/></symbol>'
      . '<symbol id="a-ext" viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6M10 14 21 3"/></symbol>'
      . '</defs></svg>';
    $newLinks = '';
    if (can('students.create')) $newLinks .= '<a href="student-new.php">Student</a>';
    $newLinks .= '<a href="tasks.php">Task</a>';
    if (can('services.manage')) $newLinks .= '<a href="service-edit.php">Service</a>';
    echo '<!DOCTYPE html><html lang="en" data-scheme="' . e(admin_scheme()) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>' . e($title) . ' | Empre Admin</title>
<link rel="icon" href="../assets/img/favicon.png">
<link rel="stylesheet" href="../assets/css/admin.css"><link rel="stylesheet" href="../assets/css/admin-wp.css?v=1"></head><body>' . $icons . '
<div class="adminbar" role="navigation" aria-label="Admin bar">
  <button class="ab-burger" type="button" aria-label="Menu" onclick="document.getElementById(\'side\').classList.toggle(\'open\')"><svg class="ai"><use href="#a-menu"/></svg></button>
  <a class="ab-item ab-site" href="' . e(home_page()) . '"><img src="../assets/img/logo-icon.png" alt="" height="22"><span>Empre Technologies</span></a>
  <a class="ab-item" href="../index.php" target="_blank" rel="noopener"><svg class="ai"><use href="#a-home"/></svg><span class="hide-s">Visit site</span></a>
  <div class="ab-dd"><button class="ab-item" type="button" aria-haspopup="true"><svg class="ai"><use href="#a-plus"/></svg><span class="hide-s">New</span></button><div class="ab-menu">' . $newLinks . '</div></div>
  <span class="ab-grow"></span>
  <span class="ab-item ab-bell" title="Items needing attention"><svg class="ai"><use href="#a-bell"/></svg>' . ($bell ? '<i class="bub">' . $bell . '</i>' : '') . '</span>
  <div class="ab-dd right"><button class="ab-item ab-me" type="button" aria-haspopup="true"><span class="ab-hi hide-s">Howdy, <b>' . e(explode(' ', (string)($u['name'] ?? ''))[0]) . '</b></span><span class="ab-av">' . e($initial) . '</span></button>
    <div class="ab-menu"><div class="ab-who"><b>' . e($u['name'] ?? '') . '</b><small>' . e(($u && $u['title'] ? $u['title'] . ' · ' : '') . ($u ? role_label($u['role']) : '')) . '</small></div><a href="my-profile.php">Edit profile</a><a href="my-security.php">Account security</a><a href="appearance.php">Appearance</a><a href="logout.php">Log out</a></div></div>
</div>
<div class="shell"><aside class="side" id="side"><nav class="wpmenu" aria-label="Admin menu">' . $menuHtml . '</nav>
<button class="collapse" type="button" id="collapse"><svg class="ai"><use href="#a-collapse"/></svg><span class="lbl">Collapse menu</span></button></aside>
<div class="main"><header class="top"><h1>' . e($title) . '</h1></header><div class="content">';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) echo '<div class="flash ' . e($type) . '">' . e($msg) . '</div>';
    unset($_SESSION['flash']); echo mfa_banner_html();
}
function admin_foot(): void { echo '</div></div></div><script>document.querySelectorAll("form[data-confirm]").forEach(function(f){f.addEventListener("submit",function(e){if(!confirm(f.dataset.confirm))e.preventDefault()})});
(function(){var d=document,b=d.body;try{if(localStorage.getItem("adm_fold")==="1")b.classList.add("folded")}catch(e){}
var c=d.getElementById("collapse");if(c)c.addEventListener("click",function(){b.classList.toggle("folded");try{localStorage.setItem("adm_fold",b.classList.contains("folded")?"1":"0")}catch(e){}});
d.querySelectorAll(".ab-dd > button").forEach(function(x){x.addEventListener("click",function(e){e.stopPropagation();var p=x.parentNode,o=p.classList.contains("open");d.querySelectorAll(".ab-dd.open").forEach(function(y){y.classList.remove("open")});if(!o)p.classList.add("open")})});
d.addEventListener("click",function(){d.querySelectorAll(".ab-dd.open").forEach(function(y){y.classList.remove("open")})});
d.querySelectorAll(".mi.has-kids > .mt").forEach(function(a){a.addEventListener("click",function(e){if(window.innerWidth<=820){e.preventDefault();a.parentNode.classList.toggle("cur")}})});})();</script></body></html>'; }

function activity_box(string $entity, int $id): void {
    $rows = q("SELECT * FROM activity WHERE entity=? AND entity_id=? ORDER BY id DESC LIMIT 30", [$entity, $id]);
    echo '<div class="card"><h3>Activity log</h3>';
    if (!$rows) echo '<p class="muted">No activity yet.</p>';
    echo '<ul class="log">';
    foreach ($rows as $r) echo '<li><span>' . e(dt($r['created_at'], 'd M Y, H:i')) . ' · ' . e($r['admin']) . '</span>' . e($r['text']) . '</li>';
    echo '</ul></div>';
}

/** Where to go after a task action (only allows safe internal admin pages). */
function safe_back(string $fallback): string {
    $b = post('back', 120);
    return preg_match('/^(student|task|tasks)\.php(\?[A-Za-z0-9=&_%-]*)?$/', $b) ? $b : $fallback;
}
