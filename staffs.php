<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Staff sign in | Empre Technologies'; $desc = 'Sign in to your Empre Technologies staff dashboard.'; $active = 'training.php';
include __DIR__ . '/inc/head.php';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><span class="cur">Staff</span></div><h1>Staff sign in</h1><p>For members of the Empre Technologies team.</p></div></section>
<section class="section"><div class="container"><div class="sd-card" style="max-width:520px;margin:0 auto;text-align:center"><div style="font-size:40px">🛠</div><h2>Empre team dashboard</h2><p class="muted">Billing, intake, moderation and administration. Use your staff email and password. Two-step sign-in (MFA) is available under Account security.</p>
  <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap"><a class="btn btn-primary" href="admin/login.php">Staff sign in</a><a class="btn btn-outline-dark" href="staff-signup.php">Join as staff</a></div><p class="muted small" style="margin-top:14px">New to the team? Join as staff, complete your profile, and an admin will approve your account to unlock your features.</p><p class="muted small" style="margin-top:6px">Tutor? <a href="tutor.php">Go to the tutor portal</a> · Partner? <a href="partner.php">Partner portal</a></p></div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
