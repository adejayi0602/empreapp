<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Welcome to Empre Academy | Empre Technologies'; $desc = 'Your student account has been created.'; $active = 'training.php';
$w = $_SESSION['welcome'] ?? null;
if (!$w) redirect(student_user() ? 'student-dash.php' : 'student-login.php');
$first = explode(' ', trim($w['name']))[0]; $fee = (float)$w['fee']; $direct = ($w['route'] ?? '') === 'direct';
include __DIR__ . '/inc/head.php';
?>
<section class="section wl-sec"><div class="container"><div class="wl-card">
  <div class="wl-conf" aria-hidden="true"><span>🎉</span><span>✨</span><span>🎓</span><span>🚀</span><span>🎊</span></div>
  <div class="wl-badge">🎓</div>
  <h1>Welcome to Empre Academy, <?= e($first) ?>! 🎉</h1>
  <p class="wl-lead">Your student account has been created. You are one step away from your dashboard.</p>
  <div class="wl-id"><div><small>Your Student ID</small><b><?= e($w['code']) ?></b></div><div><small>Course applied for</small><b><?= e($w['course']) ?></b></div></div>
  <ol class="wl-steps">
    <li><span>1</span><div><b>Sign in</b><p>Use the email <b><?= e($w['email']) ?></b> and the password you just created.</p></div></li>
    <li><span>2</span><div><b><?= $fee > 0 ? ($direct ? 'Pay the course fee' : 'Pay the application fee') : 'Wait for confirmation' ?></b><p><?= $fee > 0 ? ($direct ? 'The course fee is <b>' . e(money($fee)) . '</b>. You can pay in instalments: pay at least <b>' . e(money($fee * max(1, min(100, (int)lcfg('direct_min_pct'))) / 100)) . '</b> to unlock your classes, then the rest as you go. Pay' : 'Pay <b>' . e(money($fee)) . '</b>') . ' by bank transfer. The account details are on your dashboard. Then tap “I have paid” on your dashboard. You can also send your proof on WhatsApp for faster approval.' : 'Our team will unlock your dashboard shortly.' ?></p></div></li>
    <li><span>3</span><div><b>Start learning 🚀</b><p>Once we confirm your payment, your classes, assignments and the Empre Acad Community unlock.</p></div></li>
  </ol>
  <?php $grp = sch_group_url(); if ($grp !== '' && !$direct): ?><div class="wl-id" style="margin:18px 0"><div style="flex:1"><small>Updates and announcements</small><b>Join the Empre scholars WhatsApp group</b></div><a class="btn btn-dark" target="_blank" rel="noopener" href="<?= e($grp) ?>">Join the group</a></div><?php endif; ?>
  <a class="btn btn-primary wl-go" href="student-login.php">Proceed to sign in <?= svg_icon('arrow') ?></a>
  <p class="wl-note">We have also emailed these details to you. Check your spam folder if you do not see it.</p>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
