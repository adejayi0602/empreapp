<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Apply for the Empre Scholarship | Empre Technologies Academy'; $desc = 'Apply for the fully funded Empre Technologies Academy scholarship, then take a short assessment.'; $active = 'training.php';
$courses = array_values(array_filter(active_courses(), fn($c) => course_route($c) === 'scholarship')); $pre = course_by_slug((string)($_GET['c'] ?? ''));
if ($pre && course_route($pre) !== 'scholarship') $pre = null;   // a course that is not on the scholarship is enrolled normally from its own page
$fp = partner_for_link((string)($_GET['fellow'] ?? ($_POST['fellow'] ?? ($_COOKIE['emp_fellow'] ?? '')))); $blocked = false;
$errors = []; $v = ['name' => '', 'age' => '', 'sex' => '', 'location' => '', 'course_id' => $pre ? (string)$pre['id'] : '', 'email' => '', 'phone' => '', 'referred' => '', 'referrer_name' => ''];
$win = sch_window(); $accepting = in_array($win['state'], ['open', 'late'], true) && (bool)$courses;
if (!$courses && in_array($win['state'], ['open', 'late', 'before'], true)) $win = ['state' => 'off', 'msg' => 'No course is open for scholarship applications right now. Please check back soon, or enrol directly in a course.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = line(post($k, 120));
    if ($fp) { $v['referred'] = 'yes'; $v['referrer_name'] = $fp['fellowship_name']; }   // arrived through a partner's Fellowship link
    if (post('hp_extra_notes') !== '') $errors['form'] = 'We could not submit this form. If your browser filled in a hidden field, please refresh the page and try again.';
    elseif (time() - (int)post('_ts', 12) < 3) $errors['form'] = 'That was very quick. Please check your details and press the button again.';
    if (!$accepting) $errors['form'] = $win['msg'];
    if (throttled('sch_apply:' . client_ip(), 10, 3600)) $errors['form'] = 'Too many applications from this connection. Please try again later.';
    if (mb_strlen($v['name']) < 3 || !str_contains($v['name'], ' ')) $errors['name'] = 'Please enter your full name (first and last name).';
    if (!ctype_digit($v['age']) || (int)$v['age'] < 10 || (int)$v['age'] > 99) $errors['age'] = 'Enter a valid age (10 to 99).';
    if (!in_array($v['sex'], SEXES, true)) $errors['sex'] = 'Please select an option.';
    if (mb_strlen($v['location']) < 2) $errors['location'] = 'Please tell us where you are located.';
    $course = ctype_digit($v['course_id']) ? q1("SELECT * FROM courses WHERE id=? AND active=1", [(int)$v['course_id']]) : null;
    if ($course && course_route($course) !== 'scholarship') $course = null;
    if (!$course) $errors['course_id'] = 'Please select a course.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $v['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    if (!in_array($v['referred'], ['yes', 'no'], true)) $errors['referred'] = 'Please tell us whether someone referred you.';
    elseif ($v['referred'] === 'yes' && mb_strlen($v['referrer_name']) < 2) $errors['referrer_name'] = 'Please enter the name of the person who referred you.';
    if (post('laptop') !== '1') $errors['laptop'] = 'You need a working laptop or computer to take part.';
    if (post('internet') !== '1') $errors['internet'] = 'You need reliable internet access to take part.';
    if (post('consent') !== '1') $errors['consent'] = 'Please agree to the scholarship terms and privacy notice to apply.';
    if (!isset($errors['email'])) {
        if (q1("SELECT id FROM students WHERE lower(email)=lower(?) AND password_hash IS NOT NULL", [$v['email']])) $errors['email'] = 'An account with this email already exists. Please sign in.';
        elseif ($ex = q1("SELECT * FROM sch_applicants WHERE lower(email)=lower(?) ORDER BY id DESC LIMIT 1", [$v['email']])) {
            if (!$errors) {   // already applied: send the same private link again instead of creating a second application
                sch_send_assess_link($ex); $_SESSION['sch_resent'] = $ex['email'];
                redirect('scholarship-applied.php');
            }
        }
    }
    if (!$errors) {   // one person, one registration (see lib/identity.php)
        $idn = identity_check('scholar', ['name' => $v['name'], 'email' => $v['email'], 'phone' => $v['phone']]);
        if ($idn['verdict'] === 'block') {
            $blocked = true; throttle_hit('sch_apply:' . client_ip()); guard_note('identity-duplicate', 1, '');
            $_SESSION['reenrol'] = ['ref' => (int)$idn['ref'], 'name' => $v['name'], 'email' => $v['email'], 'phone' => $v['phone']];
            log_act('scholarship', (int)$idn['ref'], 'Duplicate registration blocked (' . identity_signal_text($idn['signals']) . ')');
        }
    }
    if (!$errors && !$blocked) { try {
        throttle_hit('sch_apply:' . client_ip());
        $r = sch_create_applicant($v, $win['state'] === 'late');
        identity_record('scholar', (int)$r['id'], ['name' => $v['name'], 'email' => $v['email'], 'phone' => $v['phone']], (int)$idn['log']);
        if ($fp) run("UPDATE sch_applicants SET partner_id=? WHERE id=?", [(int)$fp['id'], (int)$r['id']]);
        if ($idn['verdict'] === 'review') run("UPDATE sch_applicants SET id_flag=? WHERE id=?", ['Possible duplicate of application #' . $idn['ref'] . ': ' . identity_signal_text($idn['signals']), (int)$r['id']]);
        $a = q1("SELECT * FROM sch_applicants WHERE id=?", [$r['id']]);
        sch_send_assess_link($a);
        send_mail(NOTIFY_EMAIL, 'New scholarship application ' . $r['code'] . ' - ' . $course['title'], "New scholarship application (assessment stage)\n\nApplication no.: {$r['code']}\nName: {$v['name']}\nCourse: {$course['title']}\nEmail: {$v['email']}\nPhone: {$v['phone']}" . ($win['state'] === 'late' ? "\nLate registration: yes" : ''), $v['email']);
        redirect('assessment.php?k=' . $r['akey']);
    } catch (Throwable $ex) {
        error_log('scholarship apply failed: ' . $ex->getMessage());
        try { log_act('error', 0, 'Scholarship application failed: ' . substr($ex->getMessage(), 0, 180)); } catch (Throwable $e2) {}
        $errors['form'] = 'Something went wrong, so nothing was saved. Please try again in a moment, or contact us if it keeps happening.';
    } }
}
include __DIR__ . '/inc/head.php';
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
?>
<section class="banner"><div class="container">
  <div class="crumbs"><a href="index.php">Home</a><span>/</span><a href="training.php">Training</a><span>/</span><span class="cur">Apply</span></div>
  <h1>Apply for the scholarship</h1><p>Fully funded tech training. Fill in this form, then take a short assessment. Your score appears straight away.</p>
</div></section>
<section class="section"><div class="container enrol-wrap">
  <div class="form-card">
    <h3>Scholarship application</h3>
    <p>All fields are required. An application fee applies once you are selected, and tuition is waived for all courses.</p>
    <?php if (isset($errors['form'])): ?><div class="alert fail"><?= e($errors['form']) ?></div><?php endif; ?>
    <?php if ($blocked): ?><div class="alert warn"><b>We could not complete this registration.</b> Our records show that you have already registered for the scholarship, so we cannot create a second registration. If you started before, please use the link in your email to continue. If you failed the assessment and want to enrol again, or you think this is a mistake, please <a href="scholarship-help.php?kind=<?= urlencode('Re-enrolment request') ?>&amp;e=<?= urlencode($v['email']) ?>"><b>create a support request</b></a> asking for re-enrolment and tell us why. Our team will review it, and if we reconsider, we will email you a link to retake the assessment.</div><?php endif; ?>
    <?php if ($fp && !$blocked): ?><div class="alert ok" style="display:flex;gap:10px;align-items:center">🤝 <span>You are applying through <b><?= e($fp['fellowship_name']) ?></b>.</span></div><?php endif; ?>
    <?php if (!$accepting): ?><div class="alert warn"><b><?= $win['state'] === 'before' ? 'Not open yet.' : 'Applications are not open.' ?></b> <?= e($win['msg']) ?><?= ($win['state'] === 'off' || ($win['state'] === 'closed' && sch('fallback') !== 'closed')) ? ' You can still <a href="training.php"><b>enrol directly in a course</b></a>.' : '' ?></div>
    <?php elseif ($win['state'] === 'late'): ?><div class="alert warn"><b>Late registration.</b> <?= e($win['msg']) ?></div><?php endif; ?>
    <?php if ($accepting): ?>
    <form method="post" action="scholarship-apply.php<?= $pre ? '?c=' . e($pre['slug']) : '' ?>" novalidate>
      <?= csrf_field() ?><?= $fp ? '<input type="hidden" name="fellow" value="' . e($fp['slug']) . '">' : '' ?>
      <?php if (!$fp): ?><div class="field"><label>Were you referred by someone?</label>
        <div class="radio-row" style="display:flex;gap:18px;flex-wrap:wrap;margin:4px 0">
          <label><input type="radio" name="referred" value="yes" <?= $v['referred'] === 'yes' ? 'checked' : '' ?> required> Yes</label>
          <label><input type="radio" name="referred" value="no" <?= $v['referred'] === 'no' ? 'checked' : '' ?>> No</label></div><?= $err('referred') ?></div>
      <div class="field" id="refWrap" style="<?= $v['referred'] === 'yes' ? '' : 'display:none' ?>"><label for="referrer_name">Name of the person who referred you</label><input id="referrer_name" name="referrer_name" value="<?= e($v['referrer_name']) ?>" maxlength="120" placeholder="Their full name" autocomplete="off"><?= $err('referrer_name') ?></div>
      <script>(function(){var w=document.getElementById('refWrap'),i=document.getElementById('referrer_name');document.querySelectorAll('input[name=referred]').forEach(function(r){r.addEventListener('change',function(){var y=r.value==='yes'&&r.checked;if(r.checked){w.style.display=y?'':'none';if(y)i.focus()}})})})();</script><?php endif; ?>
      <div class="field"><label for="course_id">Course you want to study</label>
        <select id="course_id" name="course_id" required><option value="">Select a course</option>
          <?php foreach ($courses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (string)$c['id'] === $v['course_id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?>
        </select><?= $err('course_id') ?></div>
      <div class="field"><label for="name">Full name</label><input id="name" name="name" value="<?= e($v['name']) ?>" autocomplete="name" required><?= $err('name') ?></div>
      <div class="form-row">
        <div class="field"><label for="age">Age</label><input id="age" name="age" type="number" min="10" max="99" inputmode="numeric" value="<?= e($v['age']) ?>" required><?= $err('age') ?></div>
        <div class="field"><label for="sex">Sex</label><select id="sex" name="sex" required><option value="">Select</option><?php foreach (SEXES as $s): ?><option <?= $v['sex'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select><?= $err('sex') ?></div>
      </div>
      <div class="field"><label for="location">Location (city / state)</label><input id="location" name="location" value="<?= e($v['location']) ?>" autocomplete="address-level2" placeholder="e.g. Akure, Ondo State" required><?= $err('location') ?></div>
      <div class="form-row">
        <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" value="<?= e($v['email']) ?>" autocomplete="email" required><?= $err('email') ?></div>
        <div class="field"><label for="phone">Phone number</label><input id="phone" name="phone" type="tel" value="<?= e($v['phone']) ?>" autocomplete="tel" placeholder="+234…" required><?= $err('phone') ?></div>
      </div>
      <div class="as-confirm"><b>Before you apply, please confirm</b>
        <label><input type="checkbox" name="laptop" value="1" <?= post('laptop') === '1' ? 'checked' : '' ?>> I have a working laptop or computer for the classes</label><?= $err('laptop') ?>
        <label><input type="checkbox" name="internet" value="1" <?= post('internet') === '1' ? 'checked' : '' ?>> I have reliable internet access for live online classes</label><?= $err('internet') ?>
        <label><input type="checkbox" name="consent" value="1" <?= post('consent') === '1' ? 'checked' : '' ?>> I have read the <a href="scholarship-terms.php" target="_blank" rel="noopener">scholarship terms and privacy notice</a>. I confirm my details are true, and I agree that Empre Technologies Limited may use them to run the scholarship.</label><?= $err('consent') ?>
        <small>Classes are live and online. We confirm this before enrolment.</small></div>
      <div class="hp" aria-hidden="true"><label>Leave empty <input type="text" name="hp_extra_notes" tabindex="-1" autocomplete="off" data-lpignore="true" data-1p-ignore="true"></label></div>
      <input type="hidden" name="_ts" value="<?= time() ?>">
      <button class="btn btn-primary" type="submit">Submit and start my assessment <svg class="ic" viewBox="0 0 24 24"><use href="#i-arrow"/></svg></button>
      <p class="help" style="margin-top:14px;font-size:14px;color:var(--muted)">Already enrolled? <a href="student-login.php" style="color:var(--brand);font-weight:700">Sign in</a></p>
    </form>
    <?php endif; ?>
  </div>
</div></section>
<?php include __DIR__ . '/inc/foot.php'; ?>
