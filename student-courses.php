<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Apply for another course | Empre Technologies'; $desc = 'Apply for another scholarship course.'; $active = 'training.php';
$s = require_active_student();
$second = second_course_state($s);
$have = array_map('intval', array_column(q("SELECT course_id FROM enrollments WHERE student_id=? AND status<>'Withdrawn'", [$s['id']]), 'course_id'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $c = q1("SELECT * FROM courses WHERE id=? AND active=1", [(int)post('course_id')]);
    if (!$c || in_array((int)$c['id'], $have, true)) flash('That course is not available to you.', 'err');
    elseif (course_route($c) === 'closed') flash('That course is not enrolling right now.', 'err');
    elseif (course_route($c) === 'direct' && !course_direct_ready($c)) flash('Please contact us to enrol in that course.', 'err');
    elseif (course_route($c) === 'direct' && $s['unlock_override'] !== null && $s['unlock_override'] !== '' && (int)$s['unlock_override'] === 0) flash('An administrator has paused new course applications on your account. Please contact us.', 'err');
    elseif (course_route($c) === 'scholarship' && !$second['ok']) flash($second['why'] ?: 'You cannot apply for another course yet.', 'err');
    elseif (course_route($c) === 'scholarship' && lcfg('apply_open') !== '1') flash('Scholarship applications are closed at the moment.', 'err');
    else {
        $enId = create_enrollment((int)$s['id'], $c);
        log_act('student', (int)$s['id'], 'Applied for another course: ' . $c['title']);
        $dr = course_route($c) === 'direct';
        flash(($dr ? 'Your enrolment in ' : 'Your application for ') . $c['title'] . ' was received.' . ($dr ? ' Pay the course fee below to unlock it.' : (course_fee($c, false) > 0 ? ' Pay the application fee below to unlock it.' : '')));
        redirect('student-dash.php?e=' . $enId);
    }
    redirect('student-courses.php');
}
$courses = active_courses(); $pre = (string)($_GET['c'] ?? '');
include __DIR__ . '/inc/head.php';
student_bar($s, 'student-courses.php');
echo '<section class="section sd"><div class="container">';
foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="alert ' . ($t === 'ok' ? 'ok' : 'fail') . '">' . e($m) . '</div>'; unset($_SESSION['flash']);
?>
<div class="sd-card"><h2>Apply for another course</h2>
<?php if ($second['ok']): ?><p>You can apply for another course now. Your new course starts as soon as it is confirmed.</p>
<?php else: ?><div class="sd-lock" style="margin:0"><b>Locked.</b> <?= e($second['why']) ?><?= $second['date'] ? ' It unlocks on <b>' . e(dt($second['date'], 'j F Y')) . '</b>.' : '' ?></div><?php endif; ?></div>
<div class="sd-courses">
<?php foreach ($courses as $c): $mine = in_array((int)$c['id'], $have, true); ?>
  <div class="sd-card <?= $pre === $c['slug'] ? 'hl' : '' ?>"><h3><?= e($c['title']) ?></h3><p class="muted small"><?= e($c['duration']) ?> · <?= e($c['level']) ?> · <?= e($c['mode']) ?></p><p><?= e($c['summary']) ?></p>
    <?php if ($mine): ?><span class="sd-pill ok">Already on your account</span>
    <?php elseif (course_route($c) === 'closed'): ?><span class="sd-pill warn">Not enrolling right now</span>
    <?php elseif (course_route($c) === 'direct' && !course_direct_ready($c)): ?><a class="btn ghost sm" href="contact.php">Contact us to enrol</a>
    <?php elseif (course_route($c) === 'direct' || $second['ok']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="course_id" value="<?= (int)$c['id'] ?>"><button class="btn btn-primary sm" type="submit"><?= course_route($c) === 'direct' ? 'Enrol · fee ' . e(money($c['fee'])) : 'Apply' . (course_fee($c, false) > 0 ? ' · fee ' . e(money(course_fee($c, false))) : '') ?></button></form>
    <?php else: ?><span class="btn btn-disabled sm">🔒 Locked</span><?php endif; ?></div>
<?php endforeach; ?></div>
<?php echo '</div></section>'; include __DIR__ . '/inc/foot.php';
