<?php
require __DIR__ . '/../lib/admin_ui.php';
if (qv("SELECT COUNT(*) FROM admins") && !admin_user()) { admin_gateway_page(); exit; }   // /admin for visitors: choose staff sign-in or tutor sign-up
require_admin();
if (!can('dashboard')) redirect(home_page());     // e.g. Intake Officers land on "Add student"
$me = admin_user();
$c = fn($sql, $p = []) => (int)qv($sql, $p);
$cards = [];
if (can('contacts.view')) {
    $cards[] = ['hl', 'New contacts', $c("SELECT COUNT(*) FROM contacts WHERE status='New'"), $c("SELECT COUNT(*) FROM contacts WHERE status IN ('New','Contacted','Pending')") . ' open in total'];
}
if (can('students.view')) {
    $cards[] = ['', 'Students', $c("SELECT COUNT(*) FROM students"), $c("SELECT COUNT(*) FROM students WHERE status='Applied'") . ' awaiting review · ' . $c("SELECT COUNT(*) FROM students WHERE status='Enrolled'") . ' enrolled'];
}
if (can('billing.view')) {
    $revenue = (float)qv("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='Confirmed'");
    $outstanding = 0.0;
    foreach (q("SELECT * FROM students WHERE status NOT IN ('Withdrawn')") as $s) { $t = student_totals($s); if ($t['balance'] > 0) $outstanding += $t['balance']; }
    $cards[] = ['', 'Payments received', money($revenue), $c("SELECT COUNT(*) FROM payments WHERE status='Pending'") . ' payment(s) awaiting confirmation'];
    $cards[] = ['', 'Outstanding balance', money($outstanding), 'Across active students'];
}
$unassigned = can('tasks.viewall') ? q("SELECT t.*, s.name sname, s.student_code scode FROM tasks t LEFT JOIN students s ON s.id=t.student_id WHERE t.status='Not Assigned' ORDER BY t.id DESC LIMIT 8") : [];
$mine = q("SELECT t.*, s.name sname, s.student_code scode FROM tasks t LEFT JOIN students s ON s.id=t.student_id WHERE t.assigned_to=? AND t.status='In Progress' ORDER BY COALESCE(NULLIF(t.due_date,''),'9999'), t.id LIMIT 8", [$me['id']]);
$today = date('Y-m-d');
$followups = can('contacts.view') ? q("SELECT 'contact' t,id,name,next_action,follow_up FROM contacts WHERE follow_up<>'' AND follow_up<=? AND status NOT IN ('Enrolled','Closed')
                UNION ALL SELECT 'student',id,name,next_action,follow_up FROM students WHERE follow_up<>'' AND follow_up<=? AND status NOT IN ('Completed','Withdrawn') ORDER BY follow_up LIMIT 10", [$today, $today]) : [];
$recentS = can('students.view') ? q("SELECT * FROM students ORDER BY id DESC LIMIT 6") : [];
$recentC = can('contacts.view') ? q("SELECT * FROM contacts ORDER BY id DESC LIMIT 6") : [];
admin_head('Dashboard', 'dashboard'); ?>
<p class="muted" style="margin-top:0">Welcome back, <b style="color:var(--ink)"><?= e(explode(' ', $me['name'])[0]) ?></b> · <?= e(($me['title'] ? $me['title'] . ' · ' : '') . role_label($me['role'])) ?></p>

<?php
$gl = [];
if (can('students.view')) $gl[] = ['users', 'students.php', (int)qv("SELECT COUNT(*) FROM students"), 'Students'];
if (can('contacts.view')) $gl[] = ['mail', 'contacts.php', (int)qv("SELECT COUNT(*) FROM contacts"), 'Contacts'];
if (can('courses.view')) $gl[] = ['book', 'courses.php', (int)qv("SELECT COUNT(*) FROM courses"), 'Courses'];
if (can('services.manage')) $gl[] = ['globe', 'services.php', (int)qv("SELECT COUNT(*) FROM services WHERE active=1"), 'Live services'];
if (can('assess.manage')) { $gl[] = ['award', 'assessments.php', (int)qv("SELECT COUNT(*) FROM sch_applicants"), 'Scholarship applicants']; $gl[] = ['users', 'cohorts.php', (int)qv("SELECT COUNT(*) FROM cohorts"), 'Cohorts']; }
$tpl = fn(string $ic) => '<svg class="ai"><use href="#a-' . $ic . '"/></svg>';
?>
<div class="welcome" id="welcome">
  <div class="welcome-top"><h2>Welcome to Empre Admin</h2><p>Everything for the website, Empre Academy and your clients, in one place. Here are some shortcuts to get you going.</p></div>
  <button class="dismiss" type="button" onclick="document.getElementById('welcome').style.display='none';try{localStorage.setItem('adm_welcome','0')}catch(e){}">Dismiss</button>
  <div class="welcome-cols">
    <div><h4>Get started</h4>
      <?php if (can('students.create')): ?><a href="student-new.php"><?= $tpl('plus') ?>Add a student</a><?php endif; ?>
      <?php if (can('contacts.view')): ?><a href="contacts.php"><?= $tpl('mail') ?>Review new contacts</a><?php endif; ?>
      <?php if (can('services.manage')): ?><a href="services.php"><?= $tpl('globe') ?>Edit website services</a><?php endif; ?>
      <a href="appearance.php"><?= $tpl('gear') ?>Choose your admin colour scheme</a></div>
    <div><h4>Next steps</h4>
      <?php if (can('assess.manage')): ?><a href="assessments.php"><?= $tpl('award') ?>Review scholarship applicants</a><a href="cohorts.php"><?= $tpl('users') ?>Manage cohorts</a><?php endif; ?>
      <?php if (can('assess.manage')): ?><a href="maillog.php"><?= $tpl('mail') ?>Check the email log</a><?php endif; ?>
      <?php if (can('seo.view')): ?><a href="seo.php"><?= $tpl('globe') ?>Improve SEO &amp; visibility</a><?php endif; ?></div>
    <div><h4>More actions</h4>
      <a href="../index.php" target="_blank" rel="noopener"><?= $tpl('ext') ?>Visit the website</a>
      <a href="<?= e(conversastore_url()) ?>" target="_blank" rel="noopener"><?= $tpl('ext') ?>Conversa Store</a>
      <a href="<?= e(conversa_url()) ?>" target="_blank" rel="noopener"><?= $tpl('ext') ?>Conversa AI</a>
      <?php if (is_super()): ?><a href="appearance.php"><?= $tpl('gear') ?>Website theme &amp; fonts</a><?php endif; ?></div>
  </div>
</div>
<script>try{if(localStorage.getItem('adm_welcome')==='0')document.getElementById('welcome').style.display='none'}catch(e){}</script>
<div class="wp-cols">
  <div class="card"><h3>At a glance</h3><ul class="glance"><?php foreach ($gl as [$ic, $href, $n, $lab]): ?><li><a href="<?= e($href) ?>"><?= $tpl($ic) ?><span><b><?= $n ?></b> <?= e($lab) ?></span></a></li><?php endforeach; ?></ul>
    <p class="muted small" style="margin:12px 0 0">Website theme: <b><?= e(SITE_THEMES[site_theme()][0]) ?></b> · Admin scheme: <b><?= e(ADMIN_SCHEMES[admin_scheme()][0]) ?></b></p></div>
  <div class="card"><h3>Our products</h3><div class="prod-links">
    <a href="<?= e(conversastore_url()) ?>" target="_blank" rel="noopener"><svg class="ai"><use href="#a-globe"/></svg><span><b>Conversa Store</b><small>Multi-tenant e-commerce platform · conversastore.com</small></span></a>
    <a href="<?= e(conversa_url()) ?>" target="_blank" rel="noopener"><svg class="ai"><use href="#a-mail"/></svg><span><b>Conversa AI</b><small>WhatsApp &amp; website AI assistant</small></span></a></div></div>
</div><?php if (can('billing.manage') && ($pq = (int)qv("SELECT COUNT(*) FROM payments WHERE by_student=1 AND status='Pending'"))): ?>
<div class="card" style="border-left:6px solid #F77F00;background:#fff7ea;margin-bottom:18px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><div><b style="font-size:17px">💳 <?= $pq ?> student payment<?= $pq > 1 ? 's' : '' ?> waiting to be confirmed</b><br><span class="muted">Students have said they paid the application fee. Confirm to unlock their dashboards.</span></div><a class="btn" href="pay-queue.php">Review payments</a></div>
<?php endif; ?>
<?php if (is_super() || can('courses.edit') || can('assess.manage')): $em = enrol_master(); $ec = enrol_counts(); $myId = (int)(admin_user()['id'] ?? 0);
  $pend = q("SELECT * FROM enrol_requests WHERE status='Pending' ORDER BY id"); $mine = $myId ? q1("SELECT * FROM enrol_requests WHERE requested_by_id=? ORDER BY id DESC LIMIT 1", [$myId]) : null; $flip = $em === 'on' ? 'off' : 'on'; ?>
<div class="card" style="border-left:6px solid <?= $em === 'on' ? '#F77F00' : '#373434' ?>;margin-bottom:18px">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap">
    <div><b style="font-size:17px">🎓 Training enrolment: master setting</b><br>
      <span style="font-size:20px;font-weight:800;color:<?= $em === 'on' ? '#B85A00' : '#373434' ?>"><?= $em === 'on' ? 'All training on scholarship' : 'Scholarship off: normal paid enrolment' ?></span><br>
      <span class="muted"><?= (int)$ec['scholarship'] ?> course(s) on the scholarship · <?= (int)$ec['direct'] ?> normal · <?= (int)$ec['closed'] ?> closed · <?= (int)$ec['own'] ?> with their own setting (these ignore the master) · <a href="courses.php">Manage courses</a></span></div>
    <?php if (is_super()): ?><form method="post" action="enrol-mode.php" onsubmit="return confirm('<?= $flip === 'off' ? 'Switch the scholarship OFF for all courses that follow the master setting? They will enrol normally and pay the course fee. Invited applicants keep their scholarship link.' : 'Switch ALL courses that follow the master setting to the scholarship? Visitors will apply and take the assessment instead of signing up directly.' ?>')"><?= csrf_field() ?><input type="hidden" name="action" value="set"><input type="hidden" name="to" value="<?= $flip ?>"><button class="btn"><?= $flip === 'off' ? 'Turn scholarship OFF for all' : 'Turn scholarship ON for all' ?></button></form><?php endif; ?>
  </div>
  <?php if (!is_super()): ?>
    <form method="post" action="enrol-mode.php" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="request"><input type="hidden" name="to" value="<?= $flip ?>">
      <div class="f" style="margin:0;flex:1;min-width:240px"><label>Only the Super Admin can change this. Ask for: <b><?= $flip === 'off' ? 'scholarship OFF for all' : 'scholarship ON for all' ?></b></label><input name="reason" maxlength="300" placeholder="Reason for the request" required></div><button class="btn sm">Request approval</button></form>
    <?php if ($mine): ?><p class="small muted" style="margin:8px 0 0">Your last request: <b><?= e($mine['status']) ?></b> (<?= e($mine['to_mode'] === 'on' ? 'scholarship on' : 'scholarship off') ?>, <?= e(dt($mine['created_at'], 'j M, g:ia')) ?>)</p><?php endif; ?>
  <?php endif; ?>
  <?php if (is_super() && $pend): foreach ($pend as $r): ?>
    <form method="post" action="enrol-mode.php" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:12px;padding:10px 12px;background:#fff7ea;border-radius:10px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <span style="flex:1;min-width:240px"><b><?= e($r['requested_by']) ?></b> asks to turn the scholarship <b><?= $r['to_mode'] === 'on' ? 'ON' : 'OFF' ?></b> for all.<br><span class="muted small"><?= e($r['reason']) ?> · <?= e(dt($r['created_at'], 'j M, g:ia')) ?></span></span>
      <button class="btn sm" name="action" value="approve">Approve</button><button class="btn sm ghost" name="action" value="decline">Decline</button></form>
  <?php endforeach; endif; ?>
</div>
<?php endif; ?>
<?php if (can('assess.manage')): $sa = (int)qv("SELECT COUNT(*) FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE a.status='Scored' AND a.score >= COALESCE(c.assess_cutoff, ?)", [(int)sch('cutoff')]); $st = (int)qv("SELECT COUNT(*) FROM sch_tickets WHERE status='Open'"); if ($sa || $st): ?>
<div class="card" style="border-left:6px solid #373434;margin-bottom:18px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap"><div><b style="font-size:17px">📝 Scholarship intake</b><br><span class="muted"><?= $sa ?> applicant<?= $sa === 1 ? '' : 's' ?> above the cut-off waiting for a decision · <?= $st ?> open support request<?= $st === 1 ? '' : 's' ?></span></div><div><a class="btn" href="assessments.php">Review assessments</a> <a class="btn ghost" href="support-tickets.php">Support requests</a></div></div>
<?php endif; endif; ?>
<?php if ($cards): ?><div class="grid g4" style="margin-bottom:18px">
<?php foreach ($cards as [$cls, $label, $val, $sub]): ?><div class="card stat <?= $cls ?>"><small><?= e($label) ?></small><b><?= e($val) ?></b><span><?= e($sub) ?></span></div><?php endforeach; ?></div><?php endif; ?>

<div class="grid g2" style="margin-bottom:18px">
<?php if (can('tasks.viewall')): ?>
  <div class="card"><h3>Needs assigning <?= $unassigned ? '<span class="b b-not-assigned">' . count($unassigned) . '</span>' : '' ?></h3>
  <?php if ($unassigned): ?><div class="tw"><table><tbody><?php foreach ($unassigned as $k): ?><tr><td><a href="task.php?id=<?= $k['id'] ?>"><b><?= e($k['title']) ?></b></a><br><span class="muted small"><?= e($k['sname'] ?: '') ?> <?= e($k['scode'] ?: '') ?></span></td><td class="num"><a class="btn sm <?= is_super() ? '' : 'ghost' ?>" href="task.php?id=<?= $k['id'] ?>"><?= is_super() ? 'Assign' : 'Open' ?></a></td></tr><?php endforeach; ?></tbody></table></div>
  <?php else: ?><p class="muted">Every task has an owner. ✓</p><?php endif; ?></div>
<?php endif; ?>
  <div class="card"><h3>My tasks in progress</h3>
  <?php if ($mine): ?><div class="tw"><table><tbody><?php foreach ($mine as $k): $late = $k['due_date'] && $k['due_date'] < $today; ?><tr><td><a href="task.php?id=<?= $k['id'] ?>"><b><?= e($k['title']) ?></b></a><br><span class="muted small"><?= e($k['sname'] ?: '') ?> <?= e($k['scode'] ?: '') ?><?= $k['due_date'] ? ' · due ' . e(dt($k['due_date'])) . ($late ? ' (overdue)' : '') : '' ?></span></td><td class="num"><a class="btn sm ghost" href="task.php?id=<?= $k['id'] ?>">Open</a></td></tr><?php endforeach; ?></tbody></table></div>
  <?php else: ?><p class="muted">Nothing assigned to you right now.</p><?php endif; ?></div>
</div>

<?php if ($followups): ?><div class="card"><h3>Follow-ups due</h3><div class="tw"><table><tbody>
<?php foreach ($followups as $f): ?><tr><td><?= badge($f['t'] === 'contact' ? 'Contact' : 'Student') ?></td><td><b><?= e($f['name']) ?></b></td><td><?= e($f['next_action'] ?: '—') ?></td><td class="muted"><?= e(dt($f['follow_up'])) ?></td><td class="num"><a class="btn sm ghost" href="<?= $f['t'] === 'contact' ? 'contact' : 'student' ?>.php?id=<?= (int)$f['id'] ?>">Open</a></td></tr><?php endforeach; ?>
</tbody></table></div></div><?php endif; ?>
<div class="grid g2">
<?php if (can('students.view')): ?>
  <div class="card"><h3>Latest applications</h3><div class="tw"><table><thead><tr><th>Student</th><th>Course</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($recentS as $s): ?><tr><td><a href="student.php?id=<?= $s['id'] ?>"><b><?= e($s['name']) ?></b></a><br><span class="muted small"><?= e($s['student_code']) ?></span></td><td><?= e($s['course_title']) ?></td><td><?= badge($s['status']) ?></td></tr><?php endforeach; ?>
  <?php if (!$recentS): ?><tr><td class="muted">No applications yet.</td></tr><?php endif; ?></tbody></table></div><p style="margin:14px 0 0"><a href="students.php" class="btn sm ghost">All students</a></p></div>
<?php endif; if (can('contacts.view')): ?>
  <div class="card"><h3>Latest contacts</h3><div class="tw"><table><thead><tr><th>Name</th><th>Interest</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($recentC as $s): ?><tr><td><a href="contact.php?id=<?= $s['id'] ?>"><b><?= e($s['name']) ?></b></a><br><span class="muted small"><?= e(dt($s['created_at'])) ?></span></td><td><?= e($s['service'] ?: 'General') ?></td><td><?= badge($s['status']) ?></td></tr><?php endforeach; ?>
  <?php if (!$recentC): ?><tr><td class="muted">No contacts yet.</td></tr><?php endif; ?></tbody></table></div><p style="margin:14px 0 0"><a href="contacts.php" class="btn sm ghost">All contacts</a></p></div>
<?php endif; ?>
</div>
<?php admin_foot();
