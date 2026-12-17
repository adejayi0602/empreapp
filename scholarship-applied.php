<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Check your email | Empre Technologies Academy'; $desc = 'We have emailed your assessment link.'; $active = 'training.php';
$em = $_SESSION['sch_resent'] ?? null; if (!$em) redirect('scholarship-apply.php');
include __DIR__ . '/inc/head.php'; ?>
<section class="section wl-sec"><div class="container"><div class="wl-card">
  <div class="wl-badge">📬</div><h1>You have already applied</h1>
  <p class="wl-lead">We have emailed your private assessment link again to <b><?= e($em) ?></b>. Open it to continue where you stopped. Check your spam folder if you do not see it.</p>
  <p class="wl-note">Need help? <a href="scholarship-help.php">Contact support</a> or <a href="<?= e(sch_wa_help_link()) ?>">chat with us on WhatsApp</a>.</p>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
