<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
$lvl = teach_level(); $me = admin_user(); $own = $lvl === 'own';
$cids = my_course_ids(); $in = $cids ? implode(',', $cids) : '0';
$fc = (int)($_GET['course'] ?? 0); $fs = (string)($_GET['status'] ?? ''); $fq = trim((string)($_GET['q'] ?? ''));
$where = ["e.course_id IN ($in)"]; $p = [];
if ($own) { $where[] = 'e.tutor_id=?'; $p[] = $me['id']; }
if ($fc && in_array($fc, $cids, true)) { $where[] = 'e.course_id=?'; $p[] = $fc; }
if (in_array($fs, ['Pending', 'Active', 'Completed', 'Withdrawn'], true)) { $where[] = 'e.status=?'; $p[] = $fs; }
if ($fq !== '') { $where[] = '(s.name LIKE ? OR s.student_code LIKE ? OR s.email LIKE ?)'; array_push($p, "%$fq%", "%$fq%", "%$fq%"); }
$rows = q("SELECT e.*, s.name, s.student_code, s.email, s.photo, c.title ctitle, a.name tname FROM enrollments e JOIN students s ON s.id=e.student_id JOIN courses c ON c.id=e.course_id LEFT JOIN admins a ON a.id=e.tutor_id WHERE " . implode(' AND ', $where) . " ORDER BY e.id DESC LIMIT 400", $p);
$courses = $cids ? q("SELECT id,title FROM courses WHERE id IN ($in) ORDER BY sort,title") : [];
admin_head($own ? 'My students' : 'All students', 'teachstudents'); ?>
<form class="bar" method="get"><input class="grow" name="q" placeholder="Search name, student ID or email…" value="<?= e($fq) ?>">
<select name="course"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= $fc === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select>
<select name="status"><option value="">Any status</option><?php foreach (['Pending' => 'Awaiting fee', 'Active' => 'Active', 'Completed' => 'Completed', 'Withdrawn' => 'Withdrawn'] as $k => $l): ?><option value="<?= $k ?>" <?= $fs === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
<button class="btn dark">Filter</button></form>
<div class="card"><div class="tw"><table><thead><tr><th>Student</th><th>Course</th><th>Tutor</th><th>Status</th><th class="num">Progress</th><th>Started</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $e): $pr = $e['status'] === 'Pending' ? null : learn_progress($e); ?><tr>
<td><a href="teach-student.php?e=<?= (int)$e['id'] ?>"><b><?= e($e['name']) ?></b></a><br><span class="muted small"><?= e($e['student_code']) ?> · <?= e($e['email']) ?></span></td>
<td><?= e($e['ctitle']) ?></td><td class="small"><?= $e['tname'] ? e($e['tname']) : '<span class="muted">Not assigned</span>' ?></td>
<td><?= badge($e['status'] === 'Pending' ? 'Awaiting fee' : $e['status']) ?></td><td class="num"><?= $pr ? $pr['progress'] . '%' : '—' ?></td><td class="muted small"><?= e(dt($e['started_at'])) ?></td>
<td class="num"><a class="btn sm ghost" href="teach-student.php?e=<?= (int)$e['id'] ?>">Open</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted"><?= $own ? 'No students are assigned to you yet.' : 'No students found.' ?></td></tr><?php endif; ?></tbody></table></div></div>
<?php admin_foot();
