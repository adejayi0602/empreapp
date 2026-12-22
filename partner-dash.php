<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Partner overview | Empre Technologies'; $desc = 'Your Fellowship statistics.'; $active = 'training.php';
$p = require_partner(true); $st = partner_stats((int)$p['id']); $t = $st['total']; $sig = partner_signed((int)$p['id']);
$url = partner_fellowship_url($p);
$pid = (int)$p['id']; $vis = (int)qv("SELECT COUNT(*) FROM partner_visits WHERE partner_id=?", [$pid]);
$visWeek = (int)qv("SELECT COUNT(*) FROM partner_visits WHERE partner_id=? AND visited_at>?", [$pid, date('Y-m-d H:i:s', time() - 7 * 86400)]);
$apps = partner_apps($pid); $nApps = count($apps); $c = ['reg' => $nApps, 'ass' => 0, 'inv' => 0, 'enr' => 0, 'act' => 0];
foreach ($apps as $r) { $stp = partner_stage($r)[0]; if ($stp >= 2) $c['ass']++; if ($stp >= 3) $c['inv']++; if ($stp >= 4) $c['enr']++; if ($stp >= 5) $c['act']++; }
$tile = fn($n, $l, $ico = '') => '<div class="p-tile"><span class="p-ico">' . $ico . '</span><b>' . e((string)$n) . '</b><span>' . e($l) . '</span></div>';
$todo = [];
if (!$sig) $todo[] = ['Sign the Partner Agreement', 'Until you sign, your applicants stay <b>hidden</b> from you and do <b>not earn you points or rank</b>. Everyone who uses your link is still recorded against your Partner ID, so nobody is lost.', 'partner-agreement.php', 'Sign now'];
if (!(int)qv("SELECT COUNT(*) FROM partner_offerings WHERE partner_id=?", [$pid])) $todo[] = ['Choose how you will support', 'You have not added an offering (fund the cohort, refer scholars or supply a study gadget). Offerings earn rank points.', 'partner-offerings.php', 'Add offering'];
if (!empty($p['disengage_req'])) $todo[] = ['Disengagement request pending', 'Your request is awaiting Empre. Editing is locked until we respond.', '', ''];
partner_page_start($p, 'partner-dash.php');
?>
<?php if ($todo): ?><div class="p-imp"><h2>⚠ Important · action needed (<?= count($todo) ?>)</h2>
<?php foreach ($todo as [$tt, $td, $tl, $tb]): ?><div class="p-imp-r"><div><b><?= e($tt) ?></b><div class="small"><?= $td ?></div></div><?php if ($tl): ?><a class="btn btn-primary" href="<?= e($tl) ?>"><?= e($tb) ?></a><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
<div class="sd-card hl"><h2 style="margin-top:0"><?= e($p['fellowship_name']) ?></h2>
  <p class="muted">Anyone who registers for the Empre scholarship through your link is linked to your Partner ID. Share it anywhere.</p>
  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center"><input id="flink" readonly value="<?= e($url) ?>" style="flex:1;min-width:240px;padding:12px;border:1px solid #e7e1da;border-radius:10px;font:inherit;background:#fff">
    <button class="btn btn-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('flink').value).then(function(){this.textContent='Copied ✓'}.bind(this))">Copy link</button>
    <a class="btn btn-outline-dark" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode('Apply for the Empre Technologies Academy scholarship through ' . $p['fellowship_name'] . ': ' . $url) ?>">Share on WhatsApp</a></div>
  <p class="muted small" style="margin:10px 0 0">Your Partner ID: <b><?= e($p['code']) ?></b></p></div>
<h2 class="p-h">At a glance</h2>
<?php if ($sig): ?><div class="p-tiles"><?= $tile($vis, 'Link visits · ' . $visWeek . ' this week', '👁') . $tile($c['reg'], 'Registered', '📝') . $tile($c['ass'], 'Assessed', '🧪') . $tile($c['inv'], 'Invited', '✉️') . $tile($c['enr'], 'Enrolled', '🎓') . $tile($c['act'], 'Active learners', '✅') ?></div>
<h2 class="p-h">Latest applicants <a class="small" href="partner-applicants.php" style="font-weight:600;margin-left:8px">See all →</a></h2>
<div class="sd-card"><?php if (!$apps): ?><p class="muted" style="margin:0">No one has applied through your link yet. As soon as someone does, you can follow every step here.</p><?php endif; ?><?= partner_tracker_html(array_slice($apps, 0, 3)) ?></div>
<?php else: ?><div class="p-tiles"><?= $tile($vis, 'Link visits · ' . $visWeek . ' this week', '👁') . $tile('🔒', 'Registered', '📝') . $tile('🔒', 'Assessed', '🧪') . $tile('🔒', 'Invited', '✉️') ?></div><?= partner_locked_panel($nApps) ?><?php endif; ?>
<p class="muted small" style="margin-top:16px">Under the Partner Agreement (section 7) you see each applicant’s name, application date and stage. Contact details are never shared.</p>
<?php partner_page_end();
