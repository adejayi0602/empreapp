<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); if (!is_super()) deny();
$me = admin_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 20);
    if ($act === 'settings') {
        foreach (['weekly_enabled', 'weekly_mail_students', 'weekly_mail_staff', 'cohort_end_auto'] as $k) save_setting($k, post($k) === '1' ? '1' : '0');
        foreach (['weekly_prize' => 200, 'prize_overall' => 200, 'prize_runner' => 200] as $k => $n) save_setting($k, line(post($k, $n)));
        flash(post('weekly_enabled') === '1' ? 'Saved. The weekly winner is switched on.' : 'Saved. The weekly winner is paused.');
    } elseif ($act === 'run') {
        $w = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('week', 10)) ? post('week', 10) : weekly_last_week();
        if (date('N', strtotime($w)) !== '1') flash('A week starts on a Monday.', 'err');
        elseif (strtotime($w) + 7 * 86400 > time()) flash('That week has not finished yet.', 'err');
        else { $done = weekly_declare($w, post('force') === '1'); flash($done ? 'Week worked out. The winner was announced by email.' : 'That week was already announced. Tick "Redo" to run it again.', $done ? 'ok' : 'err'); }
    } elseif ($act === 'flush') { $n = broadcast_flush(50); flash("$n email" . ($n === 1 ? '' : 's') . ' sent from the queue.'); }
    redirect('weekly.php');
}
$mon = date('Y-m-d', strtotime('monday this week')); $live = weekly_board($mon, 10); $last = weekly_last_week(); $lastRow = q1("SELECT * FROM weekly_awards WHERE week_start=?", [$last]);
$hist = q("SELECT w.*, s.name FROM weekly_awards w LEFT JOIN students s ON s.id=w.student_id ORDER BY w.week_start DESC LIMIT 20");
$queued = (int)qv("SELECT COUNT(*) FROM broadcast_queue WHERE sent_at IS NULL"); $on = weekly_on();
admin_head('Weekly winners', 'weekly'); ?>
<div class="card"><h3>🌟 Face of Empre Academy</h3><p class="muted">Every Monday the system looks at the week that just ended (Monday to Sunday), ranks the students and declares the <b>Face of Empre Academy</b>. Students, tutors and admins get an email with the top achievers, and the winner earns the "Face of the Week" badge. The score is: <b>10 per badge</b> + <b>5 per submission</b> + <b>1 per 10% of every grade</b> + <b>community points</b> (<?= COMMUNITY_POINTS['post'] ?> per post, <?= COMMUNITY_POINTS['reply'] ?> per reply, <?= COMMUNITY_POINTS['reaction'] ?> per reaction).</p>
<p><?= $on ? badge('On') : badge('Paused') ?> <?= $queued ? '<span class="muted small">· ' . $queued . ' email(s) waiting to go out (they send automatically in small batches)</span>' : '' ?></p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
<label style="display:block;margin:6px 0"><input type="checkbox" name="weekly_enabled" value="1" <?= $on ? 'checked' : '' ?>> <b>Announce the weekly winner automatically</b> (untick to pause)</label>
<label style="display:block;margin:6px 0"><input type="checkbox" name="weekly_mail_students" value="1" <?= eget('weekly_mail_students') !== '0' ? 'checked' : '' ?>> Email students</label>
<label style="display:block;margin:6px 0"><input type="checkbox" name="weekly_mail_staff" value="1" <?= eget('weekly_mail_staff') !== '0' ? 'checked' : '' ?>> Email tutors and admins</label>
<label style="display:block;margin:6px 0"><input type="checkbox" name="cohort_end_auto" value="1" <?= eget('cohort_end_auto') !== '0' ? 'checked' : '' ?>> Declare the overall winner and runner-up automatically when a cohort finishes</label>
<div class="row" style="margin-top:10px"><div class="f"><label>Weekly winner prize (shown in the email)</label><input name="weekly_prize" maxlength="200" value="<?= e(eget('weekly_prize')) ?>" placeholder="e.g. ₦5,000 airtime"></div><div class="f"><label>Overall winner prize</label><input name="prize_overall" maxlength="200" value="<?= e(eget('prize_overall')) ?>" placeholder="e.g. a laptop"></div><div class="f"><label>Runner-up prize</label><input name="prize_runner" maxlength="200" value="<?= e(eget('prize_runner')) ?>" placeholder="e.g. ₦50,000"></div></div>
<button class="btn">Save</button></form></div>
<div class="card"><h3>This week so far <span class="muted small">· from <?= e(dt($mon, 'j M')) ?></span></h3><?php if (!$live) echo '<p class="muted">No activity yet this week.</p>'; else { ?><div class="tw"><table><thead><tr><th>#</th><th>Student</th><th class="num">Score</th><th>This week</th></tr></thead><tbody><?php foreach ($live as $i => $r): ?><tr><td><?= $i + 1 ?></td><td><b><?= e($r['name']) ?></b></td><td class="num"><b><?= e((string)$r['score']) ?></b></td><td class="muted small"><?= e(achiever_line($r)) ?></td></tr><?php endforeach; ?></tbody></table></div><?php } ?></div>
<div class="card"><h3>Announce a week</h3><p class="muted small">Normally this happens by itself. Use this to run a missed week, or to redo one.</p>
<form method="post" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="run"><div class="f" style="margin:0"><label>Week starting (a Monday)</label><input type="date" name="week" value="<?= e($last) ?>"></div><label><input type="checkbox" name="force" value="1"> Redo if already announced</label><button class="btn">Work out &amp; announce</button></form>
<?php if ($queued): ?><form method="post" style="margin-top:10px"><?= csrf_field() ?><button class="btn ghost sm" name="action" value="flush">Send waiting emails now</button></form><?php endif; ?></div>
<div class="card"><h3>Past winners</h3><?php foreach ($hist as $h): ?><div style="display:flex;gap:10px;justify-content:space-between;border-top:1px solid #eee;padding:8px 0"><span><b><?= e(dt($h['week_start'], 'j M')) ?> – <?= e(dt($h['week_end'], 'j M Y')) ?></b></span><span><?= $h['name'] ? '🌟 ' . e($h['name']) . ' · ' . e((string)$h['score']) . ' pts' : '<span class="muted">No activity</span>' ?></span></div><?php endforeach; if (!$hist) echo '<p class="muted">No weekly winners yet.</p>'; ?></div>
<?php admin_foot();
