<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
$courses = q("SELECT id,title,assess_cutoff FROM courses ORDER BY sort,title");
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $err = [];
    if (post('action', 12) === 'portal') {   // open / close by hand, or hand control back to the dates
        $to = post('mode', 8); $to = in_array($to, ['open', 'closed'], true) ? $to : '';
        sch_set_override($to, admin_user()['name'] ?? 'an admin');
        flash($to === '' ? 'The application portal now follows the dates automatically.' : ($to === 'open' ? 'The application portal is open.' : 'The application portal is closed.'));
        redirect('assessment-settings.php');
    }
    $date = function ($k) use (&$err) { $v = post($k, 10); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $err[] = 'Check the dates.'; return null; } return $v; };
    $o = $date('open_date'); $c = $date('close_date'); $l = $date('late_close_date');
    if ($o && $c && $l && !($o <= $c && $c <= $l)) $err[] = 'Dates must run in order: opens, closes, late registration ends.';
    $url = trim(post('waitlist_url', 300)); if ($url !== '' && !preg_match('~^https?://~i', $url)) $err[] = 'The WhatsApp group link must start with https://';
    $gurl = trim(post('group_url', 300)); if ($gurl !== '' && !preg_match('~^https://~i', $gurl)) $err[] = 'The scholars WhatsApp group link must start with https://';
    $se = trim(post('support_email', 120)); if ($se !== '' && !filter_var($se, FILTER_VALIDATE_EMAIL)) $err[] = 'Enter a valid support email.';
    if ($err) flash(implode(' ', array_unique($err)), 'fail');
    else {
        sch_set('fallback', post('fallback', 8) === 'closed' ? 'closed' : 'direct');
        sch_set('dates_on', post('dates_on', 1) === '1' ? '1' : '0'); sch_set('open_date', $o); sch_set('close_date', $c); sch_set('late_close_date', $l);
        sch_set('cutoff', (string)max(0, min(100, (int)post('cutoff', 3)))); sch_set('minutes', (string)max(5, min(240, (int)post('minutes', 4)))); sch_set('per_section', (string)max(1, min(30, (int)post('per_section', 3)))); foreach (['mix_beg', 'mix_int', 'mix_dif'] as $mk) sch_set($mk, (string)max(0, min(100, (int)post($mk, 3))));
        sch_set('link_days', (string)max(1, min(90, (int)post('link_days', 3)))); sch_set('apply_cap', (string)max(0, (int)post('apply_cap', 6)));
        sch_set('waitlist_url', $url); sch_set('group_url', $gurl === '' ? 'none' : $gurl); sch_set('support_email', $se); sch_set('orientation', line(post('orientation', 60)));
        foreach ($courses as $c2) { $v = trim(post('cut_' . $c2['id'], 3)); run("UPDATE courses SET assess_cutoff=? WHERE id=?", [$v === '' ? null : max(0, min(100, (int)$v)), $c2['id']]); }
        log_act('settings', 0, 'Scholarship intake settings updated'); flash('Intake settings saved.');
    }
    redirect('assessment-settings.php');
}
$win = sch_window(); $ovr = sch_override(); admin_head('Intake settings', 'asettings');
$lab = ['off' => 'Off', 'before' => 'Not open yet', 'open' => 'Open', 'late' => 'Open (late registration)', 'closed' => 'Closed', 'full' => 'Full']; ?>
<div class="card" style="border-left:6px solid <?= in_array($win['state'], ['open', 'late'], true) ? '#2e9e5b' : '#F77F00' ?>;margin-bottom:18px">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap">
    <div><b style="font-size:17px">Application portal</b><?= tip('Opens and closes by itself on the dates below, so nobody has to remember. You can still open or close it by hand at any time.') ?><br>
      <span style="font-size:22px;font-weight:800"><?= e($lab[$win['state']] ?? $win['state']) ?></span> <span class="muted">· <?= $ovr === '' ? 'automatic' : 'manual' ?></span><br>
      <span class="muted"><?= e(sch_schedule_note()) ?></span></div>
    <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="portal">
      <button class="btn <?= $ovr === '' ? '' : 'ghost' ?>" name="mode" value="">Follow dates</button><?= tip('Automatic: opens and closes on the dates below.') ?>
      <button class="btn <?= $ovr === 'open' ? '' : 'ghost' ?>" name="mode" value="open">Open now</button><?= tip('Opens the form right away, ignoring the dates, until you choose Follow dates.') ?>
      <button class="btn <?= $ovr === 'closed' ? '' : 'ghost' ?>" name="mode" value="closed">Close now</button><?= tip('Closes the form right away, ignoring the dates, until you choose Follow dates.') ?></form>
  </div>
</div>
<p class="muted"><?= sch_count_applicants() ?> application(s) received.</p>
<form method="post" class="grid g2"><?= csrf_field() ?>
<div class="card" style="margin:0"><h3>Application window</h3>
  <p class="muted small">Scholarship on or off for all courses is the master switch on the <a href="index.php">Admin dashboard</a>. A course can override it under Courses.</p>
  <div class="f"><label>When the scholarship is paused or its dates have ended, scholarship courses</label><select name="fallback"><option value="direct" <?= sch('fallback') !== 'closed' ? 'selected' : '' ?>>Switch to normal enrolment (student pays the course fee)</option><option value="closed" <?= sch('fallback') === 'closed' ? 'selected' : '' ?>>Show "not enrolling right now"</option></select><small class="muted">Courses that are not on the scholarship always use normal enrolment. Set which is which on each course.</small></div>
  <div class="f"><label>Use these dates to open and close the form</label><select name="dates_on"><option value="1" <?= sch('dates_on') === '1' ? 'selected' : '' ?>>Yes, follow the dates</option><option value="0" <?= sch('dates_on') === '0' ? 'selected' : '' ?>>No, keep it open (the Open/Closed switch in Scholarship settings still applies)</option></select></div>
  <div class="row"><div class="f"><label>Opens</label><input type="date" name="open_date" value="<?= e(sch('open_date')) ?>"></div><div class="f"><label>Closes</label><input type="date" name="close_date" value="<?= e(sch('close_date')) ?>"></div><div class="f"><label>Late registration ends</label><input type="date" name="late_close_date" value="<?= e(sch('late_close_date')) ?>"></div></div>
  <div class="f"><label>Stop taking applications at (number)</label><input type="number" name="apply_cap" min="0" value="<?= (int)sch('apply_cap') ?>"><small class="muted">The form closes by itself at this number. Raise it to take more, or 0 for no limit.</small></div></div>
<div class="card" style="margin:0"><h3>Assessment</h3>
  <div class="row"><div class="f"><label>Time limit (minutes)</label><input type="number" name="minutes" min="5" max="240" value="<?= (int)sch('minutes') ?>"></div><div class="f"><label>Questions per section</label><input type="number" name="per_section" min="1" max="30" value="<?= (int)sch('per_section') ?>"><small class="muted">4 sections</small></div></div>
  <div class="row"><div class="f"><label>Beginner (%)</label><input type="number" name="mix_beg" min="0" max="100" value="<?= (int)sch('mix_beg') ?>"></div><div class="f"><label>Intermediate (%)</label><input type="number" name="mix_int" min="0" max="100" value="<?= (int)sch('mix_int') ?>"></div><div class="f"><label>Difficult (%)</label><input type="number" name="mix_dif" min="0" max="100" value="<?= (int)sch('mix_dif') ?>"></div></div>
  <p class="muted small" style="margin:-6px 0 12px">The share of each level in every test. The three numbers are scaled to add up to 100%, and about half of the intermediate and difficult questions are scenario questions. Shuffling is switched on or off on the <a href="assessment-questions.php">Question bank</a> page.</p>
  <div class="f"><label>Default cut-off (%)</label><input type="number" name="cutoff" min="0" max="100" value="<?= (int)sch('cutoff') ?>"></div>
  <div class="f"><label>Enrol link valid for (days)</label><input type="number" name="link_days" min="1" max="90" value="<?= (int)sch('link_days') ?>"></div></div>
<div class="card" style="margin:0"><h3>Cut-off per course</h3><p class="muted small" style="margin-top:-6px">Leave blank to use the default.</p>
  <?php foreach ($courses as $c): ?><div class="row" style="align-items:center"><div style="flex:3"><?= e($c['title']) ?></div><div class="f" style="flex:1;margin:0"><input type="number" name="cut_<?= $c['id'] ?>" min="0" max="100" value="<?= e((string)$c['assess_cutoff']) ?>" placeholder="<?= (int)sch('cutoff') ?>"></div></div><?php endforeach; ?></div>
<div class="card" style="margin:0"><h3>Emails and support</h3>
  <div class="f"><label>Orientation date (shown in the congratulation email)</label><input name="orientation" value="<?= e(sch('orientation')) ?>"></div>
  <div class="f"><label>Scholars WhatsApp group link<?= tip('Shown in the congratulation email, in the WhatsApp message and on the welcome page after enrolling, so selected applicants can join and get updates. Leave empty to hide it.') ?></label><input name="group_url" value="<?= e(sch_group_url()) ?>" placeholder="https://chat.whatsapp.com/…"></div>
  <div class="f"><label>Waitlist WhatsApp group link</label><input name="waitlist_url" value="<?= e(sch('waitlist_url')) ?>" placeholder="https://chat.whatsapp.com/…"><small class="muted">Waitlist emails show a “Join the WhatsApp group” button when this is filled in.</small></div>
  <div class="f"><label>Support email (gets every help request)</label><input type="email" name="support_email" value="<?= e(sch('support_email')) ?>"></div></div>
<div style="grid-column:1/-1"><button class="btn">Save intake settings</button> <a class="btn ghost" href="learning-settings.php">Fee, bank and open/closed switch →</a></div></form>
<?php admin_foot();
