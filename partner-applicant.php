<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Applicant | Empre Technologies'; $desc = 'Applicant journey.'; $active = 'training.php';
$p = require_partner(true); $st = partner_stats((int)$p['id']); $t = $st['total']; $sig = partner_signed((int)$p['id']);
$url = partner_fellowship_url($p);
$pid = (int)$p['id'];
$a = null; foreach (partner_apps($pid) as $r) if ((int)$r['id'] === (int)($_GET['id'] ?? 0)) { $a = $r; break; }
if (!$a) { http_response_code(404); header('Location: /partner-applicants'); exit; }
[$step, $lab] = partner_stage($a); $j = partner_journey($a);
partner_page_start($p, 'partner-applicants.php');
?>
<p><a href="partner-applicants.php">← All applicants</a></p>
<div class="sd-card hl"><h2 style="margin:0 0 4px"><?= e($a['name']) ?></h2>
  <p class="muted" style="margin:0 0 10px"><?= e($a['ctitle'] ?: 'Scholarship course') ?> · applied <?= e(dt($a['applied_at'])) ?> · via <?= e($p['fellowship_name']) ?></p>
  <span class="p-st-pill s<?= $step ?>"><?= e($lab) ?></span></div>
<h2 class="p-h">Journey <?= tip('Each step shows the date it was reached. Steps still ahead are greyed out. Contact details and scores are never shared with partners.') ?></h2>
<div class="sd-card"><ul class="p-tl"><?php foreach ($j as [$l, $done, $d, $note]): ?><li class="<?= $done ? 'done' : '' ?>"><i><?= $done ? '✓' : '·' ?></i><div><b><?= e($l) ?></b><?= $note ? '<div class="small">' . e($note) . '</div>' : '' ?></div><span class="d small"><?= $done ? ($d ? e(dt($d)) : 'Done') : 'Not yet' ?></span></li><?php endforeach; ?></ul></div>
<?php partner_page_end();
