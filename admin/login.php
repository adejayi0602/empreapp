<?php
require __DIR__ . '/../lib/bootstrap.php';
if (!qv("SELECT COUNT(*) FROM admins")) redirect('setup.php');
require_once __DIR__ . '/../lib/admin_ui.php';
if (admin_user()) redirect(home_page());
$err = ''; $info = '';
function admin_finish_login(int $id): never {
    $u = q1("SELECT * FROM admins WHERE id=?", [$id]);
    unset($_SESSION['pre']); session_regenerate_id(true); guard_trust_ip();
    $_SESSION['admin'] = ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email']];
    run("UPDATE admins SET last_login=?, first_login_at=COALESCE(first_login_at, ?) WHERE id=?", [now(), now(), $u['id']]);
    unset($_SESSION['fails']); redirect('index.php');   // index.php forwards each role to its own landing page
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $do = post('do', 12);
    if ($do === 'cancel') { unset($_SESSION['pre']); redirect('login.php'); }
    elseif ($do === 'code') {
        $p = login_pre('admins');
        if (!$p) $err = 'Your sign-in timed out. Please start again.';
        elseif (login_mfa_locked('admins')) $err = 'Too many wrong codes. Please wait 10 minutes and try again.';
        elseif (!login_submit_code('admins', (string)($_POST['code'] ?? ''))) $err = 'That code is not correct. Check your authenticator app, or use a recovery code.';
    } elseif ($do === 'reactivate') {
        $p = login_pre('admins');
        if ($p && login_state('admins') === 'react') { $_SESSION['pre']['react_ok'] = true; run("UPDATE admins SET active=1, self_deactivated=0 WHERE id=? AND status='active'", [(int)$p['id']]); log_act('staff', (int)$p['id'], 'Account reactivated by its owner'); }
    } else {
        $fails = $_SESSION['fails'] ?? 0; $__em = strtolower(line(post('email', 150)));
        if (($fails >= 5 && time() - ($_SESSION['fail_t'] ?? 0) < 300) || throttled('admlogin:ip:' . client_ip(), 8, 900) || throttled('admlogin:em:' . $__em, 10, 900)) $err = 'Too many attempts. Please wait 15 minutes.';
        else {
            $u = q1("SELECT * FROM admins WHERE email=?", [$__em]);
            if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
                $why = acct_block_reason('admins', $u);
                if ($why) $err = $why;
                else { login_pre_set('admins', $u); }
            } else { $_SESSION['fails'] = ($fails >= 5 ? 0 : $fails) + 1; $_SESSION['fail_t'] = time(); throttle_hit('admlogin:ip:' . client_ip()); throttle_hit('admlogin:em:' . $__em); guard_note('admin-login-fail', 4, $__em); usleep(600000); $err = 'Incorrect email or password.'; }
        }
    }
    if (!$err && ($st = login_state('admins')) === 'done') admin_finish_login((int)$_SESSION['pre']['id']);
}
$state = login_state('admins');
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Sign in | Empre Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="../assets/css/admin.css"></head><body>
<div class="login"><form class="box" method="post"><img src="../assets/img/logo-icon.png" alt=""><h1><?= $state === 'mfa' ? 'Two-step verification' : ($state === 'react' ? 'Welcome back' : 'Admin sign in') ?></h1><p>Empre Technologies dashboard</p>
<?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="flash ' . e($t) . '">' . e($m) . '</div>'; unset($_SESSION['flash']); ?>
<?php if ($err): ?><div class="flash err"><?= e($err) ?></div><?php endif; ?>
<?= csrf_field() ?>
<?php if ($state === 'mfa'): ?>
<input type="hidden" name="do" value="code"><div class="f"><label>6-digit code from your authenticator app</label><input name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus placeholder="123456"></div>
<p class="muted small">Lost your phone? Enter one of your recovery codes instead (like <b>ab12-cd34</b>).</p>
<button class="btn" style="width:100%">Verify</button> <button class="btn ghost" style="width:100%;margin-top:8px" name="do" value="cancel" formnovalidate>Cancel</button>
<?php elseif ($state === 'react'): ?>
<input type="hidden" name="do" value="reactivate"><div class="flash ok">Your account is currently deactivated. Reactivate it to continue.</div>
<button class="btn" style="width:100%">Reactivate my account</button> <button class="btn ghost" style="width:100%;margin-top:8px" name="do" value="cancel" formnovalidate>Not now</button>
<?php else: ?>
<div class="f"><label>Email</label><input type="email" name="email" required autofocus></div>
<div class="f"><label>Password</label><input type="password" name="password" required></div>
<button class="btn" style="width:100%">Sign in</button>
<p class="muted small" style="text-align:center;margin-top:12px"><a href="forgot-password.php">Forgot password?</a></p>
<p class="muted small" style="text-align:center;margin-top:14px">New on the team? <a href="../staff-signup.php">Join as staff</a> · Want to teach? <a href="../tutor-signup.php">Become a tutor</a> · <a href="./">Back</a></p>
<?php endif; ?></form></div></body></html>
