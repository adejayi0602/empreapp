<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Rank and benefits | Empre Technologies'; $desc = 'Your partner rank and benefits.'; $active = 'training.php';
$p = require_partner(true); $pid = (int)$p['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $b = q1("SELECT * FROM partner_benefits WHERE id=? AND partner_id=?", [(int)post('id', 10), $pid]);
    if ($b && $b['status'] === 'Offered' && post('action', 10) === 'claim') {
        if (!partner_signed($pid)) flash('Please sign the Partner Agreement first. Benefits can only be claimed by partners who have signed.', 'err');
        elseif ($b['expires_on'] && $b['expires_on'] < date('Y-m-d')) flash('Sorry, this benefit has expired. Please contact Empre.', 'err');
        elseif (mb_strlen(trim(post('note', 500))) < 3) flash('Tell us how you would like to receive it.', 'err');
        else { run("UPDATE partner_benefits SET status='Claimed', claim_note=?, claimed_at=? WHERE id=?", [trim(post('note', 500)), now(), (int)$b['id']]); log_act('partner', $pid, 'Claimed benefit: ' . $b['title']);
            partner_notify_admins('Partner claimed a benefit: ' . $p['name'], "{$p['name']} claimed “{$b['title']}”.\n\nTheir note: " . trim(post('note', 500)) . "\n\nOpen: " . site_url('admin/partners.php?id=' . $pid)); flash('Claimed. The Empre team will be in touch to deliver it.'); }
    }
    redirect('partner-rank.php');
}
$calc = partner_rank_refresh($pid, false); $p = q1("SELECT * FROM partners WHERE id=?", [$pid]); $rank = $p['rank_current'] ?: 'associate'; $next = partner_rank_next($rank, $calc['total']); $hon = (string)$p['rank_override'] !== '' && $p['rank_override'] === $rank;
$bens = q("SELECT * FROM partner_benefits WHERE partner_id=? ORDER BY CASE status WHEN 'Offered' THEN 0 WHEN 'Claimed' THEN 1 ELSE 2 END, id DESC", [$pid]); $log = q("SELECT * FROM partner_rank_log WHERE partner_id=? ORDER BY id DESC LIMIT 8", [$pid]);
$can = !partner_viewas();
partner_page_start($p, 'partner-rank.php');
?>
<div class="sd-card hl"><div style="display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;align-items:center"><div><p class="muted small" style="margin:0">Your rank</p><div style="font-size:34px;font-weight:800;margin:2px 0"><?= PARTNER_RANKS[$rank][2] ?> <?= e(partner_rank_label($rank)) ?> Partner</div><?= $hon ? '<span class="sd-pill ok">Honoured by Empre</span>' : '' ?></div>
  <div style="text-align:right"><div style="font-size:34px;font-weight:800"><?= (int)$calc['total'] ?></div><span class="muted small">partner points</span></div></div>
  <?php if ($next): ?><div class="sd-prog"><div class="sd-prog-h"><span>Next: <b><?= e(partner_rank_label($next['rank'])) ?></b> at <?= (int)$next['need'] ?> points</span><b><?= (int)$next['left'] ?> to go</b></div><div class="sd-bar"><i style="width:<?= (int)$next['pct'] ?>%"></i></div></div><?php else: ?><p style="margin:12px 0 0"><b>You have reached our highest rank. Thank you.</b></p><?php endif; ?></div>
<div class="p-ladder" style="margin:18px 0"><?php $i = 0; $ri = partner_rank_index($rank); foreach (PARTNER_RANKS as $k => $d): ?><div class="p-step <?= $k === $rank ? 'on' : (partner_rank_index($k) < $ri ? 'done' : '') ?>" style="--rc:<?= $d[3] ?>"><div class="e"><?= $d[2] ?></div><b><?= e($d[0]) ?></b><span class="muted small"><?= $k === 'associate' ? 'Everyone starts here' : partner_rank_threshold($k) . ' points' ?></span></div><?php endforeach; ?></div>
<div class="sd-grid"><div class="sd-card"><h2>How your points add up</h2>
  <?php foreach (PARTNER_CRITERIA as $k => [$lab, $how, $cap]): ?><div class="p-pt"><div><b><?= e($lab) ?></b><br><span class="muted small"><?= e($how) ?><?= $cap ? ' (up to ' . $cap . ')' : '' ?></span></div><b style="font-size:20px"><?= (int)$calc['parts'][$k] ?></b></div><?php endforeach; ?>
  <p class="muted small" style="margin:10px 0 0">Ranks update on their own as your points grow. Empre may also honour a partner with a rank for outstanding support.</p></div>
<div class="sd-card"><h2>Rank history</h2><?php if (!$log): ?><p class="muted">Your journey starts as an Associate.</p><?php endif; foreach ($log as $l): ?><div class="p-pt"><div><b><?= e(partner_rank_label($l['from_rank'])) ?> → <?= e(partner_rank_label($l['to_rank'])) ?></b><br><span class="muted small"><?= e($l['why']) ?></span></div><span class="muted small"><?= e(dt($l['created_at'])) ?></span></div><?php endforeach; ?></div></div>
<div class="sd-card"><h2>🎁 My benefits</h2><p class="muted">Empre prepares packages for partners when they are due: cash, gifts, travel and more. We email you when one is waiting, and you claim it here.</p>
<?php if (!$bens): ?><p class="muted">Nothing here yet. Keep going, your next benefit may be close.</p><?php endif; foreach ($bens as $b): ?>
  <div style="border:1px solid var(--line,#e7e1da);border-radius:14px;padding:16px;margin:10px 0"><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><div><b><?= e($b['title']) ?></b> <span class="sd-pill <?= $b['status'] === 'Fulfilled' ? 'ok' : ($b['status'] === 'Offered' ? 'warn' : '') ?>"><?= e($b['status'] === 'Offered' ? 'Ready to claim' : $b['status']) ?></span><br><span class="muted small"><?= e($b['kind']) ?><?= $b['value'] ? ' · ' . e($b['value']) : '' ?><?= $b['expires_on'] && $b['status'] === 'Offered' ? ' · claim by ' . e(dt($b['expires_on'])) : '' ?></span></div></div>
    <?php if ($b['details']): ?><p style="margin:8px 0 0"><?= nl2br(e($b['details'])) ?></p><?php endif; ?>
    <?php if ($b['status'] === 'Offered' && $can && !partner_signed($pid)): ?><p class="sd-lock" style="margin-top:10px">🔒 To claim this benefit you must first <a href="partner-agreement.php"><b>sign the Partner Agreement</b></a>.</p>
    <?php elseif ($b['status'] === 'Offered' && $can && (!$b['expires_on'] || $b['expires_on'] >= date('Y-m-d'))): ?><form method="post" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="action" value="claim"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><div class="field"><label>How would you like to receive it? <small class="muted">(delivery address, preferred date, or a note. Please do not type card or account numbers here, we will contact you.)</small></label><textarea name="note" maxlength="500" style="min-height:70px" required></textarea></div><button class="btn btn-primary">Claim this benefit</button></form>
    <?php elseif ($b['claim_note']): ?><p class="muted small" style="margin:8px 0 0">Your note: <?= e($b['claim_note']) ?></p><?php endif; ?>
    <?php if ($b['admin_note']): ?><p class="small" style="margin:6px 0 0"><b>Empre:</b> <?= e($b['admin_note']) ?></p><?php endif; ?></div><?php endforeach; ?></div>
<?php partner_page_end();
