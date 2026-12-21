<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('settings.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $err = [];
    $money = fn($k) => number_format(max(0, round((float)str_replace(',', '', post($k, 12)), 2)), 2, '.', '');
    save_setting('app_fee', $money('app_fee')); save_setting('app_fee_extra', $money('app_fee_extra')); save_setting('direct_min_pct', (string)max(1, min(100, (int)post('direct_min_pct', 3))));
    save_setting('unlock_days', (string)max(0, min(365, (int)post('unlock_days', 4)))); save_setting('pass_mark', (string)max(1, min(100, (int)post('pass_mark', 3))));
    save_setting('cohort_label', line(post('cohort_label', 60)) ?: 'Cohort 1');
    save_setting('pay_note', trim(post('pay_note', 500))); save_setting('whatsapp', line(post('whatsapp', 25)));
    foreach (['bank_name', 'account_name', 'account_number'] as $k) save_setting($k, line(post($k, 100)));
    log_act('settings', 0, 'Scholarship settings updated'); flash('Scholarship settings saved.'); redirect('learning-settings.php');
}
lcfg('app_fee');
admin_head('Scholarship settings', 'learnsettings'); ?>
<form method="post" class="grid g2"><?= csrf_field() ?>
<div class="card" style="margin:0"><h3>Application fee</h3><p class="muted small" style="margin-top:-6px">Students must pay this and you must confirm it before anything unlocks. Set 0 to waive the fee and open dashboards immediately. Courses can have their own fee in Courses.</p>
  <div class="row"><div class="f"><label>First course (<?= e(setting('currency')) ?>)</label><input name="app_fee" inputmode="decimal" value="<?= e(lcfg('app_fee')) ?>"></div><div class="f"><label>Each additional course (<?= e(setting('currency')) ?>)</label><input name="app_fee_extra" inputmode="decimal" value="<?= e(lcfg('app_fee_extra')) ?>"></div></div>
  <div class="f"><label>Normal (paid) courses: minimum first payment to unlock classes (% of the course fee)</label><input name="direct_min_pct" type="number" min="1" max="100" value="<?= (int)lcfg('direct_min_pct') ?>"><small class="muted">Students on a normal course can pay in instalments. Their portal unlocks once you have confirmed this much; they pay the rest as they go. Use 100 to require full payment first. Scholarship students only ever pay the application fee.</small></div>
  <div class="f"><label>Message shown to students above the bank details</label><textarea name="pay_note" style="min-height:70px"><?= e(lcfg('pay_note')) ?></textarea></div></div>
<div class="card" style="margin:0"><h3>Bank account for payments</h3><p class="muted small" style="margin-top:-6px">Shown to students on their locked dashboard, and on invoices.</p>
  <div class="f"><label>Bank name</label><input name="bank_name" value="<?= e(setting('bank_name')) ?>"></div><div class="f"><label>Account name</label><input name="account_name" value="<?= e(setting('account_name')) ?>"></div><div class="f"><label>Account number</label><input name="account_number" value="<?= e(setting('account_number')) ?>"></div>
  <div class="f"><label>WhatsApp number for payment proof</label><input name="whatsapp" value="<?= e(lcfg('whatsapp')) ?>" placeholder="08139645973"><small class="muted">Students get a “Share on WhatsApp” button with their payment details filled in. Change the number here any time.</small></div></div>
<div class="card" style="margin:0"><h3>Learning rules</h3>
  <div class="row"><div class="f"><label>Days before a student can apply for another course</label><input type="number" name="unlock_days" min="0" max="365" value="<?= (int)lcfg('unlock_days') ?>"><small class="muted">Counted from the day the application fee is confirmed. You can unlock or hold any single student from their page.</small></div>
  <div class="f"><label>Default pass mark (%)</label><input type="number" name="pass_mark" min="1" max="100" value="<?= (int)lcfg('pass_mark') ?>"></div></div></div>
<div class="card" style="margin:0"><h3>Intake</h3>
  <div class="f"><label>Current cohort name</label><?php $cur = lcfg('cohort_label'); $names = array_column(cohort_list(), 'name'); if ($cur !== '' && !in_array($cur, $names, true)) array_unshift($names, $cur); ?><select name="cohort_label"><?php foreach ($names as $n): ?><option <?= $n === $cur ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select><small class="muted">Used for new students who apply outside every cohort's entry dates. Otherwise the cohort is picked from the application date. <a href="cohorts.php">Manage cohorts and dates →</a></small></div>
  <p class="muted small">Scholarship on or off for all courses is set on the <a href="index.php">Admin dashboard</a>. Individual courses can override it under Courses.</p>
<div style="grid-column:1/-1"><button class="btn">Save settings</button> <a class="btn ghost" href="certificates.php">Certificate template and CEO signature →</a></div></form>
<?php admin_foot();
