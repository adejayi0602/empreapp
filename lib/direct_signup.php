<?php
// Normal (paid) sign-up. Loaded by enroll.php when it is opened without an invitation link.
$title = 'Enrol in a course | Empre Technologies Training'; $desc = 'Enrol in an Empre Technologies course, pay the course fee and get your student dashboard.'; $active = 'training.php';
$courses = array_values(array_filter(active_courses(), fn($c) => course_route($c) === 'direct' && course_direct_ready($c)));
$pre = course_by_slug((string)($_GET['c'] ?? ''));
if (student_user()) redirect('student-courses.php' . ($pre ? '?c=' . urlencode($pre['slug']) : ''));
if ($pre && !in_array($pre['id'], array_column($courses, 'id'), false)) { $cta = course_cta($pre); if ($cta[2] === 'scholarship') redirect($cta[1]); $pre = null; }
$errors = []; $v = ['name' => '', 'age' => '', 'sex' => '', 'location' => '', 'course_id' => $pre ? (string)$pre['id'] : '', 'email' => '', 'phone' => ''];
$open = (bool)$courses;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = line(post($k, 120));
    $pw = (string)($_POST['password'] ?? ''); $pw2 = (string)($_POST['password2'] ?? '');
    // Anti-spam: a hidden trap field and a minimum fill time. Browsers can autofill the trap, so we never redirect silently - we tell the person what happened and keep what they typed.
    if (post('hp_extra_notes') !== '') $errors['form'] = 'We could not submit this form. If your browser filled in a hidden field, please refresh the page and try again.';
    elseif (time() - (int)post('_ts', 12) < 3) $errors['form'] = 'That was very quick. Please check your details and press the button again.';
    if (!$open) $errors['form'] = 'No course is open for direct enrolment right now. Please check back soon or contact us.';
    if (isset($_SESSION['last_enrol']) && time() - $_SESSION['last_enrol'] < 10) $errors['form'] = 'Please wait a few seconds before submitting again.';
    if (throttled('enrol:' . client_ip(), 10, 3600)) $errors['form'] = 'Too many applications from this connection. Please try again later.';
    if (mb_strlen($v['name']) < 3 || !str_contains($v['name'], ' ')) $errors['name'] = 'Please enter your full name (first and last name).';
    if (!ctype_digit($v['age']) || (int)$v['age'] < 10 || (int)$v['age'] > 99) $errors['age'] = 'Enter a valid age (10–99).';
    if (!in_array($v['sex'], SEXES, true)) $errors['sex'] = 'Please select an option.';
    if (mb_strlen($v['location']) < 2) $errors['location'] = 'Please tell us where you are located.';
    $course = ctype_digit($v['course_id']) ? q1("SELECT * FROM courses WHERE id=? AND active=1", [(int)$v['course_id']]) : null;
    if ($course && !(course_route($course) === 'direct' && course_direct_ready($course))) $course = null;
    if (!$course) $errors['course_id'] = 'Please select a course.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $v['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    if (strlen($pw) < 8) $errors['password'] = 'Choose a password of at least 8 characters.';
    elseif ($pw !== $pw2) $errors['password2'] = 'The two passwords do not match.';
    if (!isset($errors['email']) && q1("SELECT id FROM students WHERE lower(email)=lower(?) AND password_hash IS NOT NULL", [$v['email']]))
        $errors['email'] = 'An account with this email already exists. Please sign in to apply for a course.';
    if (!$errors) { try {
        throttle_hit('enrol:' . client_ip());
        $old = q1("SELECT * FROM students WHERE lower(email)=lower(?) AND password_hash IS NULL ORDER BY id DESC LIMIT 1", [$v['email']]);   // enrolled before accounts existed
        if ($old) { $sid = (int)$old['id']; $code = $old['student_code']; run("UPDATE students SET name=?,age=?,sex=?,location=?,phone=?,course_id=?,course_title=?,updated_at=? WHERE id=?", [$v['name'], (int)$v['age'], $v['sex'], $v['location'], $v['phone'], $course['id'], $course['title'], now(), $sid]); }
        else { $r = create_student($v + ['no_task' => 1]); $sid = $r['id']; $code = $r['code']; }
        run("UPDATE students SET password_hash=?, country='Nigeria' WHERE id=?", [password_hash($pw, PASSWORD_DEFAULT), $sid]);
        $enId = create_enrollment($sid, $course, 'direct');
        $fee = (float)$course['fee']; run("UPDATE students SET fee=? WHERE id=?", [$fee, $sid]);
        $_SESSION['last_enrol'] = time();
        send_mail(NOTIFY_EMAIL, 'New course enrolment ' . $code . ' - ' . $course['title'],
            "New course enrolment (direct, no scholarship)\n\nStudent ID: $code\nName: {$v['name']}\nCourse: {$course['title']}\nEmail: {$v['email']}\nPhone: {$v['phone']}\nCourse fee: " . money($fee) . " (awaiting payment)\n\nOpen Admin > Students to follow up and confirm the payment.", $v['email']);
        learn_mail($v['email'], 'Welcome to Empre Technologies, ' . $code, 'Enrolment received, ' . explode(' ', $v['name'])[0],
            "Thank you for enrolling in {$course['title']}.\n\nYour Student ID is $code.\n\nThe course fee is " . money($fee) . ". You can pay in instalments: pay at least " . money($fee * max(1, min(100, (int)lcfg('direct_min_pct'))) / 100) . " by bank transfer and tell us on your dashboard that you have paid. Your classes unlock once our team confirms that payment, and you pay the rest as you go.", 'Open my dashboard', 'student-dash.php', 'info', 'Enrolment received');
        $_SESSION['welcome'] = ['name' => $v['name'], 'code' => $code, 'course' => $course['title'], 'email' => $v['email'], 'fee' => $fee, 'route' => 'direct'];
        redirect('student-welcome.php');
    } catch (Throwable $ex) {
        error_log('enroll failed: ' . $ex->getMessage());
        try { log_act('error', 0, 'Student sign-up failed: ' . substr($ex->getMessage(), 0, 180)); } catch (Throwable $e2) {}
        $errors['form'] = 'Something went wrong while creating your account, so nothing was saved. Please try again in a moment, or contact us if it keeps happening.';
    } }
}
include dirname(__DIR__) . '/inc/head.php';
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
$feeNote = $pre ? money((float)$pre['fee']) : '';
?>
<section class="banner"><div class="container">
  <div class="crumbs"><a href="index.php">Home</a><span>/</span><a href="training.php">Training</a><span>/</span><span class="cur">Apply</span></div>
  <h1>Enrol in a course</h1><p>Create your student account, pay the course fee and your classes unlock once we confirm the payment. No assessment is needed.</p>
</div></section>
<section class="section"><div class="container enrol-wrap">
  <?php if (!$courses): ?><div class="form-card as-card"><h3>Enrolment is by invitation</h3><p>To join the scholarship, apply and take the short assessment. If you are selected, we email you a private link to enrol.</p><?php if (sch_is_live()): ?><a class="btn btn-primary" href="scholarship-apply.php">Apply for the scholarship</a> <?php endif; ?><a class="btn ghost" href="training.php">Browse courses</a> <a class="btn ghost" href="student-login.php">Student sign in</a></div>
  <?php else: ?>
  <div class="form-card">
    <h3>Student enrolment</h3><p>All fields are required. You choose your own password and use it to sign in to your dashboard.<?= $feeNote ? ' Course fee: <b>' . e($feeNote) . '</b>.' : '' ?></p>
    <?php if (isset($errors['form'])): ?><div class="alert fail"><?= e($errors['form']) ?></div><?php endif; ?>
    <?php if (!$open): ?><div class="alert warn">No course is open for direct enrolment right now. <a href="contact.php">Contact us</a>.</div><?php endif; ?>
    <form method="post" action="enroll.php<?= $pre ? '?c=' . e($pre['slug']) : '' ?>" novalidate>
      <?= csrf_field() ?>
      <div class="field"><label for="course_id">Course</label>
        <select id="course_id" name="course_id" required>
          <option value="">Select a course</option>
          <?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (string)$c['id'] === $v['course_id'] ? 'selected' : '' ?>><?= e($c['title']) ?> · <?= e(money($c['fee'])) ?><?= $c['duration'] ? ' · ' . e($c['duration']) : '' ?></option><?php endforeach; ?>
        </select><?= $err('course_id') ?></div>
      <div class="field"><label for="name">Full name</label><input id="name" name="name" value="<?= e($v['name']) ?>" autocomplete="name" required><?= $err('name') ?></div>
      <div class="form-row">
        <div class="field"><label for="age">Age</label><input id="age" name="age" type="number" min="10" max="99" inputmode="numeric" value="<?= e($v['age']) ?>" required><?= $err('age') ?></div>
        <div class="field"><label for="sex">Sex</label><select id="sex" name="sex" required><option value="">Select</option><?php foreach (SEXES as $s): ?><option <?= $v['sex'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select><?= $err('sex') ?></div>
      </div>
      <div class="field"><label for="location">Location (city / state)</label><input id="location" name="location" value="<?= e($v['location']) ?>" autocomplete="address-level2" placeholder="e.g. Akure, Ondo State" required><?= $err('location') ?></div>
      <div class="form-row">
        <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($v['email']) ?>" autocomplete="email" required><?= $err('email') ?></div>
        <div class="field"><label for="phone">Phone number</label><input id="phone" name="phone" type="tel" value="<?= e($v['phone']) ?>" autocomplete="tel" placeholder="+234…" required><?= $err('phone') ?></div>
      </div>
      <div class="form-row">
        <div class="field"><label for="password">Create a password</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required><?= $err('password') ?></div>
        <div class="field"><label for="password2">Confirm password</label><input id="password2" name="password2" type="password" autocomplete="new-password" minlength="8" required><?= $err('password2') ?></div>
      </div>
      <div class="hp" aria-hidden="true"><label>Leave empty <input type="text" name="hp_extra_notes" tabindex="-1" autocomplete="off" data-lpignore="true" data-1p-ignore="true"></label></div>
      <input type="hidden" name="_ts" value="<?= time() ?>">
      <button class="btn btn-primary" type="submit">Create my account <svg class="ic" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></button>
      <p class="help" style="margin-top:14px;font-size:14px;color:var(--muted)">Already have an account? <a href="student-login.php" style="color:var(--brand);font-weight:700">Sign in</a></p>
    </form>
  </div>
<?php endif; ?>
</div></section>
<?php include dirname(__DIR__) . '/inc/foot.php'; ?>
