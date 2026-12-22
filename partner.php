<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Partner portal | Empre Technologies Academy'; $desc = 'Sign in or sign up as an Empre Technologies Academy scholarship partner.'; $active = 'training.php';
if (partner_user() && !partner_viewas()) redirect('partner-dash.php');
$mode = (string)($_GET['mode'] ?? '') === 'signup' ? 'signup' : 'signin';
$error = ''; $errors = []; $email = ''; $done = null; $dupe = false;
$v = ['partner_type' => 'edu_program', 'name' => '', 'contact_name' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $do = post('do', 12);
    if ($do === 'cancel') { unset($_SESSION['pre']); redirect('partner.php'); }
    elseif ($do === 'code') {
        if (!login_pre('partners')) $error = 'Your sign-in timed out. Please start again.';
        elseif (login_mfa_locked('partners')) $error = 'Too many wrong codes. Please wait 10 minutes and try again.';
        elseif (!login_submit_code('partners', (string)($_POST['code'] ?? ''))) $error = 'That code is not correct. Check your authenticator app, or use a recovery code.';
    } elseif ($do === 'signup') {
        $mode = 'signup'; foreach ($v as $k => $_) $v[$k] = line(post($k, 150)); $pw = (string)($_POST['password'] ?? '');
        $key = 'psignup:' . client_ip();
        if (post('hp_extra_notes') !== '') $errors['form'] = 'We could not submit this form. Please refresh the page and try again.';
        elseif (throttled($key, 5, 3600)) $errors['form'] = 'Too many sign-ups from this connection. Please try again later.';
        elseif (!isset(PARTNER_TYPES[$v['partner_type']])) $errors['partner_type'] = 'Choose the type of partnership.';
        elseif (mb_strlen($v['name']) < 3) $errors['name'] = 'Enter the partner name (a person or an organisation). It becomes the name of your Fellowship.';
        elseif (mb_strlen($v['contact_name']) < 3 || !str_contains($v['contact_name'], ' ')) $errors['contact_name'] = 'Enter the full name of the contact person (first and last name).';
        elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
        elseif (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $v['phone'])) $errors['phone'] = 'Enter a valid phone number.';
        elseif (strlen($pw) < 10) $errors['password'] = 'Your password must be at least 10 characters.';
        elseif ($pw !== (string)($_POST['password2'] ?? '')) $errors['password'] = 'The two passwords do not match.';
        elseif (post('agree') !== '1') $errors['agree'] = 'Please confirm the declaration.';
        elseif (q1("SELECT 1 FROM partners WHERE lower(email)=lower(?)", [$v['email']])) $errors['email'] = 'That email already has a partner account. Please sign in.';
        else {
            throttle_hit($key);
            try { [$id, $why] = partner_register($v, $pw);
                if ($why === 'dupe') { $dupe = true; guard_note('partner-duplicate', 3, ''); }
                else $done = ['id' => $id, 'name' => $v['name']];
            } catch (Throwable $ex) { error_log('partner signup: ' . $ex->getMessage()); $errors['form'] = 'Something went wrong, so nothing was saved. Please try again in a moment.'; }
        }
    } else {
        $email = line(post('email', 150)); $pw = (string)($_POST['password'] ?? ''); $key = 'plogin:' . client_ip() . ':' . strtolower($email);
        if (throttled($key, 8, 900)) $error = 'Too many attempts. Please wait 15 minutes and try again.';
        else {
            $a = q1("SELECT * FROM partners WHERE lower(email)=lower(?)", [$email]);
            $hash = $a['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuF7wQXn0v3v0m3kE5m6bQ0y1rJzK3gS2';
            if ($a && password_verify($pw, $hash)) {
                if (in_array($a['status'], ['suspended', 'disengaged', 'terminated'], true)) $error = 'This partner account is ' . strtolower(PARTNER_STATUS[$a['status']]) . '. Please contact Empre Technologies if you have questions.';
                else login_pre_set('partners', $a);
            } else { throttle_hit($key); guard_note('partner-login-fail', 3, ''); $error = 'We could not sign you in. Check your email and password.'; }
        }
    }
    if (!$error && $mode === 'signin' && login_state('partners') === 'done') { $pid = (int)$_SESSION['pre']['id']; unset($_SESSION['pre']); partner_login($pid); redirect('partner-dash.php'); }
}
$state = $mode === 'signin' ? login_state('partners') : '';
include __DIR__ . '/inc/head.php';
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><span class="cur">Partner portal</span></div>
  <h1>Partner portal</h1><p>Fund, refer or equip scholars at Empre Technologies Academy, and watch the impact of your Fellowship.</p></div></section>
<section class="section"><div class="container enrol-wrap"><div class="form-card" style="max-width:640px;margin:0 auto">
<?php if ($done): ?>
  <h3>Registration received 🎉</h3><div class="alert ok"><b>Thank you, <?= e($done['name']) ?>.</b> Your partner account has been created and is <b>waiting for approval</b>. We have emailed you. You can sign in now to complete your profile and sign the Partner Agreement. The rest of the portal opens when we approve you.</div>
  <p><a class="btn btn-primary" href="partner.php">Sign in</a></p>
<?php elseif ($dupe): ?>
  <h3>We may already know you</h3><div class="alert warn">Our records suggest this person or organisation has already registered with us, so we could not create a second partner account. If you already registered, please <a href="partner.php"><b>sign in</b></a>. If you think this is a mistake, <a href="contact.php"><b>contact us</b></a> and we will help you.</div>
<?php else: ?>
  <nav class="pf-tabs" style="margin:0 0 18px"><a href="partner.php" class="<?= $mode === 'signin' ? 'on' : '' ?>">Sign in</a><a href="partner.php?mode=signup" class="<?= $mode === 'signup' ? 'on' : '' ?>">Create a partner account</a></nav>
  <?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?><div class="alert <?= $t === 'ok' ? 'ok' : 'fail' ?>"><?= e($m) ?></div><?php endforeach; unset($_SESSION['flash']); ?>
  <?php if ($error): ?><div class="alert fail"><?= e($error) ?></div><?php endif; ?>
  <?php if ($mode === 'signin'): ?>
    <?php if ($state === 'mfa'): ?>
    <h3>Two-step verification</h3>
    <form method="post" action="partner.php"><?= csrf_field() ?><input type="hidden" name="do" value="code">
      <div class="field"><label for="code">6-digit code from your authenticator app</label><input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus placeholder="123456"></div>
      <p class="help">Lost your phone? Enter one of your recovery codes instead (like <b>ab12-cd34</b>).</p>
      <button class="btn btn-primary" style="width:100%;justify-content:center" type="submit">Verify</button><button class="btn btn-outline-dark" style="width:100%;justify-content:center;margin-top:8px" name="do" value="cancel" formnovalidate>Cancel</button></form>
    <?php else: ?>
    <h3>Partner sign in</h3>
    <form method="post" action="partner.php"><?= csrf_field() ?>
      <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="email" required autofocus></div>
      <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
      <button class="btn btn-primary" style="width:100%;justify-content:center" type="submit">Sign in <?= svg_icon('arrow') ?></button></form>
    <p class="help">New partner? <a href="partner.php?mode=signup"><b>Create a partner account</b></a> · Not a partner? <a href="signin.php">Choose your path</a></p>
    <?php endif; ?>
  <?php else: ?>
    <h3>Create a partner account</h3><p>Tell us who you are. After you register, the Empre team reviews and approves your account. Until then you can complete your profile and sign the Partner Agreement.</p>
    <?php if (isset($errors['form'])): ?><div class="alert fail"><?= e($errors['form']) ?></div><?php endif; ?>
    <form method="post" action="partner.php?mode=signup" novalidate><?= csrf_field() ?><input type="hidden" name="do" value="signup">
      <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Leave this empty<input name="hp_extra_notes" tabindex="-1" autocomplete="off"></label></div>
      <div class="field"><label for="partner_type">Type of partnership</label><select id="partner_type" name="partner_type"><?php foreach (PARTNER_TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $v['partner_type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= $err('partner_type') ?></div>
      <div class="field"><label for="name">Partner name <small class="muted">(a person or an organisation, this becomes “<span id="fn">Your Name</span> Fellowship”)</small></label><input id="name" name="name" value="<?= e($v['name']) ?>" required oninput="document.getElementById('fn').textContent=this.value||'Your Name'"><?= $err('name') ?></div>
      <div class="field"><label for="contact_name">Contact person’s full name</label><input id="contact_name" name="contact_name" value="<?= e($v['contact_name']) ?>" autocomplete="name" required><?= $err('contact_name') ?></div>
      <div class="form-row"><div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($v['email']) ?>" autocomplete="email" required><?= $err('email') ?></div>
      <div class="field"><label for="phone">Phone / WhatsApp</label><input id="phone" name="phone" value="<?= e($v['phone']) ?>" autocomplete="tel" required><?= $err('phone') ?></div></div>
      <div class="form-row"><div class="field"><label for="password">Create a password</label><input id="password" name="password" type="password" minlength="10" autocomplete="new-password" required><small class="muted">At least 10 characters.</small></div>
      <div class="field"><label for="password2">Confirm password</label><input id="password2" name="password2" type="password" minlength="10" autocomplete="new-password" required></div></div><?= $err('password') ?>
      <label style="display:flex;gap:10px;align-items:flex-start;margin:10px 0"><input type="checkbox" name="agree" value="1" style="width:auto;margin-top:4px" <?= post('agree') === '1' ? 'checked' : '' ?>> <span>I confirm the details are true, and that I understand the account stays limited until Empre approves it. One person or organisation may hold only one partner account.</span></label><?= $err('agree') ?>
      <button class="btn btn-primary" type="submit">Create my partner account</button></form>
    <p class="help">Already registered? <a href="partner.php"><b>Sign in</b></a></p>
  <?php endif; ?>
<?php endif; ?>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
