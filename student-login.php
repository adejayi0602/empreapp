<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Student sign in | Empre Technologies'; $desc = 'Sign in to your Empre Technologies student dashboard.'; $active = 'training.php';
if (student_user()) redirect('student-dash.php');
$error = ''; $email = $_SESSION['welcome']['email'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = line(post('email', 150)); $pw = (string)($_POST['password'] ?? '');
    $key = 'slogin:' . client_ip() . ':' . strtolower($email);
    if (throttled($key, 8, 900)) $error = 'Too many attempts. Please wait 15 minutes and try again.';
    else {
        $a = q1("SELECT * FROM students WHERE lower(email)=lower(?) AND password_hash IS NOT NULL ORDER BY id DESC LIMIT 1", [$email]);
        $hash = $a['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuF7wQXn0v3v0m3kE5m6bQ0y1rJzK3gS2';
        if ($a && password_verify($pw, $hash) && $a['status'] !== 'Withdrawn') { student_login((int)$a['id']); redirect('student-dash.php'); }
        throttle_hit($key); $error = 'We could not sign you in. Check your email and password.';
    }
}
include __DIR__ . '/inc/head.php';
?>
<section class="section"><div class="container"><div class="auth-card">
  <div class="auth-ico"><?= svg_icon('grad') ?></div>
  <h1>Student sign in</h1><p>Sign in with the email and password you created when you applied.</p>
  <?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?><div class="alert <?= $t === 'ok' ? 'ok' : 'fail' ?>"><?= e($m) ?></div><?php endforeach; unset($_SESSION['flash']); ?>
  <?php if ($error): ?><div class="alert fail"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="student-login.php"><?= csrf_field() ?>
    <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="email" required autofocus></div>
    <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
    <button class="btn btn-primary" style="width:100%;justify-content:center" type="submit">Sign in <?= svg_icon('arrow') ?></button>
  </form>
  <p class="help">Forgotten your password? Email <a href="mailto:<?= e(setting('company_email')) ?>"><?= e(setting('company_email')) ?></a> with your Student ID and we will reset it.</p>
  <p class="help">New here? <a href="training.php">Apply for a scholarship course</a></p>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
