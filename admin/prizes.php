<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); if (!is_super()) deny();
$me = admin_user();
$cohorts = array_column(q("SELECT DISTINCT cohort FROM enrollments WHERE cohort<>'' ORDER BY cohort DESC"), 'cohort');
$cohort = (string)($_GET['cohort'] ?? ($cohorts[0] ?? ''));
const PRIZE_CATS = ['badges' => ['🏅 Most badges', 'Top Badge Earner'], 'community' => ['💬 Most active in the community', 'Community Champion']];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 20); $cohort = post('cohort', 80);
    if ($act === 'award') {
        $cat = array_key_exists(post('category'), PRIZE_CATS) ? post('category') : ''; $sid = (int)post('student_id'); $t = line(post('title', 100)) ?: PRIZE_CATS[$cat][1] ?? ''; $note = line(post('note', 200));
        $ok = $cat && (int)qv("SELECT COUNT(*) FROM enrollments WHERE student_id=? AND cohort=?", [$sid, $cohort]);
        if (!$ok) flash('Choose a student from this cohort.', 'err');
        elseif (q1("SELECT 1 FROM prizes WHERE cohort=? AND category=? AND student_id=?", [$cohort, $cat, $sid])) flash('That student already has this prize.', 'err');
        else {
            run("INSERT INTO prizes(cohort,category,student_id,title,note,awarded_by,awarded_at) VALUES(?,?,?,?,?,?,?)", [$cohort, $cat, $sid, $t, $note, $me['name'], now()]);
            $st = q1("SELECT name,email FROM students WHERE id=?", [$sid]); log_act('student', $sid, 'Prize awarded: ' . $t . ' (' . $cohort . ')');
            learn_mail($st['email'], 'You won a prize: ' . $t, 'Congratulations, ' . explode(' ', $st['name'])[0] . '! 🏆', "You have been awarded the prize \"$t\" for $cohort." . ($note ? "\n\n$note" : '') . "\n\nWe will be in touch about how to collect it.", 'See my achievements', 'student-profile.php?tab=achievements', 'good', 'Prize');
            flash('Prize awarded and the student was emailed.');
        }
    } elseif ($act === 'declare_cohort') {
        $done = cohort_declare($cohort, post('force') === '1'); flash($done ? 'Overall winner and runner-up declared. Prizes recorded and everyone was emailed.' : 'Already declared for this cohort. Tick "Redo" to declare again.', $done ? 'ok' : 'err');
    } elseif ($act === 'remove') { run("DELETE FROM prizes WHERE id=?", [(int)post('pid')]); flash('Prize removed.'); }
    redirect('prizes.php?cohort=' . urlencode($cohort));
}
$bb = $cohort !== '' ? cohort_badge_board($cohort) : []; $ca = $cohort !== '' ? cohort_activity($cohort) : [];
$pr = $cohort !== '' ? q("SELECT p.*, s.name FROM prizes p JOIN students s ON s.id=p.student_id WHERE p.cohort=? ORDER BY p.id DESC", [$cohort]) : [];
admin_head('Cohort prizes', 'prizes'); ?>
<div class="card"><h3>End-of-cohort prizes</h3><p class="muted">Two prizes are suggested for every cohort: the student with the <b>most badges</b> (grade badges and challenge badges) and the student with the highest <b>community activity</b>. Activity points: a post is worth <?= COMMUNITY_POINTS['post'] ?>, a reply or comment <?= COMMUNITY_POINTS['reply'] ?> and a reaction <?= COMMUNITY_POINTS['reaction'] ?>. The activity % is the student's share of everything the cohort did together.</p>
<form method="get" style="display:flex;gap:10px;align-items:flex-end"><div class="f" style="margin:0"><label>Cohort</label><select name="cohort" onchange="this.form.submit()"><?php foreach ($cohorts as $c): ?><option <?= $c === $cohort ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?><?php if (!$cohorts): ?><option value="">No cohort yet</option><?php endif; ?></select></div></form></div>
<?php if ($cohort !== ''): $ob = cohort_overall_board($cohort, 10); $res = q1("SELECT * FROM cohort_results WHERE cohort=?", [$cohort]); ?>
<div class="card"><h3>🥇 Overall winner &amp; 🥈 runner-up</h3><p class="muted">Ranked on everything a student did in the cohort: <b>10 per badge</b>, <b>5 per submission</b>, <b>1 per 10% of every grade</b> and <b>community points</b>. Set the prizes on <a href="weekly.php">Weekly winners</a>. When the cohort's finish date passes, this is declared automatically (if switched on).</p>
<div class="tw"><table><thead><tr><th>#</th><th>Student</th><th class="num">Score</th><th>Breakdown</th></tr></thead><tbody><?php foreach ($ob as $i => $r): ?><tr><td><?= $i === 0 ? '🥇' : ($i === 1 ? '🥈' : $i + 1) ?></td><td><b><?= e($r['name']) ?></b></td><td class="num"><b><?= e((string)$r['score']) ?></b></td><td class="muted small"><?= e(achiever_line($r)) ?></td></tr><?php endforeach; if (!$ob) echo '<tr><td colspan="4" class="muted">No activity in this cohort yet.</td></tr>'; ?></tbody></table></div>
<form method="post" style="margin-top:12px;display:flex;gap:12px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="declare_cohort"><input type="hidden" name="cohort" value="<?= e($cohort) ?>"><?php if ($res): ?><span class="muted small">Declared <?= e(dt($res['declared_at'], 'd M Y, H:i')) ?>.</span> <label><input type="checkbox" name="force" value="1"> Redo</label><?php endif; ?><button class="btn" <?= $ob ? '' : 'disabled' ?>>Declare winner &amp; runner-up now</button></form></div>
<?php foreach (['badges' => [$bb, 'Badges'], 'community' => [$ca, 'Community activity']] as $cat => [$rows, $lab]): $lead = $rows[0] ?? null; ?>
<div class="card"><h3><?= e(PRIZE_CATS[$cat][0]) ?></h3><div class="tw"><table><thead><tr><th>#</th><th>Student</th><?php if ($cat === 'badges'): ?><th class="num">Badges</th><th class="num">From grades</th><th class="num">From challenges</th><?php else: ?><th class="num">Posts</th><th class="num">Replies</th><th class="num">Reactions</th><th class="num">Points</th><th class="num">Activity %</th><?php endif; ?></tr></thead><tbody>
<?php foreach (array_slice($rows, 0, 15) as $i => $r): ?><tr><td><?= $i + 1 ?></td><td><b><?= e($r['name']) ?></b></td>
<?php if ($cat === 'badges'): ?><td class="num"><b><?= (int)$r['badges'] ?></b></td><td class="num"><?= (int)$r['grade'] ?></td><td class="num"><?= (int)$r['challenge'] ?></td>
<?php else: ?><td class="num"><?= (int)$r['posts'] ?></td><td class="num"><?= (int)$r['replies'] ?></td><td class="num"><?= (int)$r['reactions'] ?></td><td class="num"><?= (int)$r['points'] ?></td><td class="num"><b><?= e($r['pct']) ?>%</b></td><?php endif; ?></tr>
<?php endforeach; if (!$rows) echo '<tr><td colspan="8" class="muted">Nobody in this cohort yet.</td></tr>'; ?></tbody></table></div>
<?php if ($rows): ?><form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-top:14px"><?= csrf_field() ?><input type="hidden" name="action" value="award"><input type="hidden" name="cohort" value="<?= e($cohort) ?>"><input type="hidden" name="category" value="<?= $cat ?>">
  <div class="f" style="margin:0"><label>Winner</label><select name="student_id"><?php foreach ($rows as $r): ?><option value="<?= (int)$r['student_id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
  <div class="f" style="margin:0"><label>Prize name</label><input name="title" value="<?= e(PRIZE_CATS[$cat][1]) ?>" maxlength="100"></div><div class="f" style="margin:0;flex:1;min-width:200px"><label>Note (optional)</label><input name="note" maxlength="200" placeholder="e.g. a laptop bag and ₦50,000"></div><button class="btn">🏆 Award prize</button></form><?php endif; ?></div>
<?php endforeach; ?>
<div class="card"><h3>Prizes awarded in <?= e($cohort) ?></h3><?php foreach ($pr as $p): ?><div style="display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid #eee"><span>🏆 <b><?= e($p['title']) ?></b> · <?= e($p['name']) ?> <span class="muted small">(<?= e(PRIZE_CATS[$p['category']][0] ?? $p['category']) ?>)</span><?= $p['note'] ? '<br><span class="muted small">' . e($p['note']) . '</span>' : '' ?></span>
  <form method="post" data-confirm="Remove this prize?"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="cohort" value="<?= e($cohort) ?>"><input type="hidden" name="pid" value="<?= $p['id'] ?>"><button class="btn sm ghost">Remove</button></form></div><?php endforeach; if (!$pr) echo '<p class="muted">No prizes awarded yet.</p>'; ?></div>
<?php endif; admin_foot();
