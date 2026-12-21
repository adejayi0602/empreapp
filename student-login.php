<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Student sign in | Empre Technologies'; $desc = 'Sign in to your Empre Technologies student dashboard.'; $active = 'training.php';
if (student_user()) redirect('student-dash.php');
$error = ''; $email = $_SESSION['welcome']['email'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $do = post('do', 12);
    if ($do === 'cancel') { unset($_SESSION['pre']); redirect('student-login.php'); }
    elseif ($do === 'code') {
        if (!login_pre('students')) $error = 'Your sign-in timed out. Please start again.';
        elseif (login_mfa_locked('students')) $error = 'Too many wrong codes. Please wait 10 minutes and try again.';
        elseif (!login_submit_code('students', (string)($_POST['code'] ?? ''))) $error = 'That code is not correct. Check your authenticator app, or use a recovery code.';
    } elseif ($do === 'reactivate') {
        $p = login_pre('students');
        if ($p && login_state('students') === 'react') { $_SESSION['pre']['react_ok'] = true; run("UPDATE students SET self_deactivated=0, deactivated_at=NULL WHERE id=?", [(int)$p['id']]); log_act('student', (int)$p['id'], 'Account reactivated by the student'); }
    } else {
        $email = line(post('email', 150)); $pw = (string)($_POST['password'] ?? '');
        $key = 'slogin:' . client_ip() . ':' . strtolower($email);
        if (throttled($key, 8, 900)) $error = 'Too many attempts. Please wait 15 minutes and try again.';
        else {
            $a = q1("SELECT * FROM students WHERE lower(email)=lower(?) AND password_hash IS NOT NULL ORDER BY id DESC LIMIT 1", [$email]);
            $hash = $a['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuF7wQXn0v3v0m3kE5m6bQ0y1rJzK3gS2';
            if ($a && password_verify($pw, $hash) && $a['status'] !== 'Withdrawn') login_pre_set('students', $a);
            else { throttle_hit($key); $error = 'We could not sign you in. Check your email and password.'; }
        }
    }
    if (!$error && login_state('students') === 'done') { $sid = (int)$_SESSION['pre']['id']; unset($_SESSION['pre']); student_login($sid); redirect('student-dash.php'); }
}
$state = login_state('students');
include __DIR__ . '/inc/head.php';
?>
<section class="section"><div class="container"><div class="auth-card">
  <div class="auth-ico"><?= svg_icon('grad') ?></div>
  <h1><?= $state === 'mfa' ? 'Two-step verification' : ($state === 'react' ? 'Welcome back' : 'Student sign in') ?></h1><p><?= $state === '' ? 'Sign in with the email and password you created when you applied.' : '' ?></p>
  <?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?><div class="alert <?= $t === 'ok' ? 'ok' : 'fail' ?>"><?= e($m) ?></div><?php endforeach; unset($_SESSION['flash']); ?>
  <?php if ($error): ?><div class="alert fail"><?= e($error) ?></div><?php endif; ?>
  <?php if ($state === 'mfa'): ?>
  <form method="post" action="student-login.php"><?= csrf_field() ?><input type="hidden" name="do" value="code">
    <div class="field"><label for="code">6-digit code from your authenticator app</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus placeholder="123456"></div>
    <p class="help">Lost your phone? Enter one of your recovery codes instead (like <b>ab12-cd34</b>).</p>
    <button class="btn btn-primary" style="width:100%;justify-content:center" type="submit">Verify</button><button class="btn btn-outline-dark" style="width:100%;justify-content:center;margin-top:8px" name="do" value="cancel" formnovalidate>Cancel</button></form>
  <?php elseif ($state === 'react'): ?>
  <form method="post" action="student-login.php"><?= csrf_field() ?><input type="hidden" name="do" value="reactivate"><div class="alert ok">Your account is currently deactivated. Reactivate it to continue where you left off.</div>
    <button class="btn btn-primary" style="width:100%;justify-content:center" type="submit">Reactivate my account</button><button class="btn btn-outline-dark" style="width:100%;justify-content:center;margin-top:8px" name="do" value="cancel" formnovalidate>Not now</button></form>
  <?php else: ?>
  <form method="post" action="student-login.php"><?= csrf_field() ?>
    <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="email" required autofocus></div>
    <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
    <button class="btn btn-primary" style="width:100%;justify-content:center" type="submit">Sign in <?= svg_icon('arrow') ?></button>
  </form><?php endif; ?>
  <?php if ($state === ''): ?><p class="help">Forgotten your password? Email <a href="mailto:<?= e(setting('company_email')) ?>"><?= e(setting('company_email')) ?></a> with your Student ID and we will reset it.</p>
  <p class="help">New here? <a href="training.php">Apply for a scholarship course</a></p><?php endif; ?>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
