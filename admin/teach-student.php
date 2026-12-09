<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
$en = q1("SELECT e.*, c.title ctitle, c.months, a.name tname FROM enrollments e JOIN courses c ON c.id=e.course_id LEFT JOIN admins a ON a.id=e.tutor_id WHERE e.id=?", [(int)($_GET['e'] ?? $_POST['e'] ?? 0)]);
if (!$en || !can_view_enrollment($en)) { http_response_code(404); admin_head('Not found'); echo '<div class="card"><h3>Student not found</h3><p class="muted">This student does not exist or is not assigned to you.</p><a class="btn" href="teach-students.php">Back</a></div>'; admin_foot(); exit; }
$s = q1("SELECT * FROM students WHERE id=?", [$en['student_id']]); $eid = (int)$en['id']; $sup = is_super();
$canGrade = can_grade_enrollment($en);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 20); $back = "teach-student.php?e=$eid";
    if ($a === 'feedback') {
        if (!$canGrade) deny();
        $b = trim(post('body', 1000));
        if (mb_strlen($b) < 3) flash('Write your feedback first.', 'err');
        else {
            run("INSERT INTO feedback(enrollment_id,kind,admin_id,body,created_at) VALUES(?,?,?,?,?)", [$eid, 'tutor', admin_user()['id'], $b, now()]);
            learn_mail($s['email'], 'New feedback from your tutor', 'Feedback from ' . admin_user()['name'], $b, 'Read it on my dashboard', 'student-dash.php?e=' . $eid, 'info', 'Tutor feedback');
            flash('Feedback sent to the student.');
        }
    } else {
        if (!$sup) deny();
        switch ($a) {
        case 'tutor':
            $t = (int)post('tutor_id') ?: null;
            if ($t && !q1("SELECT 1 FROM tutor_courses tc JOIN admins ad ON ad.id=tc.admin_id WHERE tc.admin_id=? AND tc.course_id=? AND ad.role='tutor' AND ad.active=1", [$t, $en['course_id']])) { flash('That tutor is not assigned to this course. Assign the course to the tutor first (Tutors & courses).', 'err'); break; }
            run("UPDATE enrollments SET tutor_id=? WHERE id=?", [$t, $eid]); log_act('student', (int)$s['id'], 'Tutor set to ' . ($t ? admin_label($t) : 'nobody') . ' for ' . $en['ctitle']); flash('Tutor updated.'); break;
        case 'status':
            $to = post('status', 12);
            if (in_array($to, ['Active', 'Withdrawn'], true) && $en['status'] !== 'Completed') {
                if ($to === 'Active' && $en['status'] === 'Pending') learn_activate($eid, admin_user()['name']);
                else run("UPDATE enrollments SET status=? WHERE id=?", [$to, $eid]);
                log_act('student', (int)$s['id'], $en['ctitle'] . ' set to ' . $to); flash('Enrolment updated.');
            } break;
        case 'unlock':
            $v = post('unlock', 6); run("UPDATE students SET unlock_override=? WHERE id=?", [$v === 'open' ? 1 : ($v === 'hold' ? 0 : null), $s['id']]); log_act('student', (int)$s['id'], 'New-course unlock set to ' . $v); flash('New-course setting saved.'); break;
        case 'password':
            $pw = (string)($_POST['pw'] ?? '');
            if (strlen($pw) < 8) flash('The password must be at least 8 characters.', 'err'); else { run("UPDATE students SET password_hash=? WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), $s['id']]); log_act('student', (int)$s['id'], 'Password reset by admin'); flash('Password reset. Give the student the new password.'); } break;
        }
    }
    redirect($back);
}
$pr = $en['status'] === 'Pending' ? null : learn_progress($en);
$hist = q("SELECT * FROM student_history WHERE student_id=? ORDER BY kind, id", [$s['id']]);
$fbs = q("SELECT f.*, a.name aname FROM feedback f LEFT JOIN admins a ON a.id=f.admin_id WHERE f.enrollment_id=? ORDER BY f.id DESC", [$eid]);
$tutors = tutors_for_course((int)$en['course_id']); $second = second_course_state($s);
admin_head($s['name'], 'teachstudents'); ?>
<p><a class="muted" href="teach-students.php">← Students</a></p>
<div class="card" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
  <?= $s['photo'] ? '<img src="learn-file.php?t=photo&id=' . (int)$s['id'] . '" alt="" style="width:72px;height:72px;border-radius:50%;object-fit:cover">' : '<div style="width:72px;height:72px;border-radius:50%;background:var(--o2,#FFF0DF);color:var(--brand-600);display:grid;place-items:center;font-weight:800;font-size:24px">' . e(student_initials($s['name'])) . '</div>' ?>
  <div style="flex:1;min-width:220px"><h2 style="margin:0"><?= e($s['name']) ?></h2><span class="sid"><?= e($s['student_code']) ?></span> <?= badge($en['status'] === 'Pending' ? 'Awaiting fee' : $en['status']) ?><br><span class="muted"><?= e($en['ctitle']) ?> · Tutor: <?= e($en['tname'] ?: 'not assigned') ?> · <?= e($en['cohort']) ?></span></div>
  <?php if ($pr): ?><div style="min-width:200px"><b><?= $pr['progress'] ?>%</b> progress<div style="height:10px;background:#eee;border-radius:9px;overflow:hidden;margin-top:6px"><i style="display:block;height:100%;width:<?= $pr['progress'] ?>%;background:var(--brand,#F77F00)"></i></div></div><?php endif; ?>
</div>
<?php if ($pr): ?>
<div class="totals"><div><small>Work completed</small><b><?= $pr['submitted'] ?> / <?= $pr['total'] ?></b></div><div><small>Average score</small><b><?= $pr['avg'] !== null ? $pr['avg'] . '%' : '—' ?></b></div><div><small>Capstone</small><b><?= $pr['cap'] ? ($pr['cap_passed'] ? 'Passed' : ($pr['cap_submitted'] ? 'Submitted' : 'Not yet')) : 'None posted' ?></b></div><div><small>Certificate</small><b><?= $en['cert_no'] ? e($en['cert_no']) : 'Locked' ?></b></div></div>
<div class="card"><h3>Work and grades</h3><div class="tw"><table><thead><tr><th>Week</th><th>Work</th><th>Type</th><th>Status</th><th class="num">Score</th><th></th></tr></thead><tbody>
<?php foreach ($pr['items'] as $r): $it = $r['item']; $sub = $r['sub']; ?><tr><td><?= (int)$it['week'] ?></td><td><b><?= e($it['title']) ?></b></td><td class="muted small"><?= e(WORK_KINDS[$it['kind']] ?? '') ?></td>
<td><?= $r['graded'] ? badge($r['passed'] ? 'Passed' : 'Not passed') : ($sub ? badge($sub['status']) : '<span class="muted small">Not submitted</span>') ?></td><td class="num"><?= $r['graded'] ? e($sub['score'] + 0) . '/' . e($it['max_score'] + 0) : '—' ?></td>
<td class="num"><?php if ($sub): ?><a class="btn sm ghost" href="teach-work.php?id=<?= (int)$it['id'] ?>#s<?= (int)$sub['id'] ?>"><?= $canGrade ? 'Grade' : 'View' ?></a><?php endif; ?></td></tr>
<?php endforeach; if (!$pr['items']) echo '<tr><td colspan="6" class="muted">No work has been posted for this course.</td></tr>'; ?></tbody></table></div></div>
<?php endif; ?>
<div class="grid g2">
<div class="card"><h3>Feedback</h3>
<?php foreach ($fbs as $f): ?><div class="mini-row stack"><b><?= $f['kind'] === 'tutor' ? 'Tutor' . ($f['aname'] ? ' · ' . e($f['aname']) : '') : 'Student' . ($f['rating'] ? ' · ' . (int)$f['rating'] . '/5' : '') ?></b> <span class="muted small"><?= e(dt($f['created_at'])) ?></span><br><?= nl2br(e($f['body'])) ?></div><?php endforeach; if (!$fbs) echo '<p class="muted">No feedback yet.</p>'; ?>
<?php if ($canGrade && $en['status'] !== 'Pending'): ?><form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="feedback"><input type="hidden" name="e" value="<?= $eid ?>"><div class="f"><label>Write feedback for this student</label><textarea name="body" maxlength="1000" style="min-height:80px" required></textarea></div><button class="btn dark">Send feedback</button></form><?php endif; ?></div>
<div class="card"><h3>Profile</h3><dl class="kv"><dt>Email</dt><dd><?= e($s['email']) ?></dd><dt>Phone</dt><dd><?= e($s['phone']) ?></dd><dt>Sex / Age</dt><dd><?= e($s['sex']) ?> / <?= e($s['age']) ?></dd><dt>Date of birth</dt><dd><?= e(dt($s['dob'])) ?></dd>
<dt>Address</dt><dd><?= e(trim($s['address'] . ', ' . ($s['state'] ?: $s['location']) . ', ' . $s['country'], ', ')) ?></dd><dt>Occupation</dt><dd><?= e($s['occupation'] ?: '—') ?></dd><dt>LinkedIn</dt><dd><?= $s['linkedin'] ? '<a href="' . e($s['linkedin']) . '" target="_blank" rel="noopener">' . e($s['linkedin']) . '</a>' : '—' ?></dd><dt>GitHub</dt><dd><?= $s['github'] ? '<a href="' . e($s['github']) . '" target="_blank" rel="noopener">' . e($s['github']) . '</a>' : '—' ?></dd>
<dt>Emergency</dt><dd><?= e(trim($s['emergency_name'] . ' ' . $s['emergency_phone']) ?: '—') ?></dd><dt>Bio</dt><dd><?= nl2br(e($s['bio'] ?: '—')) ?></dd></dl>
<?php foreach ($hist as $h): ?><div class="mini-row stack small"><b><?= e($h['title']) ?></b> · <?= e($h['org']) ?> <span class="muted">(<?= $h['kind'] === 'work' ? 'work' : 'education' ?>, <?= e(trim($h['from_year'] . ' ' . $h['to_year'])) ?>)</span></div><?php endforeach; ?></div>
</div>
<?php if ($sup): ?>
<div class="card"><h3>Administration <span class="muted small">(Super Admin)</span></h3><div class="grid g2">
<form method="post" class="card" style="margin:0;background:var(--bg)"><?= csrf_field() ?><input type="hidden" name="action" value="tutor"><input type="hidden" name="e" value="<?= $eid ?>"><h3>Assigned tutor</h3>
 <div class="f"><select name="tutor_id"><option value="">Not assigned</option><?php foreach ($tutors as $t): ?><option value="<?= $t['id'] ?>" <?= (int)$en['tutor_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select><small class="muted">Only tutors assigned to <?= e($en['ctitle']) ?> are listed.</small></div><button class="btn dark">Save tutor</button></form>
<form method="post" class="card" style="margin:0;background:var(--bg)"><?= csrf_field() ?><input type="hidden" name="action" value="unlock"><input type="hidden" name="e" value="<?= $eid ?>"><h3>Apply for a new course</h3>
 <div class="f"><select name="unlock"><option value="auto" <?= $s['unlock_override'] === null ? 'selected' : '' ?>>Automatic (<?= (int)lcfg('unlock_days') ?> days after the course starts)</option><option value="open" <?= (string)$s['unlock_override'] === '1' ? 'selected' : '' ?>>Unlocked now</option><option value="hold" <?= $s['unlock_override'] !== null && (string)$s['unlock_override'] === '0' ? 'selected' : '' ?>>Held (not allowed)</option></select><small class="muted">Now: <?= $second['ok'] ? 'unlocked' : 'locked' . ($second['date'] ? ' until ' . e(dt($second['date'])) : '') ?>.</small></div><button class="btn dark">Save</button></form>
<form method="post" class="card" style="margin:0;background:var(--bg)"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="e" value="<?= $eid ?>"><h3>Enrolment status</h3>
 <div class="f"><select name="status"><option value="Active" <?= $en['status'] === 'Active' ? 'selected' : '' ?>><?= $en['status'] === 'Pending' ? 'Activate now (waive the fee)' : 'Active' ?></option><option value="Withdrawn" <?= $en['status'] === 'Withdrawn' ? 'selected' : '' ?>>Withdrawn</option></select></div><button class="btn dark">Save</button></form>
<form method="post" class="card" style="margin:0;background:var(--bg)" data-confirm="Reset this student's password?"><?= csrf_field() ?><input type="hidden" name="action" value="password"><input type="hidden" name="e" value="<?= $eid ?>"><h3>Reset password</h3>
 <div class="f"><input name="pw" type="text" minlength="8" placeholder="New password (8+ characters)" autocomplete="off"></div><button class="btn dark">Reset</button></form>
</div></div><?php endif; ?>
<?php admin_foot();
