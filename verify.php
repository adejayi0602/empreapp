<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Verify a certificate | Empre Technologies'; $desc = 'Check that an Empre Technologies certificate is genuine.'; $active = 'training.php';
$code = strtoupper(trim((string)($_GET['c'] ?? '')));
$en = preg_match('/^CERT-\d{4}-\d{4}$/', $code) ? q1("SELECT e.*, s.name, c.title FROM enrollments e JOIN students s ON s.id=e.student_id JOIN courses c ON c.id=e.course_id WHERE e.cert_no=?", [$code]) : null;
include __DIR__ . '/inc/head.php'; ?>
<section class="section"><div class="container"><div class="auth-card">
  <h1>Verify a certificate</h1>
  <form method="get" action="verify.php"><div class="field"><label for="c">Certificate number</label><input id="c" name="c" value="<?= e($code) ?>" placeholder="CERT-2027-0001" required></div><button class="btn btn-primary" style="width:100%;justify-content:center" type="submit">Check</button></form>
  <?php if ($code !== ''): if ($en): ?><div class="alert ok" style="margin-top:22px;text-align:left"><b>This certificate is genuine.</b><br><?= e($en['name']) ?> completed <b><?= e($en['title']) ?></b> at Empre Technologies Limited.<br>Issued <?= e(dt($en['cert_issued_at'], 'j F Y')) ?> · <?= e($en['cert_no']) ?></div>
  <?php else: ?><div class="alert fail" style="margin-top:22px;text-align:left">No certificate was found with that number. Check it and try again, or contact us.</div><?php endif; endif; ?>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php';
