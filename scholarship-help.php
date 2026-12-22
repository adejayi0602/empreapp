<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Scholarship Support | Empre Technologies Academy'; $desc = 'Get help with your scholarship application, assessment or enrolment link.'; $active = 'training.php';
$kinds = ['Assessment problem (retake request)', 'I need a new enrolment link', 'Accessibility or extra time request', 'Technical problem', 'Payment or portal question', 'Re-enrolment request', 'Something else'];
$v = ['name' => '', 'email' => trim((string)($_GET['e'] ?? '')), 'phone' => '', 'code' => strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string)($_GET['c'] ?? ''))), 'kind' => (string)($_GET['kind'] ?? ''), 'message' => ''];
$errors = []; $done = null; $re = $_SESSION['reenrol'] ?? null;
if ($re && $v['kind'] === 'Re-enrolment request' && $_SERVER['REQUEST_METHOD'] !== 'POST') { $v['name'] = $re['name']; $v['email'] = $re['email']; $v['phone'] = $re['phone']; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (['name', 'email', 'phone', 'code', 'kind'] as $k) $v[$k] = line(post($k, 120));
    $v['message'] = trim(post('message', 1500)); $v['code'] = strtoupper($v['code']);
    if (post('hp_extra_notes') !== '') $errors['form'] = 'We could not send this. Please refresh the page and try again.';
    if (throttled('sch_help:' . client_ip(), 6, 3600)) $errors['form'] = 'Too many requests from this connection. Please try again later or use WhatsApp.';
    if (mb_strlen($v['name']) < 3) $errors['name'] = 'Please enter your name.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $v['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    if (!in_array($v['kind'], $kinds, true)) $errors['kind'] = 'Please choose what you need help with.';
    if (mb_strlen($v['message']) < 10) $errors['message'] = 'Please tell us what happened (at least a sentence).';
    if (!$errors) { try {
        throttle_hit('sch_help:' . client_ip());
        $ap = $v['code'] !== '' ? q1("SELECT id,email FROM sch_applicants WHERE code=?", [$v['code']]) : q1("SELECT id FROM sch_applicants WHERE lower(email)=lower(?) ORDER BY id DESC LIMIT 1", [$v['email']]);
        $code = sch_ticket_create(['applicant_id' => $ap['id'] ?? (($v['kind'] === 'Re-enrolment request' && $re) ? (int)$re['ref'] : 0), 'name' => $v['name'], 'email' => $v['email'], 'phone' => $v['phone'], 'kind' => $v['kind'], 'message' => $v['message'], 'app_code' => $v['code']]);
        $done = ['code' => $code, 'email' => $v['email']];
        sch_mail($v['email'], "We received your request ($code)", 'We have your request', "Thank you for contacting Empre Academy. Your reference is $code.\n\nOur support team will reply as soon as someone is online. For a faster response, you can also message us on WhatsApp and quote your reference.", '', '', 'info', 'Support');
    } catch (Throwable $ex) { error_log('help ticket failed: ' . $ex->getMessage()); $errors['form'] = 'Something went wrong, so nothing was sent. Please use the WhatsApp button instead.'; } }
}
include __DIR__ . '/inc/head.php';
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><a href="training.php">Training</a><span>/</span><span class="cur">Support</span></div>
<h1>Scholarship support</h1><p>Lost your link, had a problem during the assessment, or have a question? We will help.</p></div></section>
<section class="section"><div class="container enrol-wrap"><div class="form-card">
<?php if ($done): ?>
  <h3>Request received ✅</h3><p>Your reference is <b><?= e($done['code']) ?></b>. We sent a copy to <b><?= e($done['email']) ?></b>. Our team replies as soon as someone is online.</p>
  <p><a class="btn btn-wa" href="<?= e(sch_wa_help_link($done['code'])) ?>">Chat with us on WhatsApp</a></p>
<?php else: ?>
  <h3>How can we help?</h3>
  <p>For a quick answer, <a href="<?= e(sch_wa_help_link($v['code'])) ?>" style="color:var(--brand);font-weight:700">chat with us on WhatsApp</a>. Or send a request below and our support team will reply by email.</p>
  <?php if (isset($errors['form'])): ?><div class="alert fail"><?= e($errors['form']) ?></div><?php endif; ?>
  <form method="post" novalidate><?= csrf_field() ?>
    <div class="field"><label for="kind">What do you need?</label><select id="kind" name="kind"><option value="">Select</option><?php foreach ($kinds as $k): ?><option <?= $v['kind'] === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select><?= $err('kind') ?></div>
    <div class="form-row"><div class="field"><label for="name">Your name</label><input id="name" name="name" value="<?= e($v['name']) ?>" required><?= $err('name') ?></div>
    <div class="field"><label for="phone">Phone / WhatsApp</label><input id="phone" name="phone" type="tel" value="<?= e($v['phone']) ?>" required><?= $err('phone') ?></div></div>
    <div class="form-row"><div class="field"><label for="email">Email you applied with</label><input id="email" name="email" type="email" value="<?= e($v['email']) ?>" required><?= $err('email') ?></div>
    <div class="field"><label for="code">Application number (optional)</label><input id="code" name="code" value="<?= e($v['code']) ?>" placeholder="APL-2026-0001"></div></div>
    <div class="field"><label for="message">What happened?</label><textarea id="message" name="message" rows="5" placeholder="Example: my internet went off at question 12 and the test closed." required><?= e($v['message']) ?></textarea><?= $err('message') ?></div>
    <div class="hp" aria-hidden="true"><label>Leave empty <input type="text" name="hp_extra_notes" tabindex="-1" autocomplete="off"></label></div>
    <button class="btn btn-primary" type="submit">Send request</button>
  </form>
<?php endif; ?>
</div></div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
