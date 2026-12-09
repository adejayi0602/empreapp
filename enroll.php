<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Apply for the Scholarship | Empre Technologies Training'; $desc = 'Apply for an Empre Technologies scholarship course and get your student dashboard.'; $active = 'training.php';
$courses = active_courses();
$pre = course_by_slug((string)($_GET['c'] ?? ''));
if (student_user()) redirect('student-courses.php' . ($pre ? '?c=' . urlencode($pre['slug']) : ''));
$errors = []; $v = ['name' => '', 'age' => '', 'sex' => '', 'location' => '', 'course_id' => $pre ? (string)$pre['id'] : '', 'email' => '', 'phone' => ''];
$open = lcfg('apply_open') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = line(post($k, 120));
    $pw = (string)($_POST['password'] ?? ''); $pw2 = (string)($_POST['password2'] ?? '');
    // Anti-spam: a hidden trap field and a minimum fill time. Browsers can autofill the trap, so we never redirect silently - we tell the person what happened and keep what they typed.
    if (post('hp_extra_notes') !== '') $errors['form'] = 'We could not submit this form. If your browser filled in a hidden field, please refresh the page and try again.';
    elseif (time() - (int)post('_ts', 12) < 3) $errors['form'] = 'That was very quick. Please check your details and press the button again.';
    if (!$open) $errors['form'] = 'Scholarship applications are closed at the moment. Please check back soon.';
    if (isset($_SESSION['last_enrol']) && time() - $_SESSION['last_enrol'] < 10) $errors['form'] = 'Please wait a few seconds before submitting again.';
    if (throttled('enrol:' . client_ip(), 10, 3600)) $errors['form'] = 'Too many applications from this connection. Please try again later.';
    if (mb_strlen($v['name']) < 3 || !str_contains($v['name'], ' ')) $errors['name'] = 'Please enter your full name (first and last name).';
    if (!ctype_digit($v['age']) || (int)$v['age'] < 10 || (int)$v['age'] > 99) $errors['age'] = 'Enter a valid age (10–99).';
    if (!in_array($v['sex'], SEXES, true)) $errors['sex'] = 'Please select an option.';
    if (mb_strlen($v['location']) < 2) $errors['location'] = 'Please tell us where you are located.';
    $course = ctype_digit($v['course_id']) ? q1("SELECT * FROM courses WHERE id=? AND active=1", [(int)$v['course_id']]) : null;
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
        $enId = create_enrollment($sid, $course);
        $fee = course_fee($course, true); run("UPDATE students SET fee=? WHERE id=?", [$fee, $sid]);
        $_SESSION['last_enrol'] = time();
        send_mail(NOTIFY_EMAIL, 'New scholarship application ' . $code . ' - ' . $course['title'],
            "New scholarship application\n\nStudent ID: $code\nName: {$v['name']}\nCourse: {$course['title']}\nEmail: {$v['email']}\nPhone: {$v['phone']}\nApplication fee: " . ($fee > 0 ? money($fee) . ' (awaiting payment)' : 'none') . "\n\nOpen Admin > Students to follow up and confirm the payment.", $v['email']);
        learn_mail($v['email'], 'Welcome to Empre Technologies, ' . $code, 'Application received, ' . explode(' ', $v['name'])[0],
            "Thank you for applying for {$course['title']}.\n\nYour Student ID is $code." . ($fee > 0 ? "\n\nNext step: pay the application fee of " . money($fee) . " and submit your payment reference on your dashboard. Your account unlocks once our team confirms the payment." : "\n\nYour dashboard is open."), 'Open my dashboard', 'student-dash.php', 'info', 'Application received');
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
$fee0 = lcfg('app_fee');
?>
<section class="banner"><div class="container">
  <div class="crumbs"><a href="index.php">Home</a><span>/</span><a href="training.php">Training</a><span>/</span><span class="cur">Apply</span></div>
  <h1>Apply for the scholarship</h1><p>Create your student account. Tuition is free during the scholarship period. A small application fee confirms your place.</p>
</div></section>
<section class="section"><div class="container enrol-wrap">
  <div class="form-card">
    <h3>Student application</h3><p>All fields are required. You choose your own password and use it to sign in to your dashboard.<?= (float)$fee0 > 0 ? ' Application fee: <b>' . e(money($fee0)) . '</b>.' : '' ?></p>
    <?php if (isset($errors['form'])): ?><div class="alert fail"><?= e($errors['form']) ?></div><?php endif; ?>
    <?php if (!$open): ?><div class="alert warn">Scholarship applications are closed at the moment.</div><?php endif; ?>
    <form method="post" action="enroll.php<?= $pre ? '?c=' . e($pre['slug']) : '' ?>" novalidate>
      <?= csrf_field() ?>
      <div class="field"><label for="course_id">Course</label>
        <select id="course_id" name="course_id" required>
          <option value="">Select a course</option>
          <?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (string)$c['id'] === $v['course_id'] ? 'selected' : '' ?>><?= e($c['title']) ?><?= $c['duration'] ? ' · ' . e($c['duration']) : '' ?></option><?php endforeach; ?>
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
</div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
