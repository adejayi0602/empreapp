<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
$me = admin_user(); $cids = my_course_ids(); $isTutor = teach_level() === 'own';
$courses = $cids ? q("SELECT id,title FROM courses WHERE id IN (" . implode(',', $cids) . ") ORDER BY sort,title") : [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 10);
    if ($a === 'delete') {
        $r = q1("SELECT * FROM announcements WHERE id=?", [(int)post('id')]);
        if ($r && (!$isTutor || (int)$r['author_id'] === (int)$me['id'])) { run("DELETE FROM posts WHERE ann_id=?", [$r['id']]); run("DELETE FROM ann_reads WHERE ann_id=?", [$r['id']]); run("DELETE FROM announcements WHERE id=?", [$r['id']]); flash('Announcement deleted.'); }
        redirect('announcements.php');
    }
    if (!$isTutor && $a === 'tk') {   // change where one announcement scrolls, or pause it
        $w = (int)post('ticker', 1); $until = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('until', 10)) ? post('until', 10) : null;
        run("UPDATE announcements SET ticker=?, t_paused=?, t_until=? WHERE id=?", [max(0, min(3, $w)), post('paused', 1) === '1' ? 1 : 0, $until, (int)post('id')]); flash('Ticker setting saved.'); redirect('announcements.php');
    }
    if (!$isTutor && $a === 'tkauto') {   // scholarship dates scrolled automatically
        foreach (array_keys(TICKER_AUTO) as $k) save_setting('tk_' . $k, (string)max(0, min(3, (int)post('tk_' . $k, 1))));
        $ld = post('lecture_date', 10); sch_set('lecture_date', preg_match('/^\d{4}-\d{2}-\d{2}$/', $ld) ? $ld : ''); flash('Scrolling dates saved.'); redirect('announcements.php');
    }
    $t = line(post('title', 120)); $b = trim(post('body', 3000)); $aud = post('audience', 10); $cid = (int)post('course_id') ?: null;
    if ($isTutor) $aud = 'course';
    if (!in_array($aud, ['all', 'students', 'tutors', 'course'], true)) $aud = 'all';
    if ($aud === 'course' && (!$cid || !in_array($cid, $cids, true))) flash('Choose one of your courses for this announcement.', 'err');
    elseif (mb_strlen($t) < 3 || mb_strlen($b) < 3) flash('Add a title and a message.', 'err');
    else { $nid = ann_create((int)$me['id'], $t, $b, $aud, $aud === 'course' ? $cid : null, post('pinned', 1) === '1', post('email', 1) === '1'); if (!$isTutor) { $until = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('until', 10)) ? post('until', 10) : null; run("UPDATE announcements SET ticker=?, t_until=? WHERE id=?", [max(0, min(3, (int)post('ticker', 1))), $until, $nid]); } flash('Announcement posted. Students and tutors can see it now. 📣'); redirect('announcements.php'); }
}
$rows = q("SELECT a.*, c.title ctitle FROM announcements a LEFT JOIN courses c ON c.id=a.course_id " . ($isTutor ? "WHERE a.author_id=" . (int)$me['id'] : '') . " ORDER BY a.id DESC LIMIT 60");
admin_head('Announcements', 'announce'); ?>
<form method="post" class="card"><?= csrf_field() ?><h3>📣 New announcement</h3>
  <div class="f"><label>Title</label><input name="title" maxlength="120" required placeholder="e.g. Week 3 class moved to Saturday"></div>
  <div class="f"><label>Message</label><textarea name="body" maxlength="3000" style="min-height:110px" required></textarea></div>
  <div class="row"><div class="f"><label>Who should see it?</label><select name="audience" id="aud"><?php if (!$isTutor): ?><option value="all">🌍 Everyone (students and tutors)</option><option value="students">🎓 All students</option><option value="tutors">🧑‍🏫 Tutors only</option><?php endif; ?><option value="course">📚 One course only</option></select></div>
    <div class="f"><label>Course (for “one course only”)</label><select name="course_id"><option value="">Choose…</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['title']) ?></option><?php endforeach; ?></select></div></div>
  <?php if (!$isTutor): ?><div class="row"><div class="f"><label>Display on the scrolling banner?</label><select name="ticker"><?php foreach (TICKER_WHERE as $k => $l): ?><option value="<?= $k ?>" <?= $k === 0 ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div><div class="f"><label>Stop showing it after (optional)</label><input type="date" name="until"></div></div><?php endif; ?>
  <label style="display:flex;gap:8px;align-items:center;font-weight:600;margin-bottom:6px"><input type="checkbox" name="pinned" value="1" style="width:auto"> 📌 Pin to the top</label>
  <label style="display:flex;gap:8px;align-items:center;font-weight:600;margin-bottom:14px"><input type="checkbox" name="email" value="1" style="width:auto"> ✉️ Also email it to the audience</label>
  <button class="btn">Post announcement</button> <a class="btn ghost" href="../announcements.php" target="_blank">See how students see it ↗</a></form>
<?php if (!$isTutor): ?><form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="tkauto"><h3>↔ Scrolling banner: scholarship dates</h3><p class="muted small" style="margin-top:-6px">These lines are written for you from your Scholarship settings and drop off by themselves once the date has passed. Choose where each one scrolls.</p>
  <?php foreach (TICKER_AUTO as $k => $l): ?><div class="row" style="align-items:center"><div class="f"><label><?= e($l) ?></label></div><div class="f"><select name="tk_<?= $k ?>"><?php foreach (TICKER_WHERE as $v => $vl): ?><option value="<?= $v ?>" <?= ticker_auto_where($k) === $v ? 'selected' : '' ?>><?= $v === 0 ? 'Off' : e($vl) ?></option><?php endforeach; ?></select></div></div><?php endforeach; ?>
  <div class="row"><div class="f"><label>Lectures start on</label><input type="date" name="lecture_date" value="<?= e(sch('lecture_date')) ?>"></div></div>
  <button class="btn">Save</button> <span class="muted small">Visitors can close the banner; it comes back when its content changes.</span></form><?php endif; ?>
<div class="card"><h3>Posted announcements</h3><div class="tw"><table><thead><tr><th>When</th><th>Title</th><th>Audience</th><?php if (!$isTutor): ?><th>Scrolling banner</th><?php endif; ?><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td class="small muted"><?= e(dt($r['created_at'], 'd M Y, H:i')) ?></td><td><b><?= e($r['title']) ?></b><?= $r['pinned'] ? ' 📌' : '' ?><br><span class="muted small"><?= e(mb_strimwidth((string)$r['body'], 0, 110, '…')) ?></span></td><td class="small"><?= e(ann_audience_label($r)) ?></td>
<?php if (!$isTutor): ?><td><form method="post" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="tk"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><select name="ticker" style="max-width:190px"><?php foreach (TICKER_WHERE as $k => $l): ?><option value="<?= $k ?>" <?= (int)$r['ticker'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><input type="date" name="until" value="<?= e((string)$r['t_until']) ?>" title="Stop showing after"><label class="small" style="white-space:nowrap"><input type="checkbox" name="paused" value="1" <?= $r['t_paused'] ? 'checked' : '' ?> style="width:auto"> Pause</label><button class="btn sm ghost">Save</button></form></td><?php endif; ?>
<td class="num"><?php if (!$isTutor || (int)$r['author_id'] === (int)$me['id']): ?><form method="post" data-confirm="Delete this announcement?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn sm danger">Delete</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$rows) echo '<tr><td colspan="5" class="muted">Nothing posted yet.</td></tr>'; ?></tbody></table></div></div>
<?php admin_foot();
