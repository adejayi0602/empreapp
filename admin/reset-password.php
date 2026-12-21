<?php
require __DIR__ . '/../lib/bootstrap.php';
if (!qv("SELECT COUNT(*) FROM admins")) redirect('setup.php');
require_once __DIR__ . '/../lib/admin_ui.php';
$token = (string)($_GET['t'] ?? $_POST['t'] ?? ''); $r = pw_reset_find('admins', $token); $err = '';
if ($r && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $n = (string)($_POST['new'] ?? ''); $c = (string)($_POST['confirm'] ?? '');
    if (strlen($n) < 10) $err = 'The new password must be at least 10 characters.';
    elseif ($n !== $c) $err = 'The two passwords do not match.';
    else { pw_reset_apply($r, $n); unset($_SESSION['pre']); flash('Your password has been changed. Sign in with your new password.'); redirect('login.php'); }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>New password | Empre Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="../assets/css/admin.css"></head><body>
<div class="login"><form class="box" method="post"><img src="../assets/img/logo-icon.png" alt=""><h1>Choose a new password</h1>
<?php if (!$r): ?><div class="flash err">This reset link is not valid. It may have expired or already been used.</div><p style="text-align:center"><a class="btn" href="forgot-password.php">Get a new link</a></p>
<?php else: ?><?php if ($err): ?><div class="flash err"><?= e($err) ?></div><?php endif; ?><?= csrf_field() ?><input type="hidden" name="t" value="<?= e($token) ?>">
<div class="f"><label>New password</label><input type="password" name="new" minlength="10" required autofocus autocomplete="new-password"><small class="muted">At least 10 characters.</small></div>
<div class="f"><label>Confirm new password</label><input type="password" name="confirm" required autocomplete="new-password"></div><button class="btn" style="width:100%">Change password</button><?php endif; ?></form></div></body></html>
