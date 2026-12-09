<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('staff.manage');
$tutors = q("SELECT id,name,email,active FROM admins WHERE role='tutor' ORDER BY name");
$courses = q("SELECT id,title FROM courses ORDER BY sort,title");
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $tid = (int)post('tutor_id');
    if (q1("SELECT 1 FROM admins WHERE id=? AND role='tutor'", [$tid])) {
        run("DELETE FROM tutor_courses WHERE admin_id=?", [$tid]);
        foreach ((array)($_POST['courses'] ?? []) as $c) if (q1("SELECT 1 FROM courses WHERE id=?", [(int)$c])) run("INSERT OR IGNORE INTO tutor_courses(admin_id,course_id) VALUES(?,?)", [$tid, (int)$c]);
        // Active students with no tutor on a course that now has exactly one tutor are assigned to that tutor
        foreach ($courses as $c) { $t = tutors_for_course((int)$c['id']); if (count($t) === 1) run("UPDATE enrollments SET tutor_id=? WHERE course_id=? AND tutor_id IS NULL AND status='Active'", [$t[0]['id'], $c['id']]); }
        log_act('staff', $tid, 'Tutor courses updated'); flash('Course assignment saved.');
    }
    redirect('learning-tutors.php');
}
$mine = []; foreach (q("SELECT * FROM tutor_courses") as $r) $mine[$r['admin_id']][$r['course_id']] = true;
admin_head('Tutors & courses', 'tutors'); ?>
<div class="card"><h3>Who teaches what</h3><p class="muted">A tutor can only see and manage the courses ticked here, and only the students assigned to them. To add a tutor, create a staff account with the <b>Tutor</b> access level in <a href="staff.php">Staff &amp; access</a>, then tick their courses below. If a course has exactly one tutor, new students are assigned to them automatically; otherwise assign each student from the student's page.</p></div>
<?php foreach ($tutors as $t): ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="tutor_id" value="<?= (int)$t['id'] ?>"><h3><?= e($t['name']) ?> <span class="muted small"><?= e($t['email']) ?></span> <?= !$t['active'] ? badge('Suspended') : '' ?></h3>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:8px;margin-bottom:12px"><?php foreach ($courses as $c): ?><label style="display:flex;gap:8px;align-items:center;font-weight:600"><input type="checkbox" name="courses[]" value="<?= (int)$c['id'] ?>" style="width:auto" <?= isset($mine[$t['id']][$c['id']]) ? 'checked' : '' ?>> <?= e($c['title']) ?></label><?php endforeach; ?></div>
  <button class="btn sm dark">Save courses</button></form>
<?php endforeach; if (!$tutors): ?><div class="card"><p class="muted">No tutors yet. Create one in <a href="staff.php">Staff &amp; access</a> with the Tutor access level.</p></div><?php endif; ?>
<?php admin_foot();
