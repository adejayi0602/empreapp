<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Choose a new password | Empre Technologies'; $desc = 'Choose a new Empre student password.'; $active = 'training.php';
$token = (string)($_GET['t'] ?? $_POST['t'] ?? ''); $r = pw_reset_find('students', $token); $error = '';
if ($r && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $n = (string)($_POST['new'] ?? ''); $c = (string)($_POST['confirm'] ?? '');
    if (strlen($n) < 8) $error = 'The new password must be at least 8 characters.';
    elseif ($n !== $c) $error = 'The two passwords do not match.';
    else { pw_reset_apply($r, $n); unset($_SESSION['pre']); flash('Your password has been changed. Sign in with your new password.'); redirect('student-login.php'); }
}
include __DIR__ . '/inc/head.php';
?>
<section class="section"><div class="container"><div class="auth-card">
  <div class="auth-ico"><?= svg_icon('grad') ?></div>
  <h1>Choose a new password</h1>
  <?php if (!$r): ?>
  <div class="alert fail">This reset link is not valid. It may have expired or already been used.</div>
  <p><a class="btn btn-primary" href="student-forgot.php">Get a new link</a></p>
  <?php else: ?>
  <?php if ($error): ?><div class="alert fail"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="student-reset.php"><?= csrf_field() ?><input type="hidden" name="t" value="<?= e($token) ?>">
    <div class="field"><label for="new">New password</label><input id="new" name="new" type="password" autocomplete="new-password" minlength="8" required autofocus><small class="help">At least 8 characters.</small></div>
    <div class="field"><label for="confirm">Confirm new password</label><input id="confirm" name="confirm" type="password" autocomplete="new-password" required></div>
    <button class="btn btn-primary" style="width:100%;justify-content:center" type="submit">Change password</button>
  </form><?php endif; ?>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
