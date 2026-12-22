<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Link activity | Empre Technologies'; $desc = 'Activity on your Fellowship link.'; $active = 'training.php';
$p = require_partner(true); $st = partner_stats((int)$p['id']); $t = $st['total']; $sig = partner_signed((int)$p['id']);
$url = partner_fellowship_url($p);
$pid = (int)$p['id']; $feed = [];
foreach (q("SELECT visited_at FROM partner_visits WHERE partner_id=? ORDER BY id DESC LIMIT 40", [$pid]) as $r) $feed[] = [$r['visited_at'], '👁', 'Someone opened your Fellowship link'];
if ($sig) foreach (array_slice(partner_apps($pid), 0, 40) as $r) $feed[] = [$r['upd'], '🎓', '<b>' . e($r['name']) . '</b> · ' . e(partner_stage($r)[1])];
usort($feed, fn($a, $b) => strcmp((string)$b[0], (string)$a[0])); $feed = array_slice($feed, 0, 40);
$days = []; for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', time() - $i * 86400)] = 0;
foreach (q("SELECT substr(visited_at,1,10) d, COUNT(*) n FROM partner_visits WHERE partner_id=? AND visited_at>=? GROUP BY d", [$pid, array_key_first($days) . ' 00:00:00']) as $r) if (isset($days[$r['d']])) $days[$r['d']] = (int)$r['n'];
$mx = max(1, max($days));
partner_page_start($p, 'partner-activity.php');
?>
<h2 class="p-h" style="margin-top:0">Visits in the last 14 days</h2>
<div class="sd-card"><div class="p-bars"><?php foreach ($days as $d => $n): ?><div title="<?= e(dt($d)) ?>: <?= $n ?>"><i style="height:<?= max(3, (int)($n / $mx * 100)) ?>%"></i><span><?= e(date('j', strtotime($d))) ?></span></div><?php endforeach; ?></div><p class="muted small" style="margin:8px 0 0">Each person is counted once per day. Bots are excluded.</p></div>
<h2 class="p-h">Recent activity</h2>
<div class="sd-card"><?php if (!$feed): ?><p class="muted" style="margin:0">Nothing yet. When someone uses your link, it appears here.</p><?php endif; foreach ($feed as [$when, $ico, $txt]): ?><div class="p-pt"><div><?= $ico ?> <?= $txt ?></div><span class="muted small"><?= e(dt($when, 'd M, H:i')) ?></span></div><?php endforeach; ?></div>
<?php if (!$sig): ?><p class="muted small">Applicant activity appears here after you <a href="partner-agreement.php">sign the agreement</a>.</p><?php endif; ?>
<?php partner_page_end();
