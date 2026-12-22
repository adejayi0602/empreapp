<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Partner overview | Empre Technologies'; $desc = 'Your Fellowship statistics.'; $active = 'training.php';
$p = require_partner(true); $st = partner_stats((int)$p['id']); $t = $st['total']; $sig = partner_signed((int)$p['id']);
$url = partner_fellowship_url($p);
$vis = (int)qv("SELECT COUNT(*) FROM partner_visits WHERE partner_id=?", [(int)$p['id']]); $visWeek = (int)qv("SELECT COUNT(*) FROM partner_visits WHERE partner_id=? AND visited_at>?", [(int)$p['id'], date('Y-m-d H:i:s', time() - 7 * 86400)]);
$feed = []; foreach (q("SELECT visited_at FROM partner_visits WHERE partner_id=? ORDER BY id DESC LIMIT 12", [(int)$p['id']]) as $r) $feed[] = [$r['visited_at'], '👁', 'Someone opened your Fellowship link'];
$apps = q("SELECT a.name, a.status, a.score, a.student_id, a.applied_at, COALESCE(a.updated_at, a.applied_at) upd, s.activated_at FROM sch_applicants a LEFT JOIN students s ON s.id=a.student_id WHERE a.partner_id=? AND a.status<>'Voided' ORDER BY a.id DESC LIMIT 200", [(int)$p['id']]);
foreach (array_slice($apps, 0, 15) as $r) $feed[] = [$r['upd'], '🎓', '<b>' . e($r['name']) . '</b> · ' . e(partner_stage($r)[1])];
usort($feed, fn($a, $b) => strcmp((string)$b[0], (string)$a[0])); $feed = array_slice($feed, 0, 15);
$tile = fn($n, $l) => '<div><b style="font-size:26px;display:block">' . e((string)$n) . '</b><span class="muted small">' . e($l) . '</span></div>';
$pct = fn($v) => $v === null ? '–' : $v . '%';
partner_page_start($p, 'partner-dash.php');
$todo = [];
if (!$sig) $todo[] = ['Sign the Partner Agreement', 'Until you sign, your Fellowship link is <b>inactive</b>: people who use it are <b>not linked to you</b> and will not appear in your tracker, and your points and rank cannot grow.', 'partner-agreement.php', 'Sign now'];
if (!(int)qv("SELECT COUNT(*) FROM partner_offerings WHERE partner_id=?", [(int)$p['id']])) $todo[] = ['Choose how you will support', 'You have not added an offering (fund the cohort, refer scholars or supply a study gadget). Offerings earn rank points.', 'partner-offerings.php', 'Add offering'];
if (!empty($p['disengage_req'])) $todo[] = ['Disengagement request pending', 'Your request is awaiting Empre. Editing is locked until we respond.', '', ''];
?>
<?php if ($todo): ?><div class="sd-card" style="border:2px solid #F77F00;background:#fff7ec"><h2 style="margin:0 0 6px;color:#b45f00">⚠ Important · action needed (<?= count($todo) ?>)</h2>
<?php foreach ($todo as [$tt, $td, $tl, $tb]): ?><div style="padding:10px 0;border-top:1px solid #f3d9b5;display:flex;gap:12px;justify-content:space-between;align-items:center;flex-wrap:wrap"><div style="flex:1;min-width:240px"><b><?= e($tt) ?></b><div class="small"><?= $td ?></div></div><?php if ($tl): ?><a class="btn btn-primary" href="<?= e($tl) ?>"><?= e($tb) ?></a><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
<div class="sd-card hl"><h2><?= e($p['fellowship_name']) ?></h2>
  <p class="muted">People who register for the Empre scholarship through your link are counted as your scholars. Share it anywhere.</p>
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center"><input id="flink" readonly value="<?= e($url) ?>" style="flex:1;min-width:240px;padding:12px;border:1px solid var(--line,#e7e1da);border-radius:10px;font-weight:600" onclick="this.select()">
    <button class="btn btn-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('flink').value).then(function(){this.textContent='Copied ✓'}.bind(this))">Copy link</button>
    <a class="btn btn-outline-dark" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode('Apply for the Empre Technologies Academy scholarship through ' . $p['fellowship_name'] . ': ' . $url) ?>">Share on WhatsApp</a></div>
</div>
<h2 style="margin:22px 0 10px">All cohorts together</h2>
<div class="sd-card"><div class="sd-stats"><?= $tile($vis, 'Link visits (' . $visWeek . ' this week)') . $tile($t['registered'], 'Registered through you') . $tile($t['assessed'], 'Took the assessment') . $tile($t['selected'] + $t['enrolled'], 'Selected / enrolled') . $tile($t['enrolled'], 'Now learning') . $tile($pct($t['completion']), 'Assignments done') . $tile($t['avgGrade'] === null ? '–' : $t['avgGrade'] . '%', 'Average grade') ?></div>
  <p class="muted small" style="margin:0">Under the Partner Agreement (section 7), you see applicants’ names and application dates, and summary figures. Contact details are never shared.</p></div>
<h2 style="margin:22px 0 10px">Your applicants (<?= count($apps) ?>)</h2>
<div class="sd-card"><?php if (!$apps): ?><p class="muted" style="margin:0">No one has applied through your link yet. As soon as someone does, you will see them here and follow each step.</p><?php endif; ?>
<?php foreach ($apps as $r): [$step, $lab, $steps] = partner_stage($r); ?><div class="p-app"><div class="p-app-h"><b><?= e($r['name']) ?></b><span class="muted small">Applied <?= e(dt($r['applied_at'])) ?></span></div>
  <div class="p-steps"><?php foreach ($steps as $i => [$sl, $done]): ?><div class="p-st <?= $done ? 'done' : '' ?> <?= $i + 1 === $step ? 'cur' : '' ?>"><i><?= $done ? '✓' : $i + 1 ?></i><span><?= e($sl) ?></span></div><?php endforeach; ?></div>
  <div class="small" style="margin-top:6px"><b><?= e($lab) ?></b></div></div><?php endforeach; ?></div>
<h2 style="margin:22px 0 10px">Recent activity on your link</h2>
<div class="sd-card"><?php if (!$feed): ?><p class="muted" style="margin:0">Nothing yet. When someone uses your link, it appears here.</p><?php endif; foreach ($feed as [$when, $ico, $txt]): ?><div class="p-pt"><div><?= $ico ?> <?= $txt ?></div><span class="muted small"><?= e(dt($when, 'j M, g:ia')) ?></span></div><?php endforeach; ?>
  <p class="muted small" style="margin:10px 0 0">You see each applicant’s name and the date they applied, nothing else. Their contact details and other personal information stay private, as the Partner Agreement (section 7) says.</p></div>
<h2 style="margin:22px 0 10px">By cohort</h2>
<?php if (!$st['cohorts']): ?><div class="sd-card"><p class="muted" style="margin:0">No one has registered through your Fellowship yet. Share your link to get started.</p></div>
<?php else: foreach ($st['cohorts'] as $name => $r): ?>
<div class="sd-card <?= $name === $st['current'] ? 'hl' : '' ?>"><h3><?= e($name) ?> <?= $name === $st['current'] ? '<span class="sd-pill ok">Current cohort</span>' : '' ?></h3>
  <div class="sd-stats"><?= $tile($r['registered'], 'Scholars registered') . $tile($r['assessed'], 'Assessed') . $tile($r['avgScore'] === null ? '–' : $r['avgScore'] . '%', 'Avg assessment score') . $tile($r['selected'] + $r['enrolled'], 'Selected / enrolled') . $tile($r['active'], 'Learning now') ?></div>
  <?php if ($r['active']): ?><div class="sd-prog"><div class="sd-prog-h"><span>Assignment progress</span><b><?= $pct($r['completion']) ?></b></div><div class="sd-bar"><i style="width:<?= (int)($r["completion"] ?? 0) ?>%"></i></div></div>
  <p class="muted small" style="margin:0"><?= (int)$r['subs'] ?> pieces of work submitted · <?= (int)$r['graded'] ?> graded<?= $r['avgGrade'] !== null ? ' · average grade ' . $r['avgGrade'] . '%' : '' ?></p><?php endif; ?></div>
<?php endforeach; endif; partner_page_end();
