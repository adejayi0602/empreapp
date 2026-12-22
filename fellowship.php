<?php
require __DIR__ . '/lib/bootstrap.php';
$p = partner_for_link((string)($_GET['p'] ?? ''));
if (!$p) { http_response_code(404); require __DIR__ . '/404.php'; exit; }
setcookie('emp_fellow', $p['slug'], ['expires' => time() + 30 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
$title = $p['fellowship_name'] . ' | Empre Technologies Academy'; $desc = 'Apply for the fully funded Empre Technologies Academy scholarship through ' . $p['fellowship_name'] . '.'; $active = 'training.php';
$head_base = true; $pf = partner_profile((int)$p['id']); $win = sch_window(); $open = in_array($win['state'], ['open', 'late'], true);
include __DIR__ . '/inc/head.php';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><a href="training.php">Training</a><span>/</span><span class="cur">Fellowship</span></div>
  <h1><?= e($p['fellowship_name']) ?></h1><p>In partnership with Empre Technologies Academy. Fully funded tech training, with live online classes and a certificate.</p></div></section>
<section class="section"><div class="container" style="max-width:820px">
  <div class="sd-card"><h2>You are invited to apply</h2>
    <p><b><?= e($p['name']) ?></b> is funding and supporting scholars at Empre Technologies Academy.<?= $pf['bio'] ? ' ' . e($pf['bio']) : '' ?></p>
    <p>Tuition is waived for every scholar. You apply online, take a short assessment, and if you are selected you are enrolled on the learning portal. Applying through this page registers you under <b><?= e($p['fellowship_name']) ?></b>. Preference for applicants from a partner does not guarantee admission.</p>
    <?php if ($open): ?><p style="margin-top:18px"><a class="btn btn-primary" href="scholarship-apply.php?fellow=<?= e($p['slug']) ?>">Apply through <?= e($p['fellowship_name']) ?> <?= svg_icon('arrow') ?></a></p>
    <?php else: ?><div class="alert warn"><?= e($win['msg']) ?></div><?php endif; ?>
    <p class="muted small" style="margin-top:14px">Already registered? <a href="student-login.php">Sign in</a>. Need help? <a href="scholarship-help.php">Contact scholarship support</a>.</p></div>
</div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
