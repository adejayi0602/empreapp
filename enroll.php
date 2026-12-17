<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Apply for the Scholarship | Empre Technologies Training'; $desc = 'Apply for an Empre Technologies scholarship course and get your student dashboard.'; $active = 'training.php';
if (student_user()) redirect('student-courses.php');
// Enrolment is by private invitation: the link in the congratulation email carries a token that belongs to one selected applicant.
$tok = (string)($_GET['t'] ?? $_POST['t'] ?? '');
if ($tok === '') { require __DIR__ . '/lib/direct_signup.php'; exit; }   // no invitation link: normal sign-up for courses that are open for it
$ap = $tok !== '' ? sch_by_token($tok) : null;
if ($ap && empty($ap['link_opened_at'])) run("UPDATE sch_applicants SET link_opened_at=? WHERE id=?", [now(), $ap['id']]);   // first click on the emailed link proves the email arrived
$state = $tok === '' ? 'none' : (!$ap ? 'invalid' : ($ap['status'] === 'Enrolled' || $ap['student_id'] ? 'enrolled' : (strtotime((string)$ap['token_expires']) < time() ? 'expired' : 'ok')));
$errors = []; $v = $ap ? ['name' => $ap['name'], 'age' => (string)$ap['age'], 'sex' => $ap['sex'], 'location' => $ap['location'], 'email' => $ap['email'], 'phone' => $ap['phone']] : [];
$course = $ap ? q1("SELECT * FROM courses WHERE id=? AND active=1", [$ap['course_id']]) : null;
if ($state === 'ok' && !$course) $state = 'invalid';

if ($state === 'ok' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (['name', 'age', 'sex', 'location', 'phone'] as $k) $v[$k] = line(post($k, 120));
    $pw = (string)($_POST['password'] ?? ''); $pw2 = (string)($_POST['password2'] ?? '');
    if (post('hp_extra_notes') !== '') $errors['form'] = 'We could not submit this form. If your browser filled in a hidden field, please refresh the page and try again.';
    elseif (time() - (int)post('_ts', 12) < 3) $errors['form'] = 'That was very quick. Please check your details and press the button again.';
    if (isset($_SESSION['last_enrol']) && time() - $_SESSION['last_enrol'] < 10) $errors['form'] = 'Please wait a few seconds before submitting again.';
    if (throttled('enrol:' . client_ip(), 10, 3600)) $errors['form'] = 'Too many attempts from this connection. Please try again later.';
    if (mb_strlen($v['name']) < 3 || !str_contains($v['name'], ' ')) $errors['name'] = 'Please enter your full name (first and last name).';
    if (!ctype_digit($v['age']) || (int)$v['age'] < 10 || (int)$v['age'] > 99) $errors['age'] = 'Enter a valid age (10 to 99).';
    if (!in_array($v['sex'], SEXES, true)) $errors['sex'] = 'Please select an option.';
    if (mb_strlen($v['location']) < 2) $errors['location'] = 'Please tell us where you are located.';
    if (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $v['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    if (strlen($pw) < 8) $errors['password'] = 'Choose a password of at least 8 characters.';
    elseif ($pw !== $pw2) $errors['password2'] = 'The two passwords do not match.';
    if (q1("SELECT id FROM students WHERE lower(email)=lower(?) AND password_hash IS NOT NULL", [$v['email']])) $errors['form'] = 'An account with this email already exists. Please sign in to your student portal.';
    if (!$errors) { try {
        throttle_hit('enrol:' . client_ip());
        $d = $v + ['course_id' => (int)$course['id'], 'no_task' => 1];
        $old = q1("SELECT * FROM students WHERE lower(email)=lower(?) AND password_hash IS NULL ORDER BY id DESC LIMIT 1", [$v['email']]);   // a record made before accounts existed
        if ($old) { $sid = (int)$old['id']; $code = $old['student_code']; run("UPDATE students SET name=?,age=?,sex=?,location=?,phone=?,course_id=?,course_title=?,updated_at=? WHERE id=?", [$v['name'], (int)$v['age'], $v['sex'], $v['location'], $v['phone'], $course['id'], $course['title'], now(), $sid]); }
        else { $r = create_student($d); $sid = $r['id']; $code = $r['code']; }
        run("UPDATE students SET password_hash=?, country='Nigeria' WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), $sid]);
        $enId = create_enrollment($sid, $course, 'scholarship');   // an invited applicant is always on the scholarship route, even if the scholarship is paused later
        $fee = course_fee($course, true); run("UPDATE students SET fee=? WHERE id=?", [$fee, $sid]);
        run("UPDATE sch_applicants SET status='Enrolled', student_id=?, enrolled_at=?, token=NULL, name=?, age=?, sex=?, location=?, phone=?, updated_at=? WHERE id=?", [$sid, now(), $v['name'], (int)$v['age'], $v['sex'], $v['location'], $v['phone'], now(), $ap['id']]);
        log_act('scholarship', (int)$ap['id'], "Enrolled as $code");
        $_SESSION['last_enrol'] = time();
        send_mail(NOTIFY_EMAIL, 'Selected applicant enrolled ' . $code . ' - ' . $course['title'],
            "A selected scholarship applicant completed enrolment\n\nStudent ID: $code\nApplication no.: {$ap['code']}\nName: {$v['name']}\nCourse: {$course['title']}\nScore: {$ap['score']}%\nEmail: {$v['email']}\nPhone: {$v['phone']}\nApplication fee: " . ($fee > 0 ? money($fee) . ' (awaiting payment on the portal)' : 'none') . "\n\nOpen Admin > Payments to confirm once they pay.", $v['email']);
        learn_mail($v['email'], 'Welcome to Empre Technologies, ' . $code, 'Welcome, ' . explode(' ', $v['name'])[0] . '!',
            "Your student account is ready for {$course['title']}.\n\nYour Student ID is $code." . ($fee > 0 ? "\n\nNext step: sign in to your portal and pay the application fee of " . money($fee) . " there, then tap \"I have made the payment\". Your portal unlocks once our team confirms the payment." : "\n\nSign in to your portal. Our team will unlock it shortly."), 'Sign in to my portal', 'student-login.php', 'info', 'Enrolment');
        $_SESSION['welcome'] = ['name' => $v['name'], 'code' => $code, 'course' => $course['title'], 'email' => $v['email'], 'fee' => $fee];
        redirect('student-welcome.php');
    } catch (Throwable $ex) {
        error_log('enroll failed: ' . $ex->getMessage());
        try { log_act('error', 0, 'Student sign-up failed: ' . substr($ex->getMessage(), 0, 180)); } catch (Throwable $e2) {}
        $errors['form'] = 'Something went wrong while creating your account, so nothing was saved. Please try again in a moment, or contact us if it keeps happening.';
    } }
}
include __DIR__ . '/inc/head.php';
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
?>
<section class="banner"><div class="container">
  <div class="crumbs"><a href="index.php">Home</a><span>/</span><a href="training.php">Training</a><span>/</span><span class="cur">Enrol</span></div>
  <h1><?= $state === 'ok' ? 'Complete your enrolment' : 'Scholarship enrolment' ?></h1><p><?= $state === 'ok' ? 'Congratulations on being selected. Choose a password to create your student account.' : 'Enrolment is by invitation after the scholarship assessment.' ?></p>
</div></section>
<section class="section"><div class="container enrol-wrap">
<?php if ($state === 'ok'): ?>
  <div class="form-card">
    <h3>Welcome, <?= e(explode(' ', $ap['name'])[0]) ?> 🎉</h3>
    <p>You are selected for <b><?= e($course['title']) ?></b>. Check your details, then choose a password. You will pay the application fee on your student portal after you sign in.</p>
    <?php if (isset($errors['form'])): ?><div class="alert fail"><?= e($errors['form']) ?></div><?php endif; ?>
    <form method="post" action="enroll.php?t=<?= e($tok) ?>" novalidate>
      <?= csrf_field() ?><input type="hidden" name="t" value="<?= e($tok) ?>">
      <div class="field"><label>Course</label><input value="<?= e($course['title']) ?>" readonly style="background:#f3f1ef"></div>
      <div class="field"><label for="name">Full name (as it should appear on your certificate)</label><input id="name" name="name" value="<?= e($v['name']) ?>" autocomplete="name" required><?= $err('name') ?></div>
      <div class="form-row">
        <div class="field"><label for="age">Age</label><input id="age" name="age" type="number" min="10" max="99" value="<?= e($v['age']) ?>" required><?= $err('age') ?></div>
        <div class="field"><label for="sex">Sex</label><select id="sex" name="sex" required><?php foreach (SEXES as $s): ?><option <?= $v['sex'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select><?= $err('sex') ?></div>
      </div>
      <div class="field"><label for="location">Location (city / state)</label><input id="location" name="location" value="<?= e($v['location']) ?>" required><?= $err('location') ?></div>
      <div class="form-row">
        <div class="field"><label>Email address</label><input value="<?= e($v['email']) ?>" readonly style="background:#f3f1ef"></div>
        <div class="field"><label for="phone">Phone number</label><input id="phone" name="phone" type="tel" value="<?= e($v['phone']) ?>" required><?= $err('phone') ?></div>
      </div>
      <div class="form-row">
        <div class="field"><label for="password">Create a password</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required><?= $err('password') ?></div>
        <div class="field"><label for="password2">Confirm password</label><input id="password2" name="password2" type="password" autocomplete="new-password" minlength="8" required><?= $err('password2') ?></div>
      </div>
      <div class="hp" aria-hidden="true"><label>Leave empty <input type="text" name="hp_extra_notes" tabindex="-1" autocomplete="off" data-lpignore="true" data-1p-ignore="true"></label></div>
      <input type="hidden" name="_ts" value="<?= time() ?>">
      <button class="btn btn-primary" type="submit">Create my student account <svg class="ic" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></button>
    </form>
  </div>
<?php else: ?>
  <div class="form-card as-card">
  <?php if ($state === 'expired'): ?><h3>This enrolment link has expired</h3><p>Links stay valid for <?= (int)sch('link_days') ?> days. Contact us and we will send you a new one.</p><a class="btn btn-primary" href="scholarship-help.php?kind=<?= urlencode('I need a new enrolment link') ?>&c=<?= e(urlencode($ap['code'])) ?>&e=<?= e(urlencode($ap['email'])) ?>">Request a new link</a>
  <?php elseif ($state === 'enrolled'): ?><h3>You are already enrolled 🎓</h3><p>Your student account exists. Sign in to continue.</p><a class="btn btn-primary" href="student-login.php">Sign in</a>
  <?php elseif ($state === 'invalid'): ?><h3>We could not use that link</h3><p>The link may be incorrect or already used. Open the link from your congratulation email, or contact us for a new one.</p><a class="btn btn-primary" href="scholarship-help.php?kind=<?= urlencode('I need a new enrolment link') ?>">Contact support</a>
  <?php else: ?><h3>Enrolment is by invitation</h3><p>To join the scholarship, apply and take the short assessment. If you are selected, we email you a private link to enrol.</p><a class="btn btn-primary" href="scholarship-apply.php">Apply for the scholarship</a> <a class="btn ghost" href="training.php">Enrol directly in a course</a> <a class="btn ghost" href="student-login.php">Student sign in</a><?php endif; ?>
  </div>
<?php endif; ?>
</div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
