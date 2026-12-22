<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Partner overview | Empre Technologies'; $desc = 'Your Fellowship statistics.'; $active = 'training.php';
$p = require_partner(true); $st = partner_stats((int)$p['id']); $t = $st['total']; $sig = partner_signed((int)$p['id']);
$url = partner_fellowship_url($p);
$tile = fn($n, $l) => '<div><b style="font-size:26px;display:block">' . e((string)$n) . '</b><span class="muted small">' . e($l) . '</span></div>';
$pct = fn($v) => $v === null ? '–' : $v . '%';
partner_page_start($p, 'partner-dash.php');
?>
<div class="sd-card hl"><h2><?= e($p['fellowship_name']) ?></h2>
  <p class="muted">People who register for the Empre scholarship through your link are counted as your scholars. Share it anywhere.</p>
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center"><input id="flink" readonly value="<?= e($url) ?>" style="flex:1;min-width:240px;padding:12px;border:1px solid var(--line,#e7e1da);border-radius:10px;font-weight:600" onclick="this.select()">
    <button class="btn btn-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('flink').value).then(function(){this.textContent='Copied ✓'}.bind(this))">Copy link</button>
    <a class="btn btn-outline-dark" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode('Apply for the Empre Technologies Academy scholarship through ' . $p['fellowship_name'] . ': ' . $url) ?>">Share on WhatsApp</a></div>
  <?php if (!$sig): ?><p class="sd-lock" style="margin-top:14px">You have not signed the Partner Agreement yet. Your link only starts counting scholars once you have signed. <a href="partner-agreement.php"><b>Sign now</b></a></p><?php endif; ?></div>
<h2 style="margin:22px 0 10px">All cohorts together</h2>
<div class="sd-card"><div class="sd-stats"><?= $tile($t['registered'], 'Registered through you') . $tile($t['assessed'], 'Took the assessment') . $tile($t['selected'] + $t['enrolled'], 'Selected / enrolled') . $tile($t['enrolled'], 'Now learning') . $tile($pct($t['completion']), 'Assignments done') . $tile($t['avgGrade'] === null ? '–' : $t['avgGrade'] . '%', 'Average grade') ?></div>
  <p class="muted small" style="margin:0">Figures are summaries only. In line with the Partner Agreement (section 7), Empre does not share individual scholar details.</p></div>
<h2 style="margin:22px 0 10px">By cohort</h2>
<?php if (!$st['cohorts']): ?><div class="sd-card"><p class="muted" style="margin:0">No one has registered through your Fellowship yet. Share your link to get started.</p></div>
<?php else: foreach ($st['cohorts'] as $name => $r): ?>
<div class="sd-card <?= $name === $st['current'] ? 'hl' : '' ?>"><h3><?= e($name) ?> <?= $name === $st['current'] ? '<span class="sd-pill ok">Current cohort</span>' : '' ?></h3>
  <div class="sd-stats"><?= $tile($r['registered'], 'Scholars registered') . $tile($r['assessed'], 'Assessed') . $tile($r['avgScore'] === null ? '–' : $r['avgScore'] . '%', 'Avg assessment score') . $tile($r['selected'] + $r['enrolled'], 'Selected / enrolled') . $tile($r['active'], 'Learning now') ?></div>
  <?php if ($r['active']): ?><div class="sd-prog"><div class="sd-prog-h"><span>Assignment progress</span><b><?= $pct($r['completion']) ?></b></div><div class="sd-bar"><i style="width:<?= (int)($r["completion"] ?? 0) ?>%"></i></div></div>
  <p class="muted small" style="margin:0"><?= (int)$r['subs'] ?> pieces of work submitted · <?= (int)$r['graded'] ?> graded<?= $r['avgGrade'] !== null ? ' · average grade ' . $r['avgGrade'] . '%' : '' ?></p><?php endif; ?></div>
<?php endforeach; endif; partner_page_end();
