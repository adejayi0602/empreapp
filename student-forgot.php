<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Forgot password | Empre Technologies'; $desc = 'Reset your Empre student password.'; $active = 'training.php';
if (student_user()) redirect('student-profile.php?tab=security');
$sent = false; $error = ''; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $email = line(post('email', 150));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = 'Enter the email address you signed up with.';
    else { pw_reset_request('students', $email); $sent = true; }
}
include __DIR__ . '/inc/head.php';
?>
<section class="section"><div class="container"><div class="auth-card">
  <div class="auth-ico"><?= svg_icon('grad') ?></div>
  <h1>Forgot your password?</h1>
  <?php if ($sent): ?>
  <div class="alert ok"><b>Check your email.</b> If an Empre student account exists for <b><?= e($email) ?></b>, we have sent a link to choose a new password. The link works once and expires in one hour.</div>
  <p class="help">Nothing in your inbox after a few minutes? Check your spam folder, or <a href="student-forgot.php">try again</a>.</p>
  <?php else: ?>
  <p>Enter your email address and we will send you a link to choose a new password.</p>
  <?php if ($error): ?><div class="alert fail"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="student-forgot.php"><?= csrf_field() ?>
    <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="email" required autofocus></div>
    <button class="btn btn-primary" style="width:100%;justify-content:center" type="submit">Send reset link</button>
  </form><?php endif; ?>
  <p class="help" style="text-align:center"><a href="student-login.php">← Back to sign in</a></p>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
