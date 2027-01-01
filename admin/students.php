<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('students.view');
$fs = $_GET['status'] ?? ''; $fc = (int)($_GET['course'] ?? 0); $fq = trim($_GET['q'] ?? ''); $fp = (string)($_GET['partner'] ?? ''); $fa = (string)($_GET['from'] ?? ''); $fb = (string)($_GET['to'] ?? '');
$where = []; $p = [];
if (in_array($fs, STUDENT_STATUSES, true)) { $where[] = 's.status=?'; $p[] = $fs; }
if ($fc) { $where[] = 's.course_id=?'; $p[] = $fc; }
if ($fq !== '') { $where[] = "(s.name LIKE ? OR s.student_code LIKE ? OR s.email LIKE ? OR s.phone LIKE ? OR s.location LIKE ? OR pt.name LIKE ? OR pt.code LIKE ?)"; array_push($p, "%$fq%", "%$fq%", "%$fq%", "%$fq%", "%$fq%", "%$fq%", "%$fq%"); }
if ($fp === 'none') $where[] = 'ap.partner_id IS NULL'; elseif (ctype_digit($fp) && (int)$fp > 0) { $where[] = 'ap.partner_id=?'; $p[] = (int)$fp; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fa)) { $where[] = 'date(s.created_at)>=?'; $p[] = $fa; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fb)) { $where[] = 'date(s.created_at)<=?'; $p[] = $fb; }
$rows = q("SELECT s.*, pt.code pcode, pt.name pname FROM students s LEFT JOIN (SELECT student_id, MIN(partner_id) partner_id FROM sch_applicants WHERE student_id IS NOT NULL GROUP BY student_id) ap ON ap.student_id=s.id LEFT JOIN partners pt ON pt.id=ap.partner_id" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY s.id DESC LIMIT 500", $p);
$counts = array_column(q("SELECT status, COUNT(*) n FROM students GROUP BY status"), 'n', 'status');
$courses = q("SELECT id,title FROM courses ORDER BY sort,title");
$canBill = can('billing.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {   // reminders to pay the fee: the ticked students, or everyone shown who can be reminded
    csrf_check(); require_perm('billing.manage'); @set_time_limit(300); $act = post('action', 20);
    $ids = $act === 'pay_nudge_all' ? array_column($rows, 'id') : array_map('intval', (array)($_POST['ids'] ?? []));
    $ok = 0; $skip = 0;
    foreach (array_unique($ids) as $sid) { if (pay_nudge((int)$sid, $_SESSION['admin']['name'])) $ok++; else $skip++; }
    flash("$ok reminder email(s) sent" . ($skip ? ", $skip skipped (already enrolled, nothing left to pay, a payment waiting to be confirmed, or reminded in the last 12 hours)." : '.')); redirect('students.php' . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : ''));
}
admin_head('Students & applications', 'students'); echo student_plan_css(); ?>
<div class="tabs"><a href="students.php" class="<?= $fs === '' ? 'on' : '' ?>">All<i><?= array_sum($counts) ?></i></a>
<?php foreach (STUDENT_STATUSES as $s): ?><a href="?status=<?= urlencode($s) ?>" class="<?= $fs === $s ? 'on' : '' ?>"><?= e($s) ?><i><?= (int)($counts[$s] ?? 0) ?></i></a><?php endforeach; ?></div>
<?php if (ctype_digit($fp) && ($pr = q1("SELECT code,name FROM partners WHERE id=?", [(int)$fp]))): ?><div class="flash ok">Showing students who came through partner <b><?= e($pr['name']) ?></b> (<?= e($pr['code']) ?>). <a href="students.php"><b>Show all students</b></a></div><?php endif; ?>
<form class="bar" method="get"><?php if ($fs): ?><input type="hidden" name="status" value="<?= e($fs) ?>"><?php endif; ?>
<input class="grow" name="q" placeholder="Search name, student ID, email, phone, location, partner…" value="<?= e($fq) ?>">
<select name="course"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= $fc === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select>
<select name="partner" title="Referred by a partner"><option value="">Any source</option><option value="none" <?= $fp === 'none' ? 'selected' : '' ?>>Direct (no partner)</option><?php foreach (q("SELECT id,code,name FROM partners ORDER BY name") as $pt): ?><option value="<?= (int)$pt['id'] ?>" <?= $fp === (string)$pt['id'] ? 'selected' : '' ?>><?= e($pt['name']) ?> (<?= e($pt['code']) ?>)</option><?php endforeach; ?></select>
<input type="date" name="from" value="<?= e($fa) ?>" title="Applied from"><input type="date" name="to" value="<?= e($fb) ?>" title="Applied to">
<button class="btn dark">Filter</button><?php if (can('students.create')): ?><a class="btn" href="student-new.php">+ Add student</a><?php endif; ?></form>
<form method="post" action="students.php<?= $_SERVER['QUERY_STRING'] ? '?' . e($_SERVER['QUERY_STRING']) : '' ?>" class="card"><?= csrf_field() ?>
<?php if ($canBill): ?><div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px"><b>Fee reminders:</b>
<button class="btn sm" name="action" value="pay_nudge" onclick="return chk('Email a reminder to pay the fee to the selected students? Only those still locked and still owing are sent one.')">💳 Remind selected to pay</button><?= tip('Emails each ticked student a reminder to pay their fee and unlock their dashboard. Students who are enrolled, owe nothing, or have a payment waiting for you to confirm are skipped, and nobody is emailed twice within 12 hours.') ?>
<span class="muted small" style="margin-left:auto">Or everyone shown:</span>
<button class="btn sm ghost" name="action" value="pay_nudge_all" onclick="return confirm('Email a reminder to pay the fee to EVERY student shown here who is still locked and still owing?')">💳 Remind all unpaid</button></div><?php endif; ?>
<div class="tw"><table><thead><tr><?php if ($canBill): ?><th><input type="checkbox" id="all" aria-label="Select all"></th><?php endif; ?><th>Student ID</th><th>Name</th><th>Course</th><th>Applied</th><th>Source</th><th>Status</th><th>Payment</th><th class="num">Balance</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $s): $t = student_totals($s); $rem = $canBill && pay_nudge_block($s) === ''; ?><tr>
<?php if ($canBill): ?><td><?php if ($rem): ?><input type="checkbox" name="ids[]" value="<?= $s['id'] ?>" class="pick"><?php endif; ?></td><?php endif; ?>
<td><span class="muted small"><b><?= e($s['student_code']) ?></b></span></td>
<td><a href="student.php?id=<?= $s['id'] ?>"><b><?= e($s['name']) ?></b></a> <?= student_plan_tag((int)$s['id']) ?><br><span class="muted small"><?= e($s['email']) ?></span></td>
<td><?= e($s['course_title']) ?></td><td class="muted small"><?= e(dt($s['created_at'])) ?></td><td class="small"><?= $s['pcode'] ? '<span class="b b-pending" title="' . e($s['pname']) . '">🤝 ' . e($s['pcode']) . '</span>' : '<span class="muted">Direct</span>' ?></td>
<td><?= badge($s['status']) ?></td><td><?= badge($t['label']) ?><br><span class="muted small"><?= e($s['plan']) ?></span></td>
<td class="num"><?= $t['due'] > 0 ? e(money(max(0, $t['balance']))) : '—' ?></td>
<td class="num"><?php if ($rem && pay_wa_url($s) !== ''): ?><button class="btn sm" style="background:#25D366;border-color:#25D366;color:#073b1d" formaction="student.php?id=<?= (int)$s['id'] ?>" formtarget="_blank" name="action" value="wa_pay_nudge" title="Remind on WhatsApp to pay the fee" aria-label="Remind on WhatsApp to pay the fee">💬</button> <?php endif; ?><?php if ($rem && $s['email'] !== ''): ?><button class="btn sm ghost" formaction="student.php?id=<?= (int)$s['id'] ?>" name="action" value="pay_nudge" title="Email a reminder to pay the fee" aria-label="Email a reminder to pay the fee">💳</button> <?php endif; ?><a class="btn sm ghost" href="student.php?id=<?= $s['id'] ?>">Manage</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="10" class="muted">No students found.</td></tr><?php endif; ?></tbody></table></div></form>
<script>function chk(m){var n=document.querySelectorAll('.pick:checked').length;if(!n){alert('Tick at least one student first.');return false}return confirm(m+' ('+n+' selected)')}
var all=document.getElementById('all');if(all)all.addEventListener('change',function(e){document.querySelectorAll('.pick').forEach(function(c){c.checked=e.target.checked})});</script>
<?php admin_foot();
