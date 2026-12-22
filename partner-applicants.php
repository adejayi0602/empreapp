<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Applicants | Empre Technologies'; $desc = 'Applicants who came through your link.'; $active = 'training.php';
$p = require_partner(true); $st = partner_stats((int)$p['id']); $t = $st['total']; $sig = partner_signed((int)$p['id']);
$url = partner_fellowship_url($p);
$pid = (int)$p['id']; $apps = partner_apps($pid);
$f = (string)($_GET['stage'] ?? ''); $q = trim((string)($_GET['q'] ?? ''));
$cnt = [0, 0, 0, 0, 0, 0]; foreach ($apps as $r) { $cnt[0]++; $cnt[partner_stage($r)[0]]++; }
$tabs = ['' => ['All', $cnt[0]], '1' => ['Registered', $cnt[1]], '2' => ['Assessed', $cnt[2]], '3' => ['Invited', $cnt[3]], '4' => ['Enrolled', $cnt[4]], '5' => ['Active', $cnt[5]]];
$show = array_values(array_filter($apps, fn($r) => ($f === '' || (string)partner_stage($r)[0] === $f) && ($q === '' || stripos($r['name'], $q) !== false)));
partner_page_start($p, 'partner-applicants.php');
?>
<h2 class="p-h" style="margin-top:0">Your applicants</h2>
<?php if (!$sig): ?><?= partner_locked_panel(count($apps)) ?><?php else: ?>
<div class="p-pills"><?php foreach ($tabs as $k => [$l, $n]): ?><a href="?stage=<?= $k ?>" class="<?= (string)$f === (string)$k ? 'on' : '' ?>"><?= e($l) ?> <i><?= $n ?></i></a><?php endforeach; ?></div>
<form method="get" style="margin:12px 0"><input type="hidden" name="stage" value="<?= e($f) ?>"><input name="q" value="<?= e($q) ?>" placeholder="Search by name" style="padding:10px 12px;border:1px solid #e7e1da;border-radius:10px;font:inherit;min-width:240px"> <button class="btn btn-outline-dark">Search</button></form>
<div class="sd-card"><?php if (!$show): ?><p class="muted" style="margin:0"><?= $apps ? 'No applicants match this filter.' : 'No one has applied through your link yet.' ?></p><?php endif; ?><?= partner_tracker_html($show) ?></div>
<p class="muted small">Stages: <b>Registered</b> (signed up) → <b>Assessed</b> (took the assessment) → <b>Invited</b> (selected to enrol) → <b>Enrolled</b> (account created) → <b>Active</b> (application fee confirmed). Names, dates and stages only.</p><?php endif; ?>
<?php partner_page_end();
