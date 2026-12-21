<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Become a tutor | Empre Technologies Academy'; $desc = 'Apply to teach at Empre Technologies Academy.'; $active = 'training.php';
$courses = q("SELECT id,title FROM courses WHERE active=1 ORDER BY sort,title");
$errors = []; $done = false; $v = ['name' => '', 'email' => '', 'phone' => '', 'note' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = $k === 'note' ? trim(post($k, 500)) : line(post($k, 150));
    $v['email'] = strtolower($v['email']); $pw = (string)($_POST['password'] ?? ''); $picked = array_values(array_unique(array_map('intval', (array)($_POST['courses'] ?? []))));
    $valid = array_map('intval', array_column($courses, 'id')); $picked = array_values(array_intersect($picked, $valid));
    $key = 'tsignup:' . client_ip();
    if (post('hp_extra_notes') !== '') $errors['form'] = 'We could not submit this form. Please refresh the page and try again.';
    elseif (throttled($key, 5, 3600)) $errors['form'] = 'Too many applications from this connection. Please try again later.';
    elseif (mb_strlen($v['name']) < 3 || !str_contains($v['name'], ' ')) $errors['name'] = 'Enter your full name (first and last).';
    elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    elseif (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $v['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    elseif (!$picked) $errors['courses'] = 'Choose at least one course you want to teach.';
    elseif (strlen($pw) < 10) $errors['password'] = 'Your password must be at least 10 characters.';
    elseif ($pw !== (string)($_POST['password2'] ?? '')) $errors['password'] = 'The two passwords do not match.';
    elseif (post('agree') !== '1') $errors['agree'] = 'Please confirm the declaration.';
    elseif (q1("SELECT 1 FROM admins WHERE lower(email)=?", [$v['email']])) $errors['email'] = 'That email already has an account. Try signing in, or use a different email.';
    else {
        throttle_hit($key);
        try {
            db()->beginTransaction();
            $id = run("INSERT INTO admins(name,email,password_hash,title,role,active,created_at,status,phone,signup_at,signup_note) VALUES(?,?,?,?,'tutor',0,?,'pending',?,?,?)",
                [$v['name'], $v['email'], password_hash($pw, PASSWORD_DEFAULT), 'Tutor', now(), $v['phone'], now(), $v['note']]);
            foreach ($picked as $cid) run("INSERT OR IGNORE INTO tutor_courses(admin_id,course_id) VALUES(?,?)", [$id, $cid]);
            run("INSERT OR IGNORE INTO tutor_profile(admin_id,phone,updated_at) VALUES(?,?,?)", [$id, $v['phone'], now()]);
            db()->commit();
            log_act('staff', (int)$id, 'Tutor application received');
            tutor_notify_new((int)$id);
            send_mail($v['email'], 'We received your Empre tutor application', "Hello {$v['name']},\n\nThank you for applying to teach at Empre Technologies Academy. Your account is waiting for approval. You will receive an email as soon as it is approved, and you can sign in after that.\n\nPlease note: two-step sign-in (MFA) is important for tutor accounts. You will be asked to switch it on, and it becomes required " . MFA_GRACE_DAYS . " days after your first sign-in.\n\nThe Empre team");
            $done = true;
        } catch (Throwable $ex) {
            if (db()->inTransaction()) db()->rollBack();
            error_log('tutor signup failed: ' . $ex->getMessage()); $errors['form'] = 'Something went wrong, so nothing was saved. Please try again in a moment.';
        }
    }
}
include __DIR__ . '/inc/head.php';
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><span class="cur">Become a tutor</span></div>
  <h1>Become a tutor</h1><p>Share your skills with the next generation of Nigerian tech talent at Empre Technologies Academy.</p></div></section>
<section class="section"><div class="container enrol-wrap"><div class="form-card">
<?php if ($done): ?>
  <h3>Application received 🎉</h3><div class="alert ok"><b>Thank you, <?= e(explode(' ', $v['name'])[0]) ?>.</b> Your tutor account has been created and is <b>waiting for approval</b>. You cannot sign in until the Empre team approves it. We will email you at <b><?= e($v['email']) ?></b> as soon as that happens.</div>
  <p><a class="btn btn-primary" href="index.php">Back to the website</a></p>
<?php else: ?>
  <h3>Tutor sign-up</h3><p>Create your tutor account and choose the course or courses you want to teach. After you sign up, our team reviews and approves your account. Once approved, you can sign in, complete your profile and start teaching.</p>
  <div class="alert ok" style="margin:0 0 14px">🔐 <b>Two-step sign-in (MFA) matters.</b> It protects your students' data and your account. After you first sign in, you have <?= MFA_GRACE_DAYS ?> days to switch it on under <b>Account security</b>. After that, MFA is required before you can continue.</div>
  <?php if (isset($errors['form'])): ?><div class="alert fail"><?= e($errors['form']) ?></div><?php endif; ?>
  <form method="post" action="tutor-signup.php" novalidate><?= csrf_field() ?>
    <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Leave this empty<input name="hp_extra_notes" tabindex="-1" autocomplete="off"></label></div>
    <div class="field"><label for="name">Full name</label><input id="name" name="name" value="<?= e($v['name']) ?>" autocomplete="name" required><?= $err('name') ?></div>
    <div class="form-row"><div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($v['email']) ?>" autocomplete="email" required><?= $err('email') ?></div>
    <div class="field"><label for="phone">Phone / WhatsApp number</label><input id="phone" name="phone" value="<?= e($v['phone']) ?>" autocomplete="tel" required><?= $err('phone') ?></div></div>
    <div class="field"><label>Course(s) you want to teach</label>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:8px;margin-top:6px"><?php foreach ($courses as $c): ?>
        <label style="display:flex;gap:8px;align-items:center;font-weight:600"><input type="checkbox" name="courses[]" value="<?= (int)$c['id'] ?>" style="width:auto" <?= in_array((int)$c['id'], array_map('intval', (array)($_POST['courses'] ?? [])), true) ? 'checked' : '' ?>> <?= e($c['title']) ?></label><?php endforeach; ?></div><?= $err('courses') ?></div>
    <div class="form-row"><div class="field"><label for="password">Create a password</label><input id="password" name="password" type="password" minlength="10" autocomplete="new-password" required><small class="muted">At least 10 characters.</small></div>
    <div class="field"><label for="password2">Confirm password</label><input id="password2" name="password2" type="password" minlength="10" autocomplete="new-password" required></div></div><?= $err('password') ?>
    <div class="field"><label for="note">Tell us briefly about your experience <small class="muted">(optional)</small></label><textarea id="note" name="note" maxlength="500" style="min-height:90px"><?= e($v['note']) ?></textarea></div>
    <label class="as-ready" style="display:flex;gap:10px;align-items:flex-start;margin:10px 0"><input type="checkbox" name="agree" value="1" style="width:auto;margin-top:4px" <?= post('agree') === '1' ? 'checked' : '' ?>> <span>I confirm that the details I have given are true, and I understand my account stays inactive until the Empre team approves it.</span></label><?= $err('agree') ?>
    <button class="btn btn-primary" type="submit">Create my tutor account</button>
  </form>
  <p class="help">Already approved? <a href="admin/login.php">Sign in here</a>.</p>
<?php endif; ?></div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
