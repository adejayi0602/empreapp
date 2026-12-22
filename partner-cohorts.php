<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Cohort reports | Empre Technologies'; $desc = 'Cohort reports for your Fellowship.'; $active = 'training.php';
$p = require_partner(true); $st = partner_stats((int)$p['id']); $t = $st['total']; $pid = (int)$p['id']; $pct = fn($v) => $v === null ? '–' : $v . '%';
$tile = fn($n, $l) => '<div><b style="font-size:26px;display:block">' . e((string)$n) . '</b><span class="muted small">' . e($l) . '</span></div>';
partner_page_start($p, 'partner-cohorts.php');
?>
<h2 class="p-h" style="margin-top:0">All cohorts together</h2>
<?php if (!$sig): ?><?= partner_locked_panel((int)qv("SELECT COUNT(*) FROM sch_applicants WHERE partner_id=? AND status<>'Voided'", [$pid])) ?><?php else: ?>
<div class="sd-card"><div class="sd-stats"><?= $tile($t['registered'], 'Registered through you') . $tile($t['assessed'], 'Took the assessment') . $tile($t['selected'] + $t['enrolled'], 'Selected / enrolled') . $tile($t['enrolled'], 'Now learning') . $tile($pct($t['completion']), 'Assignments done') . $tile($t['avgGrade'] === null ? '–' : $t['avgGrade'] . '%', 'Average grade') ?></div>
<h2 class="p-h">By cohort</h2>
<?php if (!$st['cohorts']): ?><div class="sd-card"><p class="muted" style="margin:0">No one has registered through your Fellowship yet. Share your link to get started.</p></div>
<?php else: foreach ($st['cohorts'] as $name => $r): ?>
<div class="sd-card <?= $name === $st['current'] ? 'hl' : '' ?>"><h3><?= e($name) ?> <?= $name === $st['current'] ? '<span class="sd-pill ok">Current cohort</span>' : '' ?></h3>
  <div class="sd-stats"><?= $tile($r['registered'], 'Scholars registered') . $tile($r['assessed'], 'Assessed') . $tile($r['avgScore'] === null ? '–' : $r['avgScore'] . '%', 'Avg assessment score') . $tile($r['selected'] + $r['enrolled'], 'Selected / enrolled') . $tile($r['active'], 'Learning now') ?></div>
  <?php if ($r['active']): ?><div class="sd-prog"><div class="sd-prog-h"><span>Assignment progress</span><b><?= $pct($r['completion']) ?></b></div><div class="sd-bar"><i style="width:<?= (int)($r["completion"] ?? 0) ?>%"></i></div></div>
  <p class="muted small" style="margin:0"><?= (int)$r['subs'] ?> pieces of work submitted · <?= (int)$r['graded'] ?> graded<?= $r['avgGrade'] !== null ? ' · average grade ' . $r['avgGrade'] . '%' : '' ?></p><?php endif; ?></div>
<?php endforeach; endif; endif; partner_page_end();
