<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
$c = q1("SELECT * FROM courses WHERE id=?", [(int)($_GET['c'] ?? $_POST['c'] ?? 0)]);
if (!$c || !can_view_course((int)$c['id'])) { http_response_code(404); admin_head('Not found'); echo '<div class="card"><h3>Course not found</h3><p class="muted">This course does not exist or is not assigned to you.</p><a class="btn" href="teach.php">Back</a></div>'; admin_foot(); exit; }
$cid = (int)$c['id']; $edit = can_edit_course($cid);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); if (!$edit) deny(); $a = post('action', 12);
    if ($a === 'add_link') {
        $t = line(post('title', 120)); $u = trim(post('url', 500));
        if ($t === '' || !valid_url($u)) flash('Enter a title and a link that starts with http:// or https://', 'err');
        else { run("INSERT INTO course_links(course_id,title,url,created_by,created_at) VALUES(?,?,?,?,?)", [$cid, $t, $u, admin_user()['id'], now()]); flash('Link added. Students can see it now.'); }
    } elseif ($a === 'del_link') { run("DELETE FROM course_links WHERE id=? AND course_id=?", [(int)post('id'), $cid]); flash('Link removed.'); }
    redirect("teach-course.php?c=$cid");
}
$items = learn_items($cid, false);
$subCounts = array_column(q("SELECT work_item_id, COUNT(*) n, SUM(status='Submitted') p FROM submissions GROUP BY work_item_id"), null, 'work_item_id');
$wTotal = array_sum(array_map(fn($i) => $i['published'] ? (float)$i['weight'] : 0, $items));
$links = q("SELECT * FROM course_links WHERE course_id=? ORDER BY id DESC", [$cid]);
$sched = q("SELECT * FROM schedule WHERE course_id=? AND starts_at>=? ORDER BY starts_at LIMIT 6", [$cid, date('Y-m-d H:i', strtotime('-1 hour'))]);
$sc = teach_level() === 'own' ? " AND e.tutor_id=" . (int)admin_user()['id'] : '';
$studs = q("SELECT e.*, s.name, s.student_code FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.course_id=? AND e.status IN ('Active','Completed')$sc ORDER BY s.name", [$cid]);
admin_head($c['title'], 'teach'); ?>
<p><a class="muted" href="teach.php">← Teaching</a></p>
<div class="totals"><div><small>Students</small><b><?= count($studs) ?></b></div><div><small>Work items</small><b><?= count($items) ?></b></div><div><small>Progress weight posted</small><b><?= rtrim(rtrim(number_format($wTotal, 1), '0'), '.') ?> / 100</b></div><div><small>Pass mark</small><b><?= (int)pass_mark($cid) ?>%</b></div></div>
<?php if ($wTotal < 99.9 && $items): ?><div class="flash err" style="margin-bottom:16px">Published work adds up to <?= rtrim(rtrim(number_format($wTotal, 1), '0'), '.') ?> of 100 progress points. Students only reach 100% by submitting the capstone, so plan the weights to total about 100.</div><?php endif; ?>
<div class="card"><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center"><h3 style="margin:0">Assessments, assignments and projects</h3><?php if ($edit): ?><a class="btn" href="teach-work.php?c=<?= $cid ?>">+ Add work</a><?php endif; ?></div>
<div class="tw" style="margin-top:12px"><table><thead><tr><th>Week</th><th>Title</th><th>Type</th><th>Due</th><th class="num">Weight</th><th class="num">Out of</th><th>Submissions</th><th></th></tr></thead><tbody>
<?php foreach ($items as $i): $sc2 = $subCounts[$i['id']] ?? ['n' => 0, 'p' => 0]; ?><tr><td><?= (int)$i['week'] ?></td><td><b><?= e($i['title']) ?></b><?= $i['file'] ? ' <span class="muted small">· file attached</span>' : '' ?><?= !$i['published'] ? ' ' . badge('Draft') : '' ?><?= !$i['required'] ? ' <span class="muted small">(optional)</span>' : '' ?></td>
<td class="small"><?= e(WORK_KINDS[$i['kind']] ?? '') ?></td><td class="muted small"><?= e(dt($i['due_date'])) ?></td><td class="num"><?= e($i['weight'] + 0) ?></td><td class="num"><?= e($i['max_score'] + 0) ?></td>
<td class="small"><?= (int)$sc2['n'] ?><?= (int)$sc2['p'] ? ' · <b>' . (int)$sc2['p'] . ' to grade</b>' : '' ?></td><td class="num"><a class="btn sm" href="teach-work.php?id=<?= (int)$i['id'] ?>"><?= $edit ? 'Open' : 'View' ?></a></td></tr>
<?php endforeach; if (!$items): ?><tr><td colspan="8" class="muted">No work posted yet.<?= $edit ? ' Add the first assignment, and the capstone project near the end of the course.' : '' ?></td></tr><?php endif; ?></tbody></table></div></div>
<div class="grid g2">
<div class="card"><h3>Class schedule</h3><?php foreach ($sched as $s): ?><div class="mini-row"><span><b><?= e($s['title']) ?></b><br><span class="muted small"><?= e(date('D j M, g:i A', strtotime($s['starts_at']))) ?></span></span></div><?php endforeach; if (!$sched) echo '<p class="muted">No upcoming classes.</p>'; ?>
<p><a class="btn sm ghost" href="teach-schedule.php?course=<?= $cid ?>"><?= can_edit_schedule($cid) ? 'Manage schedule' : 'View schedule' ?></a></p></div>
<div class="card"><h3>Video and material links</h3><p class="muted small" style="margin-top:-6px">Videos are not hosted here. Paste a YouTube, Drive or Zoom link and students see it on their dashboard.</p>
<?php foreach ($links as $l): ?><div class="mini-row"><span><a href="<?= e($l['url']) ?>" target="_blank" rel="noopener"><b><?= e($l['title']) ?></b></a></span><?php if ($edit): ?><form method="post" data-confirm="Remove this link?"><?= csrf_field() ?><input type="hidden" name="c" value="<?= $cid ?>"><input type="hidden" name="action" value="del_link"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><button class="btn sm danger">Remove</button></form><?php endif; ?></div><?php endforeach; if (!$links) echo '<p class="muted">No links yet.</p>'; ?>
<?php if ($edit): ?><form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="c" value="<?= $cid ?>"><input type="hidden" name="action" value="add_link"><div class="row"><div class="f"><label>Title</label><input name="title" maxlength="120" required placeholder="Week 3 recording"></div><div class="f"><label>Link</label><input name="url" type="url" required placeholder="https://"></div></div><button class="btn dark">Add link</button></form><?php endif; ?></div></div>
<div class="card"><h3>Students</h3><div class="tw"><table><thead><tr><th>Student</th><th>Status</th><th class="num">Progress</th><th></th></tr></thead><tbody>
<?php foreach ($studs as $e): $p = learn_progress($e); ?><tr><td><b><?= e($e['name']) ?></b><br><span class="muted small"><?= e($e['student_code']) ?></span></td><td><?= badge($e['status']) ?></td><td class="num"><?= $p['progress'] ?>%</td><td class="num"><a class="btn sm ghost" href="teach-student.php?e=<?= (int)$e['id'] ?>">Open</a></td></tr>
<?php endforeach; if (!$studs) echo '<tr><td colspan="4" class="muted">No students yet.</td></tr>'; ?></tbody></table></div></div>
<?php admin_foot();
