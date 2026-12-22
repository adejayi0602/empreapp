<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'My partner profile | Empre Technologies'; $desc = 'Your partner profile.'; $active = 'training.php';
$p = require_partner(); $pid = (int)$p['id']; $pf = partner_profile($pid); $sig = partner_signed($pid);
$H = fn($k) => q("SELECT * FROM partner_history WHERE partner_id=? AND kind=? ORDER BY COALESCE(NULLIF(from_year,''),'0') DESC, id DESC", [$pid, $k]);
$rank = $p['rank_current'] ?: 'associate'; $hon = (string)$p['rank_override'] !== '' && $p['rank_override'] === $rank;
$offers = (int)qv("SELECT COUNT(*) FROM partner_offerings WHERE partner_id=? AND status IN ('Confirmed','Received')", [$pid]);
$given = (float)qv("SELECT COALESCE(SUM(amount),0) FROM partner_offerings WHERE partner_id=? AND kind='fund' AND status IN ('Confirmed','Received')", [$pid]);
$row = fn($l, $v) => $v === '' || $v === null ? '' : '<dt>' . e($l) . '</dt><dd>' . $v . '</dd>';
partner_page_start($p, 'partner-me.php');
?>
<div class="p-cover"><?= partner_photo_html($p, 128) ?><div style="flex:1;min-width:240px"><?= partner_rank_badge($rank, $hon) ?>
  <h2><?= e($p['name']) ?></h2><p><b><?= e(PARTNER_TYPES[$p['partner_type']] ?? 'Partner') ?></b><?= $pf['title'] ? ' · ' . e($pf['title']) : '' ?> · <?= e($pf['entity']) ?></p>
  <p><?= e($p['fellowship_name']) ?> · Partner since <?= e(dt($p['approved_at'] ?: $p['created_at'])) ?><?= $pf['city'] || $pf['country'] ? ' · ' . e(trim($pf['city'] . ', ' . $pf['country'], ', ')) : '' ?></p>
  <?php if ($pf['bio']): ?><p style="max-width:640px"><?= nl2br(e($pf['bio'])) ?></p><?php endif; ?></div>
  <?php if (partner_can_edit($p)): ?><a class="btn btn-outline-dark" style="background:#fff" href="partner-profile.php">Edit profile</a><?php endif; ?></div>
<div class="sd-stats" style="margin:18px 0 0"><div><b><?= e(partner_rank_label($rank)) ?></b><span class="muted small">Rank</span></div><div><b><?= (int)$p['rank_points'] ?></b><span class="muted small">Partner points</span></div><div><b><?= $offers ?></b><span class="muted small">Confirmed offerings</span></div><div><b><?= $given > 0 ? e(money($given)) : '–' ?></b><span class="muted small">Contributed</span></div></div>
<div class="sd-grid" style="margin-top:18px">
  <div class="sd-card"><h2>About</h2><dl class="sd-kv"><?= $row('Partner ID', '<b>' . e($p['code']) . '</b>') . $row('Contact person', e($p['contact_name'])) . $row('Email', e($p['email'])) . $row('Phone', e($p['phone'])) . $row('Registration no.', e($pf['reg_no'])) . $row('Address', e($pf['address'])) . $row('Website', $pf['website'] ? '<a href="' . e($pf['website']) . '" target="_blank" rel="noopener nofollow">' . e($pf['website']) . '</a>' : '') . $row('LinkedIn', $pf['linkedin'] ? '<a href="' . e($pf['linkedin']) . '" target="_blank" rel="noopener nofollow">' . e($pf['linkedin']) . '</a>' : '') . $row('Fellowship link', e(partner_fellowship_url($p))) ?></dl></div>
  <div class="sd-card"><h2>Partnership</h2><dl class="sd-kv"><?= $row('Status', e(PARTNER_STATUS[$p['status']] ?? '')) . $row('Agreement', $sig ? 'Signed ' . e(dt($sig['signed_at'])) . ' · <a href="partner-agreement.php">open</a>' : '<a href="partner-agreement.php">Not signed yet</a>') . $row('Account security', $p['totp_enabled'] ? 'Two-step sign-in is on' : 'Two-step sign-in is off · <a href="partner-profile.php?tab=security">turn it on</a>') ?></dl></div></div>
<?php foreach (['education' => 'Education history', 'work' => 'Work history', 'fellowship' => 'Previous fellowships'] as $k => $lab): $rows = $H($k); if (!$rows) continue; ?>
<div class="sd-card"><h2><?= e($lab) ?></h2><?php foreach ($rows as $r): ?><div class="sd-row"><div><b><?= e($r['title']) ?></b><?= $r['org'] ? ' · ' . e($r['org']) : '' ?><br><span class="muted small"><?= e(trim($r['from_year'] . ($r['to_year'] ? ' – ' . $r['to_year'] : ($r['from_year'] ? ' – present' : '')))) ?><?= $r['note'] ? ' · ' . e($r['note']) : '' ?></span></div></div><?php endforeach; ?></div>
<?php endforeach; partner_page_end();
