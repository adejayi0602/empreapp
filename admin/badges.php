<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
$nStudents = max(1, (int)qv("SELECT COUNT(*) FROM students"));
admin_head('Badge catalogue', 'badges');
$row = function (array $b, string $howto, int $holders) use ($nStudents) { [$rl, $rc] = badge_rarity($holders, $nStudents); return '<div style="display:flex;gap:14px;align-items:center;border-top:1px solid #eee;padding:10px 0"><div style="width:130px;flex:none">' . medal_html($b, true, '', '') . '</div><div style="flex:1"><b>' . e($b['name']) . '</b><br><span class="muted small">' . e($howto) . '</span></div><div class="num" style="text-align:right"><b>' . $holders . '</b> student' . ($holders === 1 ? '' : 's') . '<br><span class="medal"><span class="rar ' . $rc . '" style="display:inline-block">' . e($rl) . '</span></span></div></div>'; };
?>
<div class="card"><h3>One uniform badge system</h3><p class="muted" style="margin:0">Every badge looks the same and is earned the same way: automatically for grades, course activity and community activity, and through challenges for everything else. <b>Rarity</b> shows how few students hold a badge: Common (40% or more of students), Rare (10–40%), Epic (under 10%).</p></div>
<div class="card"><h3>🎯 Grades <span class="muted small">· earned for every graded assignment or assessment</span></h3>
<?php foreach (array_reverse(BADGE_BANDS, true) as $min => $b) echo $row(['name' => $b[0], 'emoji' => $b[1], 'category' => 'grade', 'kind' => 'grade'], $min === 100 ? 'Score 100%' : 'Score ' . $min . '–' . ($min + 9) . '%', (int)qv("SELECT COUNT(DISTINCT student_id) FROM badges WHERE kind='grade' AND name=?", [$b[0]])); ?></div>
<?php foreach (['course' => 'Course activities', 'community' => 'Community'] as $ck => $lab): ?><div class="card"><h3><?= $ck === 'course' ? '📚' : '💬' ?> <?= e($lab) ?></h3>
<?php foreach (BADGE_CATALOG as $code => $c) if ($c[0] === $ck) echo $row(['name' => $c[1], 'emoji' => $c[2], 'category' => $ck, 'kind' => 'activity'], $c[3], badge_holders('code', $code)); ?></div><?php endforeach; ?>
<div class="card"><h3>🌈 Challenge badges <span class="muted small">· each challenge has its own unique badge</span></h3>
<?php $any = false; foreach (q("SELECT * FROM challenges WHERE status='live' ORDER BY id DESC") as $c) { if (!can_review_challenge($c)) continue; $any = true; echo $row(['name' => $c['badge_name'] ?: $c['title'], 'emoji' => $c['badge_emoji'], 'category' => 'challenge', 'kind' => 'challenge', 'challenge_id' => $c['id']], ($c['category'] ?: 'Course') . ': ' . $c['title'], badge_holders('challenge', (string)$c['id'])); }
if (!$any) echo '<p class="muted">No challenges yet. <a href="challenges.php">Create one</a>.</p>'; ?></div>
<?php admin_foot();
