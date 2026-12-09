<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
$cids = my_course_ids(); $in = $cids ? implode(',', $cids) : '0';
$editable = array_values(array_filter($cids, 'can_edit_schedule'));
$fc = (int)($_GET['course'] ?? 0); $eid = (int)($_GET['edit'] ?? 0);
$row = $eid ? q1("SELECT * FROM schedule WHERE id=?", [$eid]) : null;
if ($row && !can_edit_schedule((int)$row['course_id'])) $row = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 10); $me = admin_user();
    if ($a === 'delete') {
        $r = q1("SELECT * FROM schedule WHERE id=?", [(int)post('id')]);
        if (!$r || !can_edit_schedule((int)$r['course_id'])) deny();
        run("DELETE FROM schedule WHERE id=?", [$r['id']]); flash('Class removed from the schedule.'); redirect('teach-schedule.php' . ($fc ? "?course=$fc" : ''));
    }
    $cid = (int)post('course_id'); if (!can_edit_schedule($cid)) deny();
    $t = line(post('title', 150)); $d = post('date', 10); $tm = post('time', 5); $mins = max(10, min(600, (int)post('minutes', 4) ?: 90));
    $link = trim(post('link', 500)); $rec = trim(post('recording', 500)); $notes = line(post('notes', 200)); $id = (int)post('id');
    if (mb_strlen($t) < 3 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !preg_match('/^\d{2}:\d{2}$/', $tm)) flash('Enter a title, a date and a time.', 'err');
    elseif (($link !== '' && !valid_url($link)) || ($rec !== '' && !valid_url($rec))) flash('Links must start with http:// or https://', 'err');
    else {
        $when = "$d $tm";
        if ($id && ($old = q1("SELECT * FROM schedule WHERE id=?", [$id])) && can_edit_schedule((int)$old['course_id'])) {
            run("UPDATE schedule SET course_id=?,title=?,starts_at=?,minutes=?,link=?,notes=?,recording=?,updated_by=?,updated_at=? WHERE id=?", [$cid, $t, $when, $mins, $link, $notes, $rec, $me['id'], now(), $id]); flash('Class updated. Students see the change straight away.');
        } else {
            run("INSERT INTO schedule(course_id,title,starts_at,minutes,link,notes,recording,created_by,updated_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)", [$cid, $t, $when, $mins, $link, $notes, $rec, $me['id'], $me['id'], now(), now()]);
            foreach (q("SELECT s.email FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.course_id=? AND e.status='Active'", [$cid]) as $st)
                learn_mail($st['email'], 'New class: ' . $t, 'A class was added to your schedule', "$t on " . date('l j F, g:i A', strtotime($when)) . '.' . ($link ? '' : "\n\nThe class link will be added soon."), 'See my schedule', 'student-dash.php', 'info', 'Class schedule');
            flash('Class added. It now shows on the dashboard of every student on that course.');
        }
        redirect('teach-schedule.php' . ($fc ? "?course=$fc" : ''));
    }
    $row = ['id' => $id, 'course_id' => $cid, 'title' => $t, 'starts_at' => "$d $tm", 'minutes' => $mins, 'link' => $link, 'recording' => $rec, 'notes' => $notes];
}
$where = "s.course_id IN ($in)" . ($fc && in_array($fc, $cids, true) ? " AND s.course_id=$fc" : '');
$up = q("SELECT s.*, c.title ctitle FROM schedule s JOIN courses c ON c.id=s.course_id WHERE $where AND s.starts_at>=? ORDER BY s.starts_at", [date('Y-m-d H:i', strtotime('-1 hour'))]);
$past = q("SELECT s.*, c.title ctitle FROM schedule s JOIN courses c ON c.id=s.course_id WHERE $where AND s.starts_at<? ORDER BY s.starts_at DESC LIMIT 15", [date('Y-m-d H:i', strtotime('-1 hour'))]);
$courses = $cids ? q("SELECT id,title FROM courses WHERE id IN ($in) ORDER BY sort,title") : [];
$ed = array_values(array_filter($courses, fn($c) => in_array((int)$c['id'], $editable, true)));
admin_head('Class schedule', 'teachsched'); ?>
<form class="bar" method="get"><select name="course" onchange="this.form.submit()"><option value="">All my courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= $fc === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select><span class="grow muted small">Anything you add or change here shows on the dashboard of every student on that course.</span></form>
<?php if ($ed): $r = $row ?: ['id' => 0, 'course_id' => $fc ?: ($ed[0]['id']), 'title' => '', 'starts_at' => date('Y-m-d 17:00', strtotime('+1 day')), 'minutes' => 90, 'link' => '', 'recording' => '', 'notes' => '']; ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><h3><?= $r['id'] ? 'Edit class' : 'Add a class' ?></h3>
  <div class="row"><div class="f"><label>Course</label><select name="course_id"><?php foreach ($ed as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$r['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></div><div class="f"><label>Class title</label><input name="title" maxlength="150" required value="<?= e($r['title']) ?>" placeholder="e.g. Week 3: React state and hooks"></div></div>
  <div class="row3 row"><div class="f"><label>Date</label><input type="date" name="date" required value="<?= e(substr($r['starts_at'], 0, 10)) ?>"></div><div class="f"><label>Start time</label><input type="time" name="time" required value="<?= e(substr($r['starts_at'], 11, 5)) ?>"></div><div class="f"><label>Minutes</label><input type="number" name="minutes" min="10" max="600" value="<?= (int)$r['minutes'] ?>"></div></div>
  <div class="row"><div class="f"><label>Class link (Zoom, Google Meet…)</label><input name="link" type="url" placeholder="https://" value="<?= e($r['link']) ?>"></div><div class="f"><label>Recording link (add after class, for rewatching)</label><input name="recording" type="url" placeholder="https://" value="<?= e($r['recording']) ?>"></div></div>
  <div class="f"><label>Note for students (optional)</label><input name="notes" maxlength="200" value="<?= e($r['notes']) ?>"></div>
  <button class="btn"><?= $r['id'] ? 'Save changes' : 'Add to schedule' ?></button> <?php if ($r['id']): ?><a class="btn ghost" href="teach-schedule.php<?= $fc ? "?course=$fc" : '' ?>">Cancel</a><?php endif; ?></form>
<?php endif; ?>
<?php foreach (['Upcoming' => $up, 'Recent classes' => $past] as $h => $list): ?>
<div class="card"><h3><?= $h ?></h3><div class="tw"><table><thead><tr><th>When</th><th>Class</th><th>Course</th><th>Links</th><th></th></tr></thead><tbody>
<?php foreach ($list as $s): ?><tr><td class="small" style="white-space:nowrap"><b><?= e(date('D j M', strtotime($s['starts_at']))) ?></b><br><?= e(date('g:i A', strtotime($s['starts_at']))) ?> · <?= (int)$s['minutes'] ?> min</td><td><b><?= e($s['title']) ?></b><?= $s['notes'] ? '<br><span class="muted small">' . e($s['notes']) . '</span>' : '' ?></td><td class="small"><?= e($s['ctitle']) ?></td>
<td class="small"><?= $s['link'] ? '<a href="' . e($s['link']) . '" target="_blank" rel="noopener">Class</a>' : '<span class="muted">no class link</span>' ?><?= $s['recording'] ? ' · <a href="' . e($s['recording']) . '" target="_blank" rel="noopener">Recording</a>' : '' ?></td>
<td class="num"><?php if (can_edit_schedule((int)$s['course_id'])): ?><div class="actions"><a class="btn sm ghost" href="?edit=<?= (int)$s['id'] ?><?= $fc ? "&course=$fc" : '' ?>">Edit</a><form method="post" data-confirm="Remove this class?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn sm danger">Delete</button></form></div><?php endif; ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="5" class="muted">None.</td></tr>'; ?></tbody></table></div></div>
<?php endforeach; ?>
<?php admin_foot();
