<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$w = $id ? q1("SELECT * FROM work_items WHERE id=?", [$id]) : null;
$cid = $w ? (int)$w['course_id'] : (int)($_GET['c'] ?? $_POST['c'] ?? 0);
$course = q1("SELECT * FROM courses WHERE id=?", [$cid]);
if (!$course || !can_view_course($cid) || ($id && !$w)) { http_response_code(404); admin_head('Not found'); echo '<div class="card"><h3>Not found</h3><a class="btn" href="teach.php">Back</a></div>'; admin_foot(); exit; }
$edit = can_edit_course($cid); $errors = [];
$f = $w ?: ['kind' => 'assignment', 'title' => '', 'brief' => '', 'week' => 1, 'due_date' => '', 'max_score' => 100, 'weight' => 5, 'required' => 1, 'published' => 1, 'file' => null, 'file_name' => null];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 12); $me = admin_user();
    if ($a === 'save' && $edit) {
        $f = array_merge($f, ['kind' => array_key_exists(post('kind', 12), WORK_KINDS) ? post('kind', 12) : 'assignment', 'title' => line(post('title', 150)), 'brief' => trim(post('brief', 3000)),
            'week' => max(1, min(40, (int)post('week', 3))), 'due_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', post('due_date', 10)) ? post('due_date', 10) : '',
            'max_score' => max(1, min(1000, (float)post('max_score', 8))), 'weight' => max(0, min(100, (float)post('weight', 8))), 'required' => post('required', 1) === '1' ? 1 : 0, 'published' => post('published', 1) === '1' ? 1 : 0]);
        if (mb_strlen($f['title']) < 3) $errors[] = 'Give the work a title.';
        if ($f['kind'] === 'capstone' && (int)qv("SELECT COUNT(*) FROM work_items WHERE course_id=? AND kind='capstone' AND id<>?", [$cid, $id])) $errors[] = 'This course already has a capstone project. Edit that one instead.';
        [$file, $fname, $ferr] = store_upload($_FILES['file'] ?? null, WORK_FILES);
        if ($ferr && $ferr !== 'nofile') $errors[] = $ferr;
        if (!$errors) {
            if ($file) { delete_upload($f['file'] ?? null); $f['file'] = $file; $f['file_name'] = $fname; }
            elseif (post('remove_file', 1) === '1') { delete_upload($f['file'] ?? null); $f['file'] = null; $f['file_name'] = null; }
            if ($id) run("UPDATE work_items SET kind=?,title=?,brief=?,week=?,due_date=?,max_score=?,weight=?,required=?,published=?,file=?,file_name=?,updated_at=? WHERE id=?",
                [$f['kind'], $f['title'], $f['brief'], $f['week'], $f['due_date'], $f['max_score'], $f['weight'], $f['required'], $f['published'], $f['file'], $f['file_name'], now(), $id]);
            else $id = run("INSERT INTO work_items(course_id,kind,title,brief,week,due_date,max_score,weight,required,published,file,file_name,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                [$cid, $f['kind'], $f['title'], $f['brief'], $f['week'], $f['due_date'], $f['max_score'], $f['weight'], $f['required'], $f['published'], $f['file'], $f['file_name'], $me['id'], now(), now()]);
            if ($f['published'] && !$w) foreach (q("SELECT s.email, s.name FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.course_id=? AND e.status='Active'", [$cid]) as $st)
                learn_mail($st['email'], 'New ' . strtolower(WORK_KINDS[$f['kind']]) . ': ' . $f['title'], 'New work posted', "{$f['title']} was posted for {$course['title']}." . ($f['due_date'] ? ' Due ' . dt($f['due_date'], 'j F Y') . '.' : '') . "\n\nDownload it from your dashboard, complete it and upload your answer.", 'Open my assignments', 'student-work.php', 'info', 'New work');
            flash('Saved.'); redirect("teach-work.php?id=$id");
        }
    } elseif ($a === 'delete' && $edit && $w) {
        foreach (q("SELECT file FROM submissions WHERE work_item_id=?", [$id]) as $x) delete_upload($x['file']); delete_upload($w['file']);
        run("DELETE FROM work_items WHERE id=?", [$id]); flash('Work deleted, with all its submissions.'); redirect("teach-course.php?c=$cid");
    } elseif (in_array($a, ['grade', 'resubmit'], true) && $w) {
        $sub = q1("SELECT x.*, e.course_id, e.tutor_id, e.student_id, e.id eid FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id WHERE x.id=? AND x.work_item_id=?", [(int)post('sid'), $id]);
        if (!$sub || !can_grade_enrollment($sub)) deny();
        $fb = trim(post('feedback', 2000)); $st = q1("SELECT name,email FROM students WHERE id=?", [$sub['student_id']]);
        if ($a === 'resubmit') {
            if (mb_strlen($fb) < 3) flash('Tell the student what to fix before asking them to resubmit.', 'err');
            else { run("UPDATE submissions SET status='Resubmit', feedback=?, graded_by=?, graded_at=?, score=NULL WHERE id=?", [$fb, $me['id'], now(), $sub['id']]);
                badge_sync_submission((int)$sub['id']);
                learn_mail($st['email'], 'Please resubmit: ' . $w['title'], 'A small change is needed', "Your tutor asked you to resubmit \"{$w['title']}\".\n\nFeedback: $fb", 'Open my assignments', 'student-work.php?e=' . $sub['eid'], 'warn', 'Resubmit requested'); flash('The student was asked to resubmit.'); }
        } else {
            $raw = str_replace(',', '.', trim(post('score', 10)));
            if ($raw === '' || !is_numeric($raw) || (float)$raw < 0 || (float)$raw > (float)$w['max_score']) flash('Enter a score between 0 and ' . ($w['max_score'] + 0) . '.', 'err');
            else {
                run("UPDATE submissions SET status='Graded', score=?, feedback=?, graded_by=?, graded_at=? WHERE id=?", [round((float)$raw, 2), $fb, $me['id'], now(), $sub['id']]);
                $pass = 100 * (float)$raw / (float)$w['max_score'] >= pass_mark($cid);
                learn_mail($st['email'], 'Graded: ' . $w['title'], 'Your work has been graded', "{$w['title']}: " . ($raw + 0) . ' out of ' . ($w['max_score'] + 0) . ($pass ? ' (passed)' : ' (below the pass mark)') . ($fb ? "\n\nFeedback: $fb" : ''), 'See my results', 'student-work.php?e=' . $sub['eid'], $pass ? 'good' : 'warn', $pass ? 'Passed' : 'Graded');
                badge_sync_submission((int)$sub['id']); badge_check_student((int)$sub['student_id']); learn_check_complete((int)$sub['eid']); flash('Grade saved and the student was notified.');
            }
        }
        redirect("teach-work.php?id=$id#s" . (int)$sub['id']);
    }
}
$subs = [];
if ($w) {
    $sc = teach_level() === 'own' ? " AND e.tutor_id=" . (int)admin_user()['id'] : '';
    $subs = q("SELECT e.id eid, e.course_id, e.tutor_id, s.name, s.student_code, x.* , x.id sid FROM enrollments e JOIN students s ON s.id=e.student_id LEFT JOIN submissions x ON x.enrollment_id=e.id AND x.work_item_id=? WHERE e.course_id=? AND e.status IN ('Active','Completed')$sc ORDER BY (x.status='Submitted') DESC, s.name", [$id, $cid]);
}
admin_head($w ? $w['title'] : 'New work', 'teach'); ?>
<p><a class="muted" href="teach-course.php?c=<?= $cid ?>">← <?= e($course['title']) ?></a></p>
<?php foreach ($errors as $er): ?><div class="flash err"><?= e($er) ?></div><?php endforeach; ?>
<?php if ($edit): ?>
<form method="post" enctype="multipart/form-data" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="c" value="<?= $cid ?>"><h3><?= $w ? 'Edit work' : 'Add work' ?> · <?= e($course['title']) ?></h3>
  <div class="row"><div class="f"><label>Type</label><select name="kind"><?php foreach (WORK_KINDS as $k => $l): ?><option value="<?= $k ?>" <?= $f['kind'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div><div class="f"><label>Title</label><input name="title" maxlength="150" required value="<?= e($f['title']) ?>"></div></div>
  <div class="row3 row"><div class="f"><label>Week</label><input type="number" name="week" min="1" max="40" value="<?= (int)$f['week'] ?>"></div><div class="f"><label>Due date</label><input type="date" name="due_date" value="<?= e($f['due_date']) ?>"></div><div class="f"><label>Marked out of</label><input name="max_score" inputmode="decimal" value="<?= e($f['max_score'] + 0) ?>"></div></div>
  <div class="row"><div class="f"><label>Progress weight (% of the course)</label><input name="weight" inputmode="decimal" value="<?= e($f['weight'] + 0) ?>"><small class="muted">Completing this adds this many points to the student's progress. Aim for about 100 across the course.</small></div>
  <div class="f"><label>Visibility</label><select name="published"><option value="1" <?= $f['published'] ? 'selected' : '' ?>>Published: students can see it</option><option value="0" <?= !$f['published'] ? 'selected' : '' ?>>Draft: hidden</option></select>
  <select name="required" style="margin-top:8px"><option value="1" <?= $f['required'] ? 'selected' : '' ?>>Required for the certificate</option><option value="0" <?= !$f['required'] ? 'selected' : '' ?>>Optional</option></select></div></div>
  <div class="f"><label>Instructions for the student</label><textarea name="brief" style="min-height:120px"><?= e($f['brief']) ?></textarea></div>
  <div class="f"><label>File for students to download (PDF, Word, CSV, Excel, ZIP…)</label><input type="file" name="file" accept=".pdf,.doc,.docx,.csv,.xls,.xlsx,.ppt,.pptx,.txt,.zip"><?php if ($f['file']): ?><small>Current file: <a href="learn-file.php?t=brief&id=<?= $id ?>"><?= e($f['file_name']) ?></a> · <label><input type="checkbox" name="remove_file" value="1"> remove it</label></small><?php endif; ?><small class="muted">Up to <?= e(upload_limit_label()) ?></small></div>
  <div class="btnrow" style="display:flex;gap:10px;flex-wrap:wrap"><button class="btn">Save</button><?php if ($w): ?><button class="btn danger" name="action" value="delete" formnovalidate onclick="return confirm('Delete this work and every student submission for it?')">Delete</button><?php endif; ?></div></form>
<?php endif; ?>
<?php if ($w): ?>
<div class="card"><h3>Submissions <span class="muted small">· pass mark <?= (int)pass_mark($cid) ?>% · out of <?= e($w['max_score'] + 0) ?></span></h3>
<?php foreach ($subs as $x): $can = $x['sid'] ? can_grade_enrollment(['course_id' => $x['course_id'], 'tutor_id' => $x['tutor_id']]) : false; ?>
  <div class="card" id="s<?= (int)$x['sid'] ?>" style="margin:12px 0 0;background:var(--bg)"><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><div><b><?= e($x['name']) ?></b> <span class="muted small"><?= e($x['student_code']) ?></span></div>
    <div><?= !$x['sid'] ? '<span class="muted small">Not submitted</span>' : badge($x['status']) ?></div></div>
  <?php if ($x['sid']): ?><p class="small" style="margin:8px 0"><?php if ($x['file']): ?><a href="learn-file.php?t=sub&id=<?= (int)$x['sid'] ?>">⬇ <?= e($x['file_name']) ?></a> <?php endif; ?><?php if ($x['link']): ?><a href="<?= e($x['link']) ?>" target="_blank" rel="noopener"><?= e($x['link']) ?></a> <?php endif; ?><span class="muted">· <?= e(dt($x['submitted_at'], 'd M, H:i')) ?></span><?= $x['note'] ? '<br>Student note: ' . e($x['note']) : '' ?></p>
  <?php if ($can): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="sid" value="<?= (int)$x['sid'] ?>">
    <div class="row"><div class="f" style="max-width:150px"><label>Score (/<?= e($w['max_score'] + 0) ?>)</label><input name="score" inputmode="decimal" value="<?= $x['score'] !== null ? e($x['score'] + 0) : '' ?>"></div><div class="f"><label>Feedback to the student</label><input name="feedback" maxlength="2000" value="<?= e($x['feedback']) ?>"></div></div>
    <button class="btn sm" name="action" value="grade"><?= $x['status'] === 'Graded' ? 'Update grade' : 'Save grade' ?></button> <button class="btn sm ghost" name="action" value="resubmit">Ask to resubmit</button></form>
  <?php elseif ($x['feedback']): ?><p class="small">Feedback: <?= e($x['feedback']) ?></p><?php endif; endif; ?></div>
<?php endforeach; if (!$subs) echo '<p class="muted">No students on this course yet.</p>'; ?></div>
<?php endif; ?>
<?php admin_foot();
