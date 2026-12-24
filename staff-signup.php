<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Join as staff | Empre Technologies'; $desc = 'Join the Empre Technologies team and create your staff account.'; $active = 'training.php';
$jobTitles = array_values(array_diff(TITLES, ['Tutor', 'Moderator']));
$errors = []; $done = false; $v = ['name' => '', 'email' => '', 'phone' => '', 'title' => '', 'note' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = $k === 'note' ? trim(post($k, 500)) : line(post($k, 150));
    $v['email'] = strtolower($v['email']); $pw = (string)($_POST['password'] ?? '');
    if (!in_array($v['title'], $jobTitles, true)) $v['title'] = '';
    $key = 'ssignup:' . client_ip();
    if (post('hp_extra_notes') !== '') $errors['form'] = 'We could not submit this form. Please refresh the page and try again.';
    elseif (throttled($key, 5, 3600)) $errors['form'] = 'Too many sign-ups from this connection. Please try again later.';
    elseif (mb_strlen($v['name']) < 3 || !str_contains($v['name'], ' ')) $errors['name'] = 'Enter your full name (first and last).';
    elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    elseif (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $v['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    elseif (strlen($pw) < 10) $errors['password'] = 'Your password must be at least 10 characters.';
    elseif ($pw !== (string)($_POST['password2'] ?? '')) $errors['password'] = 'The two passwords do not match.';
    elseif (post('agree') !== '1') $errors['agree'] = 'Please confirm the declaration.';
    elseif (q1("SELECT 1 FROM admins WHERE lower(email)=?", [$v['email']])) $errors['email'] = 'That email already has an account. Try signing in, or use a different email.';
    else {
        throttle_hit($key);
        try {
            db()->beginTransaction();
            $id = run("INSERT INTO admins(name,email,password_hash,title,role,active,created_at,status,phone,signup_at,signup_note) VALUES(?,?,?,?,'staff',1,?,'active',?,?,?)",
                [$v['name'], $v['email'], password_hash($pw, PASSWORD_DEFAULT), $v['title'], now(), $v['phone'], now(), $v['note']]);
            run("INSERT OR IGNORE INTO tutor_profile(admin_id,phone,updated_at) VALUES(?,?,?)", [$id, $v['phone'], now()]);
            db()->commit();
            log_act('staff', (int)$id, 'Joined through the staff sign-up page · waiting for access');
            staff_notify_new((int)$id);
            $done = true;
        } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); $errors['form'] = 'Sorry, we could not create your account. Please try again.'; }
    }
}
include __DIR__ . '/inc/head.php';
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><a href="staffs.php">Staff</a><span>/</span><span class="cur">Join as staff</span></div>
  <h1>Join as staff</h1><p>For members of the Empre Technologies team.</p></div></section>
<section class="section"><div class="container enrol-wrap"><div class="form-card">
<?php if ($done): ?>
  <h3>Account created 🎉</h3><div class="alert ok"><b>Welcome, <?= e(explode(' ', $v['name'])[0]) ?>.</b> You can sign in now and complete your profile. Your account is <b>waiting for approval</b>: until the Empre team approves it, you can only see your own profile. We will email you at <b><?= e($v['email']) ?></b> when your features are unlocked.</div>
  <p><a class="btn btn-primary" href="admin/login.php">Sign in</a> <a class="btn btn-outline-dark" href="index.php">Back to the website</a></p>
<?php else: ?>
  <h3>Staff sign-up</h3><p>Create your staff account. You can sign in straight away and complete your profile. An admin then approves your account and gives you the access you need.</p>
  <div class="alert ok" style="margin:0 0 14px">🔐 <b>Two-step sign-in (MFA) matters.</b> After you first sign in, you have <?= MFA_GRACE_DAYS ?> days to switch it on under <b>Account security</b>. After that, MFA is required.</div>
  <?php if (isset($errors['form'])): ?><div class="alert fail"><?= e($errors['form']) ?></div><?php endif; ?>
  <form method="post" action="staff-signup.php" novalidate><?= csrf_field() ?>
    <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Leave this empty<input name="hp_extra_notes" tabindex="-1" autocomplete="off"></label></div>
    <div class="field"><label for="name">Full name</label><input id="name" name="name" value="<?= e($v['name']) ?>" autocomplete="name" required><?= $err('name') ?></div>
    <div class="form-row"><div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($v['email']) ?>" autocomplete="email" required><?= $err('email') ?></div>
    <div class="field"><label for="phone">Phone / WhatsApp number</label><input id="phone" name="phone" value="<?= e($v['phone']) ?>" autocomplete="tel" required><?= $err('phone') ?></div></div>
    <div class="field"><label for="title">Your job title <small class="muted">(optional)</small></label><select id="title" name="title"><option value="">Not sure yet</option><?php foreach ($jobTitles as $t): ?><option<?= $v['title'] === $t ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
    <div class="form-row"><div class="field"><label for="password">Create a password</label><input id="password" name="password" type="password" minlength="10" autocomplete="new-password" required><small class="muted">At least 10 characters.</small></div>
    <div class="field"><label for="password2">Confirm password</label><input id="password2" name="password2" type="password" minlength="10" autocomplete="new-password" required></div></div><?= $err('password') ?>
    <div class="field"><label for="note">What will you be doing at Empre? <small class="muted">(optional)</small></label><textarea id="note" name="note" maxlength="500" style="min-height:90px"><?= e($v['note']) ?></textarea></div>
    <label class="as-ready" style="display:flex;gap:10px;align-items:flex-start;margin:10px 0"><input type="checkbox" name="agree" value="1" style="width:auto;margin-top:4px" <?= post('agree') === '1' ? 'checked' : '' ?>> <span>I confirm that the details I have given are true, and I understand I can only see my own profile until the Empre team approves my account.</span></label><?= $err('agree') ?>
    <button class="btn btn-primary" type="submit">Create my staff account</button>
  </form>
  <p class="help">Already have an account? <a href="admin/login.php">Sign in here</a>.</p>
<?php endif; ?></div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
