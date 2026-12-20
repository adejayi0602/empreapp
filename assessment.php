<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Scholarship Assessment | Empre Technologies Academy'; $desc = 'Your Empre scholarship assessment.'; $active = 'training.php';
$a = sch_by_key((string)($_GET['k'] ?? ''));
if (!$a) { http_response_code(404); include __DIR__ . '/inc/head.php'; ?>
<section class="section wl-sec"><div class="container"><div class="wl-card"><div class="wl-badge">🔒</div><h1>We could not find that link</h1><p class="wl-lead">The assessment link is private. Please open the link from your confirmation email, or apply again.</p>
<a class="btn btn-primary wl-go" href="scholarship-apply.php">Apply for the scholarship</a><p class="wl-note">Need help? <a href="scholarship-help.php">Contact support</a></p></div></div></section>
<?php include __DIR__ . '/inc/foot.php'; exit; }

$first = explode(' ', $a['name'])[0]; $mins = max(5, (int)sch('minutes'));
$att = sch_attempt((int)$a['id']);
if ($att && $att['status'] === 'In progress' && time() > strtotime($att['deadline'])) { sch_finish_attempt($a, $att, null); $a = sch_by_key($a['akey']); $att = sch_attempt((int)$a['id']); }
$isFetch = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 12);
    if ($act === 'start' && !$att && !in_array($a['status'], ['Enrolled'], true) && empty($a['exception'])) {
        if (post('ready') !== '1' || post('honest') !== '1') { flash('Please tick both boxes to confirm you are ready and that the work will be your own.', 'fail'); redirect('assessment.php?k=' . $a['akey']); }
        sch_start_attempt($a); redirect('assessment.php?k=' . $a['akey']);
    }
    if ($act === 'save' && $att && $att['status'] === 'In progress') {
        sch_note_leaves($att, (int)post('leaves', 4)); $ans = sch_save_answers($att, (array)($_POST['q'] ?? [])); run("UPDATE sch_attempts SET answers=? WHERE id=?", [json_encode($ans), $att['id']]);
        http_response_code(204); exit;
    }
    if ($act === 'submit' && $att && $att['status'] === 'In progress') { sch_note_leaves($att, (int)post('leaves', 4)); sch_finish_attempt($a, $att, (array)($_POST['q'] ?? [])); redirect('assessment.php?k=' . $a['akey']); }
    if ($act === 'feedback' && $att && $att['status'] === 'Submitted') {
        $ok = sch_save_feedback($a, (array)($_POST['fb'] ?? [])); flash($ok ? 'Thank you! Your feedback helps us improve.' : 'Please answer at least one question, or skip this part.', $ok ? 'ok' : 'fail');
    }
    redirect('assessment.php?k=' . $a['akey']);
}
$course = q1("SELECT title FROM courses WHERE id=?", [$a['course_id']]);
include __DIR__ . '/inc/head.php';
?>
<section class="banner"><div class="container"><div class="crumbs"><a href="index.php">Home</a><span>/</span><a href="training.php">Training</a><span>/</span><span class="cur">Assessment</span></div>
<h1>Scholarship assessment</h1><p><?= e($a['name']) ?> · <?= e($a['code']) ?> · <?= e($course['title'] ?? '') ?></p></div></section>
<section class="section"><div class="container as-wrap">
<?php foreach (($_SESSION['flash'] ?? []) as $f) { echo '<div class="alert ' . ($f[0] === 'fail' ? 'fail' : 'ok') . '">' . e($f[1]) . '</div>'; } unset($_SESSION['flash']);

if (!empty($a['exception']) && $a['status'] !== 'Enrolled' && !$att): ?>
  <div class="form-card as-card"><h3>You do not need to take the assessment 🎉</h3><p>Our team has selected you directly. <?= $a['status'] === 'Invited' ? 'Please check your email (and spam folder) for your private enrolment link.' : 'We will email you your enrolment link shortly.' ?></p></div>
<?php elseif ($a['status'] === 'Enrolled'): ?>
  <div class="form-card as-card"><h3>You are already enrolled 🎓</h3><p>Sign in to your student portal to continue.</p><a class="btn btn-primary" href="student-login.php">Sign in</a></div>

<?php elseif ($att && $att['status'] === 'In progress'):
  $ids = json_decode($att['qids'], true) ?: []; $saved = json_decode($att['answers'], true) ?: [];
  $qs = []; foreach ($ids as $id) { $q = q1("SELECT * FROM sch_questions WHERE id=?", [$id]); if ($q) $qs[] = $q; }   // shown in the stored (random) order, not grouped by section
  $left = max(0, strtotime($att['deadline']) - time()); $n = 0; ?>
  <script>document.body.classList.add("as-live")</script>
  <div class="as-bar" id="asBar" data-left="<?= $left ?>"><div><b>⏱ <span id="asClock">--:--</span></b> <small>time left</small></div><div><span id="asDone">0</span> of <?= count($ids) ?> answered</div><div class="as-prog"><i id="asProg"></i></div></div>
  <form method="post" id="asForm" action="assessment.php?k=<?= e($a['akey']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><input type="hidden" name="leaves" id="asLeaves" value="<?= (int)($att['leaves'] ?? 0) ?>">
  <?php $perm = json_decode((string)($att['perm'] ?? ''), true) ?: []; foreach ($qs as $q): $n++; ?>
    <fieldset class="as-q"><legend><span><?= $n ?></span> <?= e($q['question']) ?></legend>
      <?php $ord = $perm[$q['id']] ?? 'ABCD'; foreach (str_split('ABCD') as $pos => $shown): $L = $ord[$pos]; ?>
      <label class="as-opt"><input type="radio" name="q[<?= $q['id'] ?>]" value="<?= $L ?>" <?= ($saved[$q['id']] ?? '') === $L ? 'checked' : '' ?>><b><?= $shown ?></b><span><?= e($q[strtolower($L)]) ?></span></label>
      <?php endforeach; ?></fieldset>
    <?php endforeach; ?>
    <div class="as-submit"><button class="btn btn-primary" type="submit" id="asSubmit">Submit my answers</button><p>You can only submit once. The test also submits itself when the time is up.</p></div>
  </form>
  <p class="as-help">Problem with your connection or the page? <a href="<?= e(sch_wa_help_link($a['code'])) ?>">WhatsApp us</a> or <a href="scholarship-help.php?c=<?= e($a['code']) ?>&e=<?= e(urlencode($a['email'])) ?>" target="_blank" rel="noopener">raise a support request</a>. Your answers save automatically.</p>
  <script>window.ASSESS={saveUrl:"assessment?k=<?= e($a['akey']) ?>",csrf:<?= json_encode(csrf_token()) ?>,total:<?= count($ids) ?>};</script><script src="assets/js/assessment.js?v=2" defer></script>

<?php elseif ($att && $att['status'] === 'Submitted'): $pct = rtrim(rtrim(number_format((float)$a['score'], 1), '0'), '.'); $st = $a['status']; ?>
  <div class="form-card as-card as-result">
    <div class="as-badge">📝</div><h3>Well done, <?= e($first) ?>! You have finished.</h3>
    <div class="as-score"><b><?= e($pct) ?>%</b><span><?= (int)$a['correct'] ?> of <?= (int)$a['total'] ?> correct</span></div>
    <?php if ($st === 'Invited'): ?><div class="alert ok"><b>Good news!</b> We have emailed you a private link to complete your enrolment. Check your inbox and spam folder.</div>
    <?php elseif ($st === 'Waitlisted'): ?><div class="alert warn">You are on our waitlist for this intake. We will contact you by email.</div>
    <?php else: ?><div class="alert warn"><b>Your application is under review.</b> Our team reviews scores in batches. If you are selected, we will email you a private link to enrol. Please keep an eye on your inbox and spam folder.</div><?php endif; ?>
    <p>Your score is saved. You do not need to take the assessment again.</p>
    <ol class="as-next"><li>We review applications in batches.</li><li>If selected, you receive an email with your enrolment link.</li><li>You enrol, sign in to your portal and pay the application fee there. Your portal then unlocks.</li></ol>
    <p class="as-help">Questions? <a href="<?= e(sch_wa_help_link($a['code'])) ?>">Chat with us on WhatsApp</a> or <a href="scholarship-help.php?c=<?= e($a['code']) ?>&e=<?= e(urlencode($a['email'])) ?>">send a support request</a>.</p>
  </div>
  <?php $gaveFb = (bool)q1("SELECT id FROM sch_feedback WHERE applicant_id=?", [$a['id']]); ?>
  <div class="form-card as-card as-fb">
  <?php if ($gaveFb): ?><h3>💛 Thank you for your feedback</h3><p>We read every response and use it to make the scholarship better.</p>
  <?php else: ?><h3>Tell us what you think</h3><p>Ten quick questions, all optional. They take about two minutes. Your answers do not change your score or your chance of being selected. They help us make the scholarship better and more welcoming.</p>
  <form method="post" action="assessment.php?k=<?= e($a['akey']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="feedback">
  <?php $n = 0; foreach (SCH_FB as $fk => [$fl, $ft, $fo]): $n++; ?>
    <fieldset class="as-q"><legend><span><?= $n ?></span> <?= e($fl) ?></legend>
    <?php if ($ft === 'single'): foreach ($fo as $o): ?><label class="as-opt"><input type="radio" name="fb[<?= $fk ?>]" value="<?= e($o) ?>"><span><?= e($o) ?></span></label><?php endforeach;
    elseif ($ft === 'multi'): foreach ($fo as $o): ?><label class="as-opt"><input type="checkbox" name="fb[<?= $fk ?>][]" value="<?= e($o) ?>"><span><?= e($o) ?></span></label><?php endforeach;
    elseif ($ft === 'scale' || $ft === 'nps'): $lo = $ft === 'nps' ? 0 : 1; $hi = $ft === 'nps' ? 10 : 5; ?><div class="fb-scale"><?php for ($i = $lo; $i <= $hi; $i++): ?><label><input type="radio" name="fb[<?= $fk ?>]" value="<?= $i ?>"><span><?= $i ?></span></label><?php endfor; ?></div><small class="muted"><?= e($fo[0]) ?> · <?= e($fo[1]) ?></small>
    <?php else: ?><textarea name="fb[<?= $fk ?>]" rows="3" maxlength="1000" style="width:100%" placeholder="Optional"></textarea><?php endif; ?></fieldset>
  <?php endforeach; ?>
  <div class="as-submit"><button class="btn btn-primary" type="submit">Send my feedback</button></div></form><?php endif; ?>
  </div>

<?php else: ?>
  <div class="form-card as-card">
    <h3>Hello <?= e($first) ?>, you are ready to begin</h3>
    <p>This short assessment checks basic verbal, quantitative, computer and maths skills. Do not worry: it is for beginners.</p>
    <ul class="as-rules"><li>⏱ <b><?= $mins ?> minutes</b> from the moment you press Start</li><li>✅ Multiple choice only: <b><?= (int)sch('per_section') * count(SCH_SECTIONS) ?> questions</b></li><li>1️⃣ <b>One attempt</b>. Your score shows as soon as you finish</li><li>💾 Answers save as you go, so you can continue if your browser closes. The clock keeps running.</li><li>💻 Use a laptop or computer with a steady internet connection</li></ul>
    <form method="post" action="assessment.php?k=<?= e($a['akey']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="start">
      <label class="as-ready"><input type="checkbox" name="ready" value="1"> I am ready and my internet connection is steady</label>
      <label class="as-ready"><input type="checkbox" name="honest" value="1"> I will do this assessment on my own, with no help from other people, websites or tools. I understand that leaving this page during the test is recorded for the reviewers.</label>
      <button class="btn btn-primary" type="submit">Start my assessment</button></form>
    <p class="as-help">Need extra time or a reasonable adjustment (for example because of a disability)? <a href="scholarship-help.php?c=<?= e($a['code']) ?>&e=<?= e(urlencode($a['email'])) ?>&kind=Accessibility%20or%20extra%20time%20request">Tell us before you start</a>. See the <a href="scholarship-terms.php" target="_blank" rel="noopener">scholarship terms</a>.</p>
    <p class="as-help">Having trouble? <a href="<?= e(sch_wa_help_link($a['code'])) ?>">WhatsApp us</a> or <a href="scholarship-help.php?c=<?= e($a['code']) ?>&e=<?= e(urlencode($a['email'])) ?>">send a support request</a>.</p>
  </div>
<?php endif; ?>
</div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
