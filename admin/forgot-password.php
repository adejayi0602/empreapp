<?php
require __DIR__ . '/../lib/bootstrap.php';
if (!qv("SELECT COUNT(*) FROM admins")) redirect('setup.php');
require_once __DIR__ . '/../lib/admin_ui.php';
if (admin_user()) redirect('my-security.php');
$sent = false; $err = ''; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $email = line(post('email', 150));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter the email address of your staff account.';
    else { pw_reset_request('admins', $email); $sent = true; }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Forgot password | Empre Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="../assets/css/admin.css"></head><body>
<div class="login"><form class="box" method="post"><img src="../assets/img/logo-icon.png" alt=""><h1>Forgot password</h1>
<?php if ($sent): ?><div class="flash ok">If a staff account exists for <b><?= e($email) ?></b>, we have sent a link to choose a new password. It works once and expires in one hour.</div>
<?php else: ?><p>Enter your email and we will send you a reset link.</p><?php if ($err): ?><div class="flash err"><?= e($err) ?></div><?php endif; ?>
<?= csrf_field() ?><div class="f"><label>Email</label><input type="email" name="email" value="<?= e($email) ?>" required autofocus></div><button class="btn" style="width:100%">Send reset link</button><?php endif; ?>
<p class="muted small" style="text-align:center;margin-top:14px"><a href="login.php">← Back to sign in</a></p></form></div></body></html>
