<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'My dashboard | Empre Technologies'; $desc = 'Your student dashboard.'; $active = 'training.php';
$s = require_student();
$ens = student_enrollments((int)$s['id']);
$en = pick_enrollment($s, $ens);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $en && (int)$en['student_id'] === (int)$s['id']) {
    csrf_check(); $a = post('action', 20); $back = 'student-dash.php?e=' . (int)$en['id'];
    if ($a === 'pay' && ($en['status'] === 'Pending' || (($en['route'] ?? '') === 'direct' && in_array($en['status'], ['Active', 'Completed'], true)))) {
        $inv = q1("SELECT * FROM invoices WHERE enrollment_id=? AND student_id=? AND kind='application_fee' AND status<>'Cancelled'", [$en['id'], $s['id']]);
        $ref = $s['student_code']; $paid = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('paid_on', 10)) ? post('paid_on', 10) : date('Y-m-d');
        $dirp = ($en['route'] ?? '') === 'direct'; $stp = $inv ? invoice_state($inv) : null;
        $amt = $inv ? ($dirp ? round((float)str_replace(',', '', post('amount', 14)), 2) : $stp['balance']) : 0;
        if (!$inv) $errors['pay'] = 'No payment is due for this course.';
        elseif ($dirp && $stp['balance'] <= 0.004) $errors['pay'] = 'This course is fully paid. Thank you.';
        elseif ($dirp && ($amt <= 0 || $amt > $stp['balance'] + 0.004)) $errors['pay'] = 'Enter an amount between ' . money(1) . ' and your balance of ' . money($stp['balance']) . '.';
        elseif ($dirp && $en['status'] === 'Pending' && $stp['paid'] + $amt + 0.004 < direct_min_amount($inv)) $errors['pay'] = 'Your first payment must be at least ' . money(max(1, direct_min_amount($inv) - $stp['paid'])) . ' to unlock your classes.';
        elseif ((int)qv("SELECT COUNT(*) FROM payments WHERE invoice_id=? AND status='Pending' AND by_student=1", [$inv['id']])) $errors['pay'] = 'You have already submitted a payment. Our team is checking it.';
        elseif (throttled('pay:' . $s['id'], 5, 86400)) $errors['pay'] = 'Too many submissions today. Please contact us if you need help.';
        else {
            [$file, $fname, $ferr] = store_upload($_FILES['proof'] ?? null, ['pdf', 'png', 'jpg', 'jpeg']);
            if ($ferr && $ferr !== 'nofile') $errors['pay'] = $ferr;
            else {
                throttle_hit('pay:' . $s['id']);
                $bal = $amt;
                run("INSERT INTO payments(student_id,invoice_id,amount,method,reference,paid_on,status,note,created_at,proof,proof_name,by_student) VALUES(?,?,?,?,?,?,?,?,?,?,?,1)",
                    [$s['id'], $inv['id'], $bal, 'Bank transfer', $ref, $paid, 'Pending', 'Submitted by the student from the dashboard', now(), $file, $fname]);
                log_act('student', (int)$s['id'], 'Student says they have paid (date ' . $paid . ')');
                foreach (billing_staff_emails() as $to) send_mail($to, '💳 Payment submitted ' . $s['student_code'], "{$s['name']} ({$s['student_code']}) says they have paid " . money($bal) . ".\nReference: $ref\n\nOpen Admin > Students > {$s['student_code']} to check your bank account and confirm the payment. Confirming it unlocks the student's dashboard.", $s['email']);
                flash('Thank you. We have been notified and will confirm your payment shortly. For faster approval, tap “Share on WhatsApp” below and send your proof.'); redirect($back);
            }
        }
    }
    if ($a === 'feedback' && in_array($en['status'], ['Active', 'Completed'], true)) {
        $rating = (int)post('rating', 1); $body = trim(post('body', 1000));
        if ($rating < 1 || $rating > 5) $errors['fb'] = 'Please choose a rating from 1 to 5.';
        elseif (mb_strlen($body) < 5) $errors['fb'] = 'Please write a short comment.';
        elseif (throttled('fb:' . $s['id'], 6, 86400)) $errors['fb'] = 'You have sent several comments today. Please try again tomorrow.';
        else { throttle_hit('fb:' . $s['id']); run("INSERT INTO feedback(enrollment_id,kind,rating,body,created_at) VALUES(?,?,?,?,?)", [$en['id'], 'student', $rating, $body, now()]); flash('Thank you for your feedback.'); redirect($back); }
    }
}

include __DIR__ . '/inc/head.php';
student_bar($s, 'student-dash.php');
echo '<section class="section sd"><div class="container">';
foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="alert ' . ($t === 'ok' ? 'ok' : 'fail') . '">' . e($m) . '</div>';
unset($_SESSION['flash']);
echo face_card_html();
if (!$en): ?>
  <div class="sd-card"><h2>You have not applied for a course yet</h2><p>Choose a scholarship course to begin.</p><a class="btn btn-primary" href="training.php">Browse courses</a></div>
<?php else:
  student_switcher($ens, $en, 'student-dash.php');
  if ($en['status'] === 'Pending'):
    $inv = q1("SELECT * FROM invoices WHERE enrollment_id=? AND kind='application_fee' AND status<>'Cancelled'", [$en['id']]);
    $st = $inv ? invoice_state($inv) : null;
    $subs = q("SELECT * FROM payments WHERE invoice_id=? AND by_student=1 ORDER BY id DESC", [$inv['id'] ?? 0]);
    $awaiting = (bool)array_filter($subs, fn($p) => $p['status'] === 'Pending');
    $lastPaid = $subs ? $subs[0]['paid_on'] : '';
    $dir = ($en['route'] ?? '') === 'direct'; $feeWord = $dir ? 'course fee' : 'application fee';
    $waMsg = "Hello Empre Technologies, I am {$s['name']} ({$s['student_code']}). " . ($inv ? 'I have paid the ' . $feeWord . ' of ' . money($inv['amount']) . ' for ' . $en['ctitle'] . ($lastPaid ? ' on ' . date('j M Y', strtotime($lastPaid)) : '') . '. Please confirm my payment.' : 'Please approve my application for ' . $en['ctitle'] . '.');
    $waUrl = wa_link($waMsg);
?>
  <div class="sd-lock"><b>Your <?= e($en['ctitle']) ?> dashboard is locked.</b> <?= $inv ? 'Pay the ' . $feeWord . ' and our team will confirm it to unlock your classes, assignments, community and certificate.' : 'Our team will review and approve your application to unlock your classes, assignments, community and certificate.' ?> Your profile is open now.</div>
  <div class="sd-grid">
    <?php if ($inv): ?><div class="sd-card">
      <h2><?= $dir ? 'Course fee' : 'Application fee' ?></h2>
      <p class="sd-big"><?= $inv ? e(money($inv['amount'])) : '—' ?></p>
      <p class="muted"><?= e($dir ? 'Pay the course fee by bank transfer, then tell us below that you have paid. Your classes unlock once our team confirms the payment.' : lcfg('pay_note')) ?></p>
      <dl class="sd-kv">
        <dt>Bank</dt><dd><?= e(setting('bank_name') ?: 'To be announced, please contact us') ?></dd>
        <dt>Account name</dt><dd><?= e(setting('account_name')) ?></dd>
        <dt>Account number</dt><dd><b><?= e(setting('account_number') ?: '—') ?></b></dd>
        <dt>Payment reference</dt><dd><b><?= e($s['student_code']) ?></b> <span class="muted">(use your Student ID)</span></dd>
        <?php if ($dir && $st): ?><dt>Paid so far</dt><dd><?= e(money($st['paid'])) ?></dd><dt>Balance</dt><dd><b><?= e(money($st['balance'])) ?></b></dd><dt>Pay at least</dt><dd><b><?= e(money(max(1, direct_min_amount($inv) - $st['paid']))) ?></b> <span class="muted">to unlock your classes. You can pay the rest in instalments.</span></dd><?php endif; ?>
      </dl>
    </div><?php else: ?><div class="sd-card"><h2>⏳ Awaiting approval</h2><p>No payment is due for this course. An Empre administrator will approve your application and unlock your dashboard shortly.</p><?php if ($waUrl): ?><p><a class="btn btn-wa" href="<?= e($waUrl) ?>" target="_blank" rel="noopener">💬 Message us on WhatsApp</a></p><?php endif; ?></div><?php endif; ?>
    <?php if ($inv): ?><div class="sd-card">
      <h2>I have paid</h2>
      <?php if (isset($errors['pay'])): ?><div class="alert fail"><?= e($errors['pay']) ?></div><?php endif; ?>
      <?php if ($awaiting): ?><div class="alert ok">Your payment has been submitted and is waiting for confirmation. This page unlocks as soon as our team confirms it.</div><?php endif; ?>
      <?php if ($inv && !$awaiting): ?>
      <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="e" value="<?= (int)$en['id'] ?>">
        <?php if ($dir && $st): ?><div class="field"><label for="amount">Amount you paid (<?= e(setting('currency')) ?>)</label><input id="amount" name="amount" inputmode="decimal" value="<?= e((string)round(max(1, direct_min_amount($inv) - $st['paid']), 2)) ?>" required><span class="count">Balance <?= e(money($st['balance'])) ?>. You can pay part now and the rest later.</span></div><?php endif; ?>
        <div class="field"><label for="paid_on">Date you made the payment</label><input id="paid_on" name="paid_on" type="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
        <div class="field"><label for="proof">Proof of payment (optional)</label><input id="proof" name="proof" type="file" accept=".pdf,.png,.jpg,.jpeg"><span class="count">PDF, PNG or JPG, up to <?= e(upload_limit_label()) ?></span></div>
        <button class="btn btn-primary" type="submit">✅ I have made the payment</button>
      </form><?php endif; ?>
      <?php if ($subs): ?><h4 style="margin-top:20px">Your submissions</h4><?php foreach ($subs as $p): ?><div class="sd-row"><span><b>Paid on <?= e(dt($p['paid_on'])) ?></b><br><small class="muted">Reported <?= e(dt($p['created_at'], 'd M Y, H:i')) ?></small></span><span class="sd-pill <?= $p['status'] === 'Rejected' ? 'bad' : 'warn' ?>"><?= e($p['status'] === 'Pending' ? 'Waiting for confirmation' : $p['status']) ?></span></div><?php endforeach; endif; ?>
      <?php if ($waUrl): ?><div class="sd-wa"><b>⚡ Faster approval:</b> after paying, send your proof of payment to us on WhatsApp.<br><a class="btn btn-wa" href="<?= e($waUrl) ?>" target="_blank" rel="noopener">💬 Share on WhatsApp</a></div><?php endif; ?>
    </div><?php endif; ?>
  </div>
<?php else:
  $pr = learn_progress($en); [$mNow, $mAll] = month_of($en);
  $sched = q("SELECT * FROM schedule WHERE course_id=? AND starts_at>=? ORDER BY starts_at LIMIT 8", [$en['course_id'], date('Y-m-d H:i', strtotime('-3 hours'))]);
  $past = q("SELECT * FROM schedule WHERE course_id=? AND recording<>'' AND starts_at<? ORDER BY starts_at DESC LIMIT 6", [$en['course_id'], date('Y-m-d H:i')]);
  $links = q("SELECT * FROM course_links WHERE course_id=? ORDER BY id DESC", [$en['course_id']]);
  $todo = array_filter($pr['items'], fn($r) => !$r['submitted'] || ($r['sub'] && $r['sub']['status'] === 'Resubmit'));
  $fbs = q("SELECT f.*, a.name aname FROM feedback f LEFT JOIN admins a ON a.id=f.admin_id WHERE f.enrollment_id=? AND f.kind='tutor' ORDER BY f.id DESC LIMIT 4", [$en['id']]);
  $second = second_course_state($s); $mine = q("SELECT * FROM feedback WHERE enrollment_id=? AND kind='student' ORDER BY id DESC LIMIT 1", [$en['id']]);
?>
  <div class="sd-card sd-hero">
    <div class="sd-hero-top"><div><span class="sd-kicker"><?= e($en['cohort'] ?: lcfg('cohort_label')) ?> · Course track</span><h2><?= e($en['ctitle']) ?></h2>
      <p class="muted">Tutor: <b><?= e($en['tname'] ?: 'To be assigned') ?></b> · Started <?= e(dt($en['started_at'])) ?> · Ends <?= e(dt($en['ends_at'])) ?></p></div>
      <?php if ($en['status'] === 'Completed'): ?><span class="sd-pill ok">Completed</span><?php else: ?><span class="sd-pill">Month <?= $mNow ?> of <?= $mAll ?></span><?php endif; ?></div>
    <div class="sd-prog"><div class="sd-prog-h"><b>Learning progress</b><b><?= $pr['progress'] ?>%</b></div><div class="sd-bar" role="progressbar" aria-valuenow="<?= $pr['progress'] ?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?= $pr['progress'] ?>%"></i></div></div>
    <div class="sd-stats">
      <div><b><?= $pr['submitted'] ?> / <?= $pr['total'] ?></b><span>Work completed</span></div>
      <div><b><?= $pr['avg'] !== null ? $pr['avg'] . '%' : '—' ?></b><span>Average score</span></div>
      <div><b><?= $pr['cap'] ? ($pr['cap_passed'] ? 'Passed' : ($pr['cap_submitted'] ? 'Submitted' : 'Not submitted')) : 'Not posted' ?></b><span>Capstone project</span></div>
      <div><b><?= $en['cert_no'] ? 'Ready' : 'Locked' ?></b><span>Certificate</span></div>
    </div>
    <?php if ($en['cert_no']): ?><p><a class="btn btn-primary" href="student-cert.php?e=<?= (int)$en['id'] ?>" target="_blank">Download my certificate</a> <small class="muted">Certificate no. <?= e($en['cert_no']) ?></small></p>
    <?php else: ?><p class="muted small">The certificate unlocks when every required assignment and your capstone project have been graded and passed (pass mark <?= (int)$pr['pass_mark'] ?>%).</p><?php endif; ?>
  </div>

  <?php if (($en['route'] ?? '') === 'direct' && ($inv2 = q1("SELECT * FROM invoices WHERE enrollment_id=? AND kind='application_fee' AND status<>'Cancelled'", [$en['id']]))):
    $st2 = invoice_state($inv2); $subs2 = q("SELECT * FROM payments WHERE invoice_id=? AND by_student=1 ORDER BY id DESC LIMIT 6", [$inv2['id']]); $await2 = (bool)array_filter($subs2, fn($p) => $p['status'] === 'Pending'); ?>
  <div class="sd-card"><h2>Course fee</h2>
    <div class="sd-stats"><div><b><?= e(money($inv2['amount'])) ?></b><span>Course fee</span></div><div><b><?= e(money($st2['paid'])) ?></b><span>Paid</span></div><div><b><?= e(money($st2['balance'])) ?></b><span>Balance</span></div></div>
    <?php if (isset($errors['pay'])): ?><div class="alert fail"><?= e($errors['pay']) ?></div><?php endif; ?>
    <?php if ($st2['balance'] <= 0.004): ?><p class="muted">Your course fee is paid in full. Thank you.</p>
    <?php elseif ($await2): ?><div class="alert ok">Your latest payment is waiting for confirmation.</div>
    <?php else: ?><p class="muted">Pay the balance by bank transfer to <b><?= e(setting('bank_name')) ?></b>, account <b><?= e(setting('account_number')) ?></b> (<?= e(setting('account_name')) ?>), using <b><?= e($s['student_code']) ?></b> as the reference. Then tell us below. You can pay in instalments.</p>
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="e" value="<?= (int)$en['id'] ?>">
      <div class="form-row"><div class="field"><label for="amount2">Amount you paid (<?= e(setting('currency')) ?>)</label><input id="amount2" name="amount" inputmode="decimal" required></div>
      <div class="field"><label for="paid_on2">Date paid</label><input id="paid_on2" name="paid_on" type="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div></div>
      <div class="field"><label for="proof2">Proof of payment (optional)</label><input id="proof2" name="proof" type="file" accept=".pdf,.png,.jpg,.jpeg"></div>
      <button class="btn btn-primary" type="submit">✅ I have made a payment</button></form><?php endif; ?>
    <?php foreach ($subs2 as $p): ?><div class="sd-row"><span><b><?= e(money($p['amount'])) ?></b> · paid on <?= e(dt($p['paid_on'])) ?></span><span class="sd-pill <?= $p['status'] === 'Rejected' ? 'bad' : ($p['status'] === 'Confirmed' ? 'ok' : 'warn') ?>"><?= e($p['status'] === 'Pending' ? 'Awaiting confirmation' : $p['status']) ?></span></div><?php endforeach; ?>
  </div><?php endif; ?>

  <?php $cv = cm_viewer(); if ($cv && $cv['t'] === 's'): $anl = array_slice(ann_for($cv, 3), 0, 3); $anN = ann_unread($cv); ?>
  <div class="sd-grid">
    <div class="sd-card"><h2>📣 Latest announcements<?= $anN ? ' <span class="cm-dot">' . $anN . ' new</span>' : '' ?></h2>
      <?php foreach ($anl as $a): ?><div class="sd-row"><span><b><?= e($a['title']) ?></b><br><small class="muted"><?= e(dt($a['created_at'], 'D j M')) ?> · <?= e(ann_audience_label($a)) ?></small></span></div><?php endforeach;
      if (!$anl): ?><p class="muted">No announcements yet. 📭</p><?php endif; ?><p><a class="btn sm btn-outline-dark" href="announcements.php">See all announcements</a></p></div>
    <div class="sd-card cm-promo"><h2>💬 Empre Acad Community</h2><p>Ask questions, share wins and meet other students in your course room. 🚀</p><p><a class="btn btn-primary" href="community.php">Join the conversation</a></p></div>
  </div>
  <?php endif; ?>

  <div class="sd-grid">
    <div class="sd-card"><h2>Upcoming classes</h2>
      <?php foreach ($sched as $c): ?><div class="sd-row"><span><b><?= e($c['title']) ?></b><br><small class="muted"><?= e(date('D j M, g:i A', strtotime($c['starts_at']))) ?> · <?= (int)$c['minutes'] ?> min<?= $c['notes'] ? ' · ' . e($c['notes']) : '' ?></small></span><?= $c['link'] ? '<a class="btn btn-primary sm" href="' . e($c['link']) . '" target="_blank" rel="noopener">Join class</a>' : '<span class="muted small">Link coming</span>' ?></div><?php endforeach;
      if (!$sched): ?><p class="muted">No classes are scheduled yet. Your tutor will add them here.</p><?php endif; ?>
      <?php if ($past): ?><h4>Recordings to rewatch</h4><?php foreach ($past as $c): ?><div class="sd-row"><span><b><?= e($c['title']) ?></b><br><small class="muted"><?= e(date('j M Y', strtotime($c['starts_at']))) ?></small></span><a class="btn btn-outline-dark sm" href="<?= e($c['recording']) ?>" target="_blank" rel="noopener">Rewatch</a></div><?php endforeach; endif; ?>
    </div>
    <div class="sd-card"><h2>Next up</h2>
      <?php $n = 0; foreach ($todo as $r): if (++$n > 5) break; $it = $r['item']; ?><div class="sd-row"><span><b><?= e($it['title']) ?></b><br><small class="muted"><?= e(WORK_KINDS[$it['kind']] ?? 'Work') ?> · Week <?= (int)$it['week'] ?><?= $it['due_date'] ? ' · Due ' . e(dt($it['due_date'])) : '' ?><?= $r['sub'] && $r['sub']['status'] === 'Resubmit' ? ' · Resubmit requested' : '' ?></small></span><a class="btn btn-primary sm" href="student-work.php?e=<?= (int)$en['id'] ?>#w<?= (int)$it['id'] ?>">Open</a></div><?php endforeach;
      if (!$todo): ?><p class="muted"><?= $pr['total'] ? 'You are up to date. Well done.' : 'Your tutor has not posted any work yet.' ?></p><?php endif; ?>
      <a class="btn btn-outline-dark sm" href="student-work.php?e=<?= (int)$en['id'] ?>">All assignments</a>
      <?php if ($links): ?><h4>Course links</h4><?php foreach ($links as $l): ?><div class="sd-row"><span><b><?= e($l['title']) ?></b></span><a class="btn btn-outline-dark sm" href="<?= e($l['url']) ?>" target="_blank" rel="noopener">Open</a></div><?php endforeach; endif; ?>
    </div>
  </div>

  <div class="sd-grid">
    <div class="sd-card"><h2>Tutor feedback</h2>
      <?php foreach ($fbs as $f): ?><div class="sd-fb"><b><?= e($f['aname'] ?: 'Tutor') ?></b> <small class="muted"><?= e(dt($f['created_at'])) ?></small><p><?= nl2br(e($f['body'])) ?></p></div><?php endforeach;
      if (!$fbs) echo '<p class="muted">Feedback from your tutor will appear here. Feedback on each graded piece of work is on the Assignments page.</p>'; ?>
    </div>
    <div class="sd-card"><h2>Rate your course and tutor</h2>
      <?php if (isset($errors['fb'])): ?><div class="alert fail"><?= e($errors['fb']) ?></div><?php endif; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="feedback"><input type="hidden" name="e" value="<?= (int)$en['id'] ?>">
        <div class="field"><label for="rating">Rating</label><select id="rating" name="rating" required><option value="">Choose</option><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= $i ?> out of 5</option><?php endfor; ?></select></div>
        <div class="field"><label for="body">Your feedback</label><textarea id="body" name="body" style="min-height:90px" maxlength="1000" required placeholder="What is going well? What could be better?"></textarea></div>
        <button class="btn btn-primary" type="submit">Send feedback</button>
      </form>
      <?php if ($mine): ?><p class="muted small" style="margin-top:12px">Last sent <?= e(dt($mine[0]['created_at'])) ?> (<?= (int)$mine[0]['rating'] ?>/5).</p><?php endif; ?>
    </div>
  </div>

  <div class="sd-card"><h2>Apply for another course</h2>
    <?php if ($second['ok']): ?><p>You can now apply for a second course.</p><a class="btn btn-primary" href="student-courses.php">Choose a course</a>
    <?php else: ?><p class="muted"><?= e($second['why']) ?><?= $second['date'] ? ' It unlocks on <b>' . e(dt($second['date'], 'j F Y')) . '</b>.' : '' ?></p><span class="btn btn-disabled">🔒 Locked</span><?php endif; ?>
  </div>
<?php endif; endif;
echo '</div></section>';
include __DIR__ . '/inc/foot.php';
