<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
$lvl = teach_level(); $me = admin_user(); $own = $lvl === 'own';
$cids = my_course_ids(); $in = $cids ? implode(',', $cids) : '0';
$enScope = $own ? "e.tutor_id=" . (int)$me['id'] . " AND e.course_id IN ($in)" : "e.course_id IN ($in)";
$cnt = fn($sql) => (int)qv($sql);
$active = $cnt("SELECT COUNT(*) FROM enrollments e WHERE e.status='Active' AND $enScope");
$toGrade = $cnt("SELECT COUNT(*) FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id WHERE x.status='Submitted' AND $enScope");
$caps = $cnt("SELECT COUNT(*) FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id JOIN work_items w ON w.id=x.work_item_id WHERE x.status='Submitted' AND w.kind='capstone' AND $enScope");
$week = $cnt("SELECT COUNT(*) FROM schedule WHERE course_id IN ($in) AND starts_at BETWEEN '" . date('Y-m-d H:i') . "' AND '" . date('Y-m-d H:i', strtotime('+7 days')) . "'");
$pending = can('billing.view') ? $cnt("SELECT COUNT(*) FROM enrollments WHERE status='Pending'") : null;
$noTutor = !$own ? $cnt("SELECT COUNT(*) FROM enrollments WHERE status='Active' AND tutor_id IS NULL") : 0;
$queue = q("SELECT x.id, x.work_item_id, x.submitted_at, w.title wtitle, w.kind, e.id eid, s.name, s.student_code, c.title ctitle FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id JOIN work_items w ON w.id=x.work_item_id JOIN students s ON s.id=e.student_id JOIN courses c ON c.id=e.course_id WHERE x.status='Submitted' AND $enScope ORDER BY x.submitted_at LIMIT 12");
$courses = $cids ? q("SELECT c.*, (SELECT COUNT(*) FROM enrollments e WHERE e.course_id=c.id AND e.status='Active'" . ($own ? " AND e.tutor_id=" . (int)$me['id'] : '') . ") n,
    (SELECT COUNT(*) FROM work_items w WHERE w.course_id=c.id) nw, (SELECT MIN(starts_at) FROM schedule s WHERE s.course_id=c.id AND s.starts_at>='" . date('Y-m-d H:i') . "') nextc FROM courses c WHERE c.id IN ($in) ORDER BY c.sort,c.title") : [];
$next = q("SELECT s.*, c.title ctitle FROM schedule s JOIN courses c ON c.id=s.course_id WHERE s.course_id IN ($in) AND s.starts_at>=? ORDER BY s.starts_at LIMIT 6", [date('Y-m-d H:i', strtotime('-1 hour'))]);
admin_head($own ? 'My tutor dashboard' : 'Teaching overview', 'teach'); ?>
<?php if ($own && !$cids): ?><div class="card"><h3>No course assigned yet</h3><p class="muted">The Super Admin has not assigned a course to your account. Once they do, your course and students appear here.</p></div><?php endif; ?>
<div class="totals" style="margin-bottom:18px">
  <div><small><?= $own ? 'My active students' : 'Active students' ?></small><b><?= $active ?></b></div>
  <div><small>Work waiting to be graded</small><b><?= $toGrade ?></b></div>
  <div><small>Capstones submitted</small><b><?= $caps ?></b></div>
  <div><small>Classes in the next 7 days</small><b><?= $week ?></b></div>
  <?php if ($pending !== null): ?><div><small>Awaiting application fee</small><b><?= $pending ?></b></div><?php endif; ?>
  <?php if ($noTutor): ?><div><small>Active students without a tutor</small><b><?= $noTutor ?></b></div><?php endif; ?>
</div>
<div class="grid g2">
<div class="card"><h3><?= $own ? 'Students to grade' : 'Waiting to be graded' ?></h3>
<?php if ($queue): ?><div class="tw"><table><thead><tr><th>Student</th><th>Work</th><th>Submitted</th><th></th></tr></thead><tbody>
<?php foreach ($queue as $x): ?><tr><td><b><?= e($x['name']) ?></b><br><span class="muted small"><?= e($x['ctitle']) ?></span></td><td><?= e($x['wtitle']) ?><br><span class="muted small"><?= e(WORK_KINDS[$x['kind']] ?? '') ?></span></td><td class="muted small"><?= e(ago($x['submitted_at'])) ?></td>
<td class="num"><a class="btn sm" href="teach-work.php?id=<?= (int)$x['work_item_id'] ?>#s<?= (int)$x['id'] ?>"><?= $lvl === 'view' ? 'View' : 'Grade' ?></a></td></tr><?php endforeach; ?></tbody></table></div>
<?php else: ?><p class="muted">Nothing waiting. New submissions appear here.</p><?php endif; ?></div>
<?php $cvv = cm_viewer(); if ($cvv) { $anT = array_slice(ann_for($cvv, 3), 0, 3); ?>
<div class="card"><h3>📣 Latest announcements <?= ann_unread($cvv) ? '<span class="badge">' . ann_unread($cvv) . ' new</span>' : '' ?></h3>
<?php foreach ($anT as $a): ?><div class="mini-row"><span><b><?= e($a['title']) ?></b><br><span class="muted small"><?= e(dt($a['created_at'], 'D j M')) ?> · <?= e(ann_audience_label($a)) ?></span></span></div><?php endforeach; if (!$anT) echo '<p class="muted">No announcements yet.</p>'; ?>
<p style="margin-top:10px"><a class="btn sm ghost" href="announcements.php">Post or manage</a> <a class="btn sm" href="../community.php">💬 Open the community</a></p></div>
<?php } ?>
<div class="card"><h3>Upcoming classes</h3>
<?php foreach ($next as $c): ?><div class="mini-row"><span><b><?= e($c['title']) ?></b><br><span class="muted small"><?= e($c['ctitle']) ?> · <?= e(date('D j M, g:i A', strtotime($c['starts_at']))) ?></span></span></div><?php endforeach; if (!$next) echo '<p class="muted">No classes scheduled.</p>'; ?>
<p><a class="btn sm ghost" href="teach-schedule.php">Open the class schedule</a></p></div>
</div>
<div class="card"><h3><?= $own ? 'My courses' : 'Courses' ?></h3>
<div class="tw"><table><thead><tr><th>Course</th><th class="num">Active students</th><th class="num">Work items</th><th>Next class</th><th>Tutors</th><th></th></tr></thead><tbody>
<?php foreach ($courses as $c): ?><tr><td><b><?= e($c['title']) ?></b></td><td class="num"><?= (int)$c['n'] ?></td><td class="num"><?= (int)$c['nw'] ?></td><td class="muted small"><?= $c['nextc'] ? e(date('D j M, g:i A', strtotime($c['nextc']))) : '—' ?></td>
<td class="small"><?= e(implode(', ', array_column(tutors_for_course((int)$c['id']), 'name')) ?: '—') ?></td><td class="num"><a class="btn sm" href="teach-course.php?c=<?= (int)$c['id'] ?>"><?= can_edit_course((int)$c['id']) ? 'Manage' : 'Open' ?></a></td></tr><?php endforeach;
if (!$courses) echo '<tr><td colspan="6" class="muted">No courses.</td></tr>'; ?></tbody></table></div></div>
<?php admin_foot();
