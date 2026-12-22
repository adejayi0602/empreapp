<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('partners.manage');
$me = admin_user(); $id = (int)($_GET['id'] ?? 0);
if ($id && isset($_GET['exit'])) { unset($_SESSION['partner']); redirect('partners.php?id=' . $id); }
if ($id && isset($_GET['viewas'])) {
    $pp = q1("SELECT id FROM partners WHERE id=?", [$id]); if (!$pp) redirect('partners.php');
    $_SESSION['partner'] = ['id' => $id, 'viewas' => (int)$me['id']]; log_act('partner', $id, $me['name'] . ' opened the portal as this partner'); redirect('../partner-dash.php');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 20); $id = (int)post('id', 10);
    if ($act === 'bulk') {   // one package for every approved partner at or above a rank
        $min = post('minrank', 10); $d = ['kind' => in_array(post('kind', 30), PARTNER_BENEFIT_KINDS, true) ? post('kind', 30) : 'Other', 'title' => line(post('title', 120)), 'details' => trim(post('details', 600)), 'value' => line(post('value', 80)), 'expires_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', post('expires_on', 10)) ? post('expires_on', 10) : ''];
        if (!isset(PARTNER_RANKS[$min]) || mb_strlen($d['title']) < 3) { flash('Choose a rank and give the package a title.', 'err'); redirect('partners.php?status=approved'); }
        $n = 0; foreach (q("SELECT id FROM partners WHERE status='approved'") as $r) { if (partner_rank_index(partner_rank_refresh((int)$r['id'], false)['rank'] ?? 'associate') >= partner_rank_index($min)) { partner_benefit_create((int)$r['id'], $d, $me['name']); $n++; } }
        flash("Package created for $n partner" . ($n === 1 ? '' : 's') . ' and each was emailed.'); redirect('partners.php?status=approved');
    }
    if ($act === 'rankset') {
        if (!is_super()) { flash('Only a Super Admin can change the rank thresholds.', 'err'); redirect('partners.php?status=approved'); }
        foreach (['master', 'silver', 'gold'] as $k) { $v = post('t_' . $k, 5); if (ctype_digit($v) && (int)$v > 0) save_setting('prank_' . $k, $v); }
        flash('Rank thresholds saved.'); redirect('partners.php?status=approved');
    }
    $p = q1("SELECT * FROM partners WHERE id=?", [$id]); if (!$p) redirect('partners.php');
    $note = trim(post('note', 400)); $to = 'partners.php?id=' . $id;
    switch ($act) {
    case 'approve': partner_approve($id, $me['name']); flash($p['name'] . ' approved and emailed.'); break;
    case 'decline': run("UPDATE partners SET status='terminated', updated_at=? WHERE id=?", [now(), $id]); log_act('partner', $id, 'Declined by ' . $me['name']); partner_mail($p['email'], 'Your Empre partner application', 'About your application', "Thank you for your interest in partnering with Empre Technologies. We are not able to approve your application at this time." . ($note ? "\n\n$note" : '') . "\n\nYou are welcome to contact us if you have questions."); flash('Application declined and the partner was emailed.'); break;
    case 'suspend': run("UPDATE partners SET status='suspended', updated_at=? WHERE id=?", [now(), $id]); log_act('partner', $id, 'Suspended by ' . $me['name']); flash('Partner suspended. They cannot sign in, and their Fellowship link stops counting.'); break;
    case 'reinstate': run("UPDATE partners SET status='approved', disengage_req=0, updated_at=? WHERE id=?", [now(), $id]); log_act('partner', $id, 'Reinstated by ' . $me['name']); flash('Partner reinstated.'); break;
    case 'disengage_ok': run("UPDATE partners SET status='disengaged', disengage_req=0, updated_at=? WHERE id=?", [now(), $id]); run("UPDATE partner_agreements SET voided_at=?, void_reason='Partner disengaged' WHERE partner_id=? AND voided_at IS NULL", [now(), $id]);
        log_act('partner', $id, 'Disengagement confirmed by ' . $me['name']); partner_mail($p['email'], 'Your disengagement is confirmed', 'Disengagement confirmed', "As you asked, we have ended your partnership with Empre Technologies Academy. Thank you for what you have done for our scholars." . ($note ? "\n\n$note" : '')); flash('Disengagement confirmed. The agreement was ended.'); break;
    case 'disengage_no': run("UPDATE partners SET disengage_req=0, updated_at=? WHERE id=?", [now(), $id]); flash('Request set aside. The partner can edit their profile again.'); break;
    case 'terminate': run("UPDATE partners SET status='terminated', updated_at=? WHERE id=?", [now(), $id]); run("UPDATE partner_agreements SET voided_at=?, void_reason=? WHERE partner_id=? AND voided_at IS NULL", [now(), $note ?: 'Ended by Empre', $id]);
        log_act('partner', $id, 'Agreement terminated by ' . $me['name']); partner_mail($p['email'], 'Your partnership agreement has ended', 'Agreement ended', "Empre Technologies has ended the Scholarship Partnership Agreement with {$p['name']}." . ($note ? "\n\nReason: $note" : '') . "\n\nPlease contact us if you have questions."); flash('Agreement terminated. The partner can no longer sign in.'); break;
    case 'save':
        $em = strtolower(line(post('email', 150)));
        if (!filter_var($em, FILTER_VALIDATE_EMAIL)) flash('Enter a valid email.', 'err');
        elseif (q1("SELECT 1 FROM partners WHERE lower(email)=? AND id<>?", [$em, $id])) flash('Another partner already uses that email.', 'err');
        else { $nm = line(post('name', 120)); run("UPDATE partners SET name=?, fellowship_name=?, contact_name=?, email=?, phone=?, admin_note=?, updated_at=? WHERE id=?", [$nm, $nm . ' Fellowship', line(post('contact_name', 100)), $em, line(post('phone', 30)), trim(post('admin_note', 600)), now(), $id]); flash('Saved.'); }
        break;
    case 'clearflag': run("UPDATE partners SET id_flag='' WHERE id=?", [$id]); flash('Identity flag cleared.'); break;
    case 'mfa_reset': mfa_disable('partners', $id); flash('Two-step sign-in was turned off for this partner.'); break;
    case 'offer':
        $oid = (int)post('oid', 10); $st = post('ostatus', 12); if (in_array($st, ['Submitted', 'Confirmed', 'Received', 'Declined'], true)) { run("UPDATE partner_offerings SET status=?, admin_note=?, updated_at=? WHERE id=? AND partner_id=?", [$st, $note, now(), $oid, $id]); flash('Offering updated.'); } break;
    case 'honor':
        $r = post('rank', 10); if ($r !== '' && !isset(PARTNER_RANKS[$r])) break;
        run("UPDATE partners SET rank_override=?, honor_reason=? WHERE id=?", [$r === 'associate' ? '' : $r, $note, $id]); log_act('partner', $id, $me['name'] . ($r && $r !== 'associate' ? ' honoured with ' . partner_rank_label($r) : ' cleared the honorary rank'));
        partner_rank_refresh($id); flash($r && $r !== 'associate' ? 'Honorary rank set.' : 'Honorary rank cleared. The earned rank now applies.'); break;
    case 'points':
        $pts = (int)post('points', 6); if ($pts === 0 || abs($pts) > 500 || mb_strlen($note) < 3) { flash('Enter points (not 0, up to 500) and a reason.', 'err'); break; }
        run("INSERT INTO partner_points(partner_id,points,reason,by_name,created_at) VALUES(?,?,?,?,?)", [$id, $pts, $note, $me['name'], now()]); log_act('partner', $id, $me['name'] . " awarded $pts points: $note"); partner_rank_refresh($id); flash('Points recorded.'); break;
    case 'benefit':
        $d = ['kind' => in_array(post('kind', 30), PARTNER_BENEFIT_KINDS, true) ? post('kind', 30) : 'Other', 'title' => line(post('title', 120)), 'details' => trim(post('details', 600)), 'value' => line(post('value', 80)), 'expires_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', post('expires_on', 10)) ? post('expires_on', 10) : ''];
        if (mb_strlen($d['title']) < 3) { flash('Give the package a title.', 'err'); break; }
        partner_benefit_create($id, $d, $me['name']); flash('Benefit created and the partner was emailed to claim it.'); break;
    case 'benefit_set':
        $bid = (int)post('bid', 10); $st = post('bstatus', 12);
        if (in_array($st, ['Offered', 'Claimed', 'Fulfilled', 'Cancelled'], true)) { run("UPDATE partner_benefits SET status=?, admin_note=?, fulfilled_at=CASE WHEN ?='Fulfilled' THEN ? ELSE fulfilled_at END WHERE id=? AND partner_id=?", [$st, $note, $st, now(), $bid, $id]);
            if ($st === 'Fulfilled') partner_mail($p['email'], 'Your partner benefit has been delivered', 'Benefit delivered ✓', "Your benefit has been marked as delivered." . ($note ? "\n\n$note" : '') . "\n\nThank you for your partnership."); flash('Benefit updated.'); } break;
    case 'delete':
        if (!is_super()) { flash('Only a Super Admin can remove a partner.', 'err'); break; }
        foreach (q("SELECT sig_file FROM partner_agreements WHERE partner_id=?", [$id]) as $a) delete_upload($a['sig_file']); delete_upload((string)qv("SELECT photo FROM partner_profile WHERE partner_id=?", [$id]));
        run("UPDATE sch_applicants SET partner_id=NULL WHERE partner_id=?", [$id]); foreach (['partner_history', 'partner_offerings', 'partner_agreements', 'partner_profile', 'partner_points', 'partner_rank_log', 'partner_benefits'] as $t) run("DELETE FROM $t WHERE partner_id=?", [$id]);
        run("DELETE FROM identity_keys WHERE kind='partner' AND ref_id=?", [$id]); run("DELETE FROM partners WHERE id=?", [$id]); log_act('partner', $id, 'Removed by ' . $me['name']); flash('Partner removed.'); redirect('partners.php');
    }
    redirect($to);
}
$fs = (string)($_GET['status'] ?? 'pending');
if ($id && ($p = q1("SELECT * FROM partners WHERE id=?", [$id]))):
    admin_head('Partner: ' . $p['name'], 'partners'); $pf = partner_profile($id); $sig = q1("SELECT * FROM partner_agreements WHERE partner_id=? ORDER BY id DESC LIMIT 1", [$id]); $st = partner_stats($id); $T = $st['total'];
    $apps = q("SELECT code,name,status,score,applied_at,id_flag FROM sch_applicants WHERE partner_id=? ORDER BY id DESC", [$id]);
    $f = fn($a, $l, $c = '', $conf = '') => '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><button class="btn sm ' . $c . '" name="action" value="' . $a . '"' . ($conf ? ' onclick="return confirm(\'' . e($conf) . '\')"' : '') . '>' . $l . '</button></form> ';
?>
<p><a href="partners.php">← All partners</a></p>
<div class="card"><style>.p-rank{display:inline-block;padding:2px 10px;border-radius:99px;font-size:12px;font-weight:700;border:1.5px solid var(--rc)}</style><?php if (!empty($pf['photo'])): ?><img src="../partner-file.php?id=<?= $id ?>" alt="" style="float:right;width:84px;height:84px;border-radius:50%;object-fit:cover"><?php endif; ?><h3><?= e($p['name']) ?> <span class="b b-<?= $p['status'] === 'approved' ? 'active' : 'pending' ?>"><?= e(PARTNER_STATUS[$p['status']] ?? $p['status']) ?></span><?= $p['disengage_req'] ? ' <span class="b b-pending">Asked to disengage</span>' : '' ?></h3>
  <p class="muted"><?= e($p['code']) ?> · <?= e(PARTNER_TYPES[$p['partner_type']] ?? '') ?> · registered <?= e(dt($p['created_at'])) ?> · last sign-in <?= e(dt($p['last_login'])) ?></p>
  <?php if ($p['id_flag']): ?><div class="flash err"><b>Identity flag:</b> <?= e($p['id_flag']) ?> <?= $f('clearflag', 'Clear flag', 'ghost') ?></div><?php endif; ?>
  <?php if ($p['disengage_req']): ?><div class="flash err"><b>Wants to disengage:</b> <?= e($p['disengage_note'] ?: 'no reason given') ?></div><?php endif; ?>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin:10px 0">
    <?php if ($p['status'] === 'pending') echo $f('approve', '✅ Approve', '') . $f('decline', 'Decline', 'danger', 'Decline this application?');
    if ($p['status'] === 'approved') echo $f('suspend', 'Suspend', 'ghost', 'Suspend this partner?');
    if (in_array($p['status'], ['suspended', 'disengaged', 'terminated'], true)) echo $f('reinstate', 'Reinstate', '');
    if ($p['disengage_req']) echo $f('disengage_ok', 'Confirm disengagement', 'danger', 'End the partnership and the agreement?') . $f('disengage_no', 'Keep partner', 'ghost');
    if (in_array($p['status'], ['approved', 'suspended'], true)) echo $f('terminate', 'Break the agreement', 'danger', 'Terminate the agreement and remove their access?');
    ?>
    <a class="btn sm" href="partners.php?id=<?= $id ?>&amp;viewas=1" target="_blank">👁 Open partner portal as this partner</a>
    <?php if ($p['totp_enabled']) echo $f('mfa_reset', 'Reset 2-step sign-in', 'ghost', 'Turn off two-step sign-in for this partner?');
    if (is_super()) echo $f('delete', 'Remove partner', 'danger', 'Permanently remove this partner and their profile, offerings and agreement? Their referred scholars stay.'); ?></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="save"><div class="row"><div class="f"><label>Partner name</label><input name="name" value="<?= e($p['name']) ?>"></div><div class="f"><label>Contact person</label><input name="contact_name" value="<?= e($p['contact_name']) ?>"></div></div>
    <div class="row"><div class="f"><label>Email</label><input name="email" value="<?= e($p['email']) ?>"></div><div class="f"><label>Phone</label><input name="phone" value="<?= e($p['phone']) ?>"></div></div>
    <div class="f"><label>Staff note (not visible to the partner)</label><textarea name="admin_note" style="min-height:70px"><?= e($p['admin_note']) ?></textarea></div>
    <div class="f"><label>Optional message for decline / end / disengage emails</label><input name="note" maxlength="400"></div><button class="btn">Save</button></form>
  <p class="muted small" style="margin-top:12px">Fellowship link: <a href="<?= e(partner_fellowship_url($p)) ?>" target="_blank" rel="noopener"><?= e(partner_fellowship_url($p)) ?></a></p></div>
<?php $rc = partner_rank_refresh($id, false); $rk = q1("SELECT rank_current, rank_override, honor_reason FROM partners WHERE id=?", [$id]); $rkl = q("SELECT * FROM partner_rank_log WHERE partner_id=? ORDER BY id DESC LIMIT 6", [$id]); $pts = q("SELECT * FROM partner_points WHERE partner_id=? ORDER BY id DESC LIMIT 6", [$id]); ?>
<div class="card"><h3>Rank: <?= PARTNER_RANKS[$rk['rank_current'] ?: 'associate'][2] ?> <?= e(partner_rank_label($rk['rank_current'] ?: 'associate')) ?> · <?= (int)$rc['total'] ?> points</h3>
  <p class="muted small">Earned: <?= e(partner_rank_label($rc['auto'])) ?>. <?php foreach (PARTNER_CRITERIA as $k => $c) echo e($c[0]) . ' ' . (int)$rc['parts'][$k] . ' · '; ?></p>
  <form method="post" class="row" style="align-items:flex-end"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="honor"><div class="f"><label>Honour with a rank (never lowers an earned rank)</label><select name="rank"><?php foreach (PARTNER_RANKS as $k => $d): ?><option value="<?= $k ?>" <?= ($rk['rank_override'] ?: 'associate') === $k ? 'selected' : '' ?>><?= e($d[0]) ?><?= $k === 'associate' ? ' (no honorary rank)' : '' ?></option><?php endforeach; ?></select></div><div class="f"><label>Citation (shown in the email)</label><input name="note" value="<?= e($rk['honor_reason']) ?>" maxlength="400"></div><button class="btn">Save</button></form>
  <form method="post" class="row" style="align-items:flex-end;margin-top:8px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="points"><div class="f"><label>Special offering: bonus points</label><input name="points" type="number" min="-500" max="500" placeholder="e.g. 40"></div><div class="f"><label>Reason</label><input name="note" maxlength="300" placeholder="e.g. Donated 20 laptops"></div><button class="btn ghost">Award</button></form>
  <?php foreach ($pts as $x): ?><div class="small muted"><?= e(dt($x['created_at'])) ?> · <?= (int)$x['points'] > 0 ? '+' : '' ?><?= (int)$x['points'] ?> · <?= e($x['reason']) ?> (<?= e($x['by_name']) ?>)</div><?php endforeach; foreach ($rkl as $x): ?><div class="small muted"><?= e(dt($x['created_at'])) ?> · <?= e(partner_rank_label($x['from_rank'])) ?> → <b><?= e(partner_rank_label($x['to_rank'])) ?></b> · <?= e($x['why']) ?></div><?php endforeach; ?></div>
<div class="card"><h3>Benefits</h3>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="benefit"><div class="row"><div class="f"><label>Type</label><select name="kind"><?php foreach (PARTNER_BENEFIT_KINDS as $k): ?><option><?= e($k) ?></option><?php endforeach; ?></select></div><div class="f"><label>Title</label><input name="title" maxlength="120" placeholder="e.g. Silver partner travel and tour" required></div></div>
    <div class="row"><div class="f"><label>Value (optional)</label><input name="value" maxlength="80" placeholder="e.g. ₦200,000"></div><div class="f"><label>Claim by (optional)</label><input type="date" name="expires_on"></div></div><div class="f"><label>Details for the partner</label><textarea name="details" style="min-height:60px" maxlength="600"></textarea></div><button class="btn">Create and notify partner</button></form>
  <?php $bens = q("SELECT * FROM partner_benefits WHERE partner_id=? ORDER BY id DESC", [$id]); foreach ($bens as $b): ?><form method="post" style="border-top:1px solid #eee;padding:10px 0;margin-top:10px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="bid" value="<?= (int)$b['id'] ?>"><input type="hidden" name="action" value="benefit_set">
    <b><?= e($b['title']) ?></b> · <?= e($b['kind']) ?><?= $b['value'] ? ' · ' . e($b['value']) : '' ?> · created <?= e(dt($b['created_at'])) ?><?= $b['claim_note'] ? '<br><span class="small">Partner’s note: ' . e($b['claim_note']) . '</span>' : '' ?><br>
    <select name="bstatus"><?php foreach (['Offered', 'Claimed', 'Fulfilled', 'Cancelled'] as $s2): ?><option <?= $b['status'] === $s2 ? 'selected' : '' ?>><?= $s2 ?></option><?php endforeach; ?></select> <input name="note" value="<?= e($b['admin_note']) ?>" placeholder="Note to partner" style="min-width:240px"> <button class="btn sm">Update</button></form><?php endforeach; ?></div>
<div class="card"><h3>Profile</h3><dl style="display:grid;grid-template-columns:auto 1fr;gap:6px 16px;margin:0"><dt>Entity</dt><dd><?= e($pf['entity']) ?> · <?= e($pf['title'] ?: 'no title') ?></dd><dt>Reg. no.</dt><dd><?= e($pf['reg_no'] ?: '–') ?></dd><dt>Address</dt><dd><?= e(trim($pf['address'] . ', ' . $pf['city'] . ', ' . $pf['country'], ', ') ?: '–') ?></dd><dt>Date of birth / sex</dt><dd><?= e(trim($pf['dob'] . ' ' . $pf['sex']) ?: '–') ?></dd><dt>Web</dt><dd><?= e($pf['website'] ?: '–') ?> · <?= e($pf['linkedin'] ?: '–') ?></dd><dt>About</dt><dd><?= e($pf['bio'] ?: '–') ?></dd></dl>
  <?php foreach (['education' => 'Education', 'work' => 'Work', 'fellowship' => 'Previous fellowships'] as $k => $lab): $rows = q("SELECT * FROM partner_history WHERE partner_id=? AND kind=? ORDER BY from_year DESC", [$id, $k]); ?><h4 style="margin:14px 0 4px"><?= $lab ?></h4><?php if (!$rows) echo '<span class="muted small">None</span>'; foreach ($rows as $r): ?><div class="small"><b><?= e($r['title']) ?></b> · <?= e($r['org']) ?> · <?= e(trim($r['from_year'] . ' – ' . $r['to_year'])) ?> <?= e($r['note']) ?></div><?php endforeach; endforeach; ?></div>
<div class="card"><h3>Agreement</h3><?php if (!$sig): ?><p class="muted">Not signed yet.</p><?php else: ?><p><?= $sig['voided_at'] ? '<span class="b b-pending">Ended ' . e(dt($sig['voided_at'])) . '</span> ' . e($sig['void_reason']) : '<span class="b b-active">Signed</span>' ?> by <b><?= e($sig['signer_name']) ?></b> (<?= e($sig['signer_title'] ?: 'no title') ?>) on <?= e(dt($sig['signed_at'], 'j M Y, g:ia')) ?> from <?= e($sig['ip']) ?>. Contribution: <?= $sig['amount'] ? e(money($sig['amount'])) : 'in kind' ?> (<?= e($sig['form']) ?>).</p>
  <details><summary><b>Open the signed agreement</b></summary><?= partner_agreement_css() . partner_agreement_html($sig + ['partner_name' => $sig['partner_name']], $sig) ?></details><?php endif; ?></div>
<div class="card"><h3>Offerings</h3><?php $offs = q("SELECT * FROM partner_offerings WHERE partner_id=? ORDER BY id DESC", [$id]); if (!$offs) echo '<p class="muted">None yet.</p>'; foreach ($offs as $o): ?>
  <form method="post" style="border-top:1px solid #eee;padding:10px 0"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="oid" value="<?= (int)$o['id'] ?>"><input type="hidden" name="action" value="offer">
    <b><?= e(PARTNER_OFFER[$o['kind']] ?? $o['kind']) ?></b> · <?= e($o['cohort']) ?> · <?= $o['kind'] === 'fund' ? e(money($o['amount'])) : ($o['kind'] === 'refer' ? (int)$o['refer_scholars'] . ' scholars, ' . (int)$o['refer_count'] . ' referrals, ' . e($o['audience']) : (int)$o['qty'] . ' × ' . e($o['gadget'] === 'Others' ? $o['gadget_desc'] : $o['gadget'])) ?><br><span class="muted small">“<?= e($o['reason']) ?>”</span><br>
    <select name="ostatus"><?php foreach (['Submitted', 'Confirmed', 'Received', 'Declined'] as $s): ?><option <?= $o['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select> <input name="note" value="<?= e($o['admin_note']) ?>" placeholder="Note to partner" style="min-width:260px"> <button class="btn sm">Update</button></form><?php endforeach; ?></div>
<div class="card"><h3>Referred scholars (<?= count($apps) ?>)</h3><p class="muted small">Staff can see everything. The partner sees only each applicant’s name and application date, plus summary figures: <?= (int)$T['registered'] ?> registered, <?= (int)$T['enrolled'] ?> learning, <?= $T['completion'] === null ? 'no' : (int)$T['completion'] . '%' ?> assignment progress.</p>
  <?php foreach ($apps as $a): ?><div class="small" style="padding:3px 0"><?= e($a['code']) ?> · <?= e($a['name']) ?> · <?= e($a['status']) ?><?= $a['score'] !== null ? ' · ' . e((string)$a['score']) . '%' : '' ?> · <?= e(dt($a['applied_at'])) ?><?= $a['id_flag'] ? ' · <b style="color:#c0392b">' . e($a['id_flag']) . '</b>' : '' ?></div><?php endforeach; ?></div>
<?php admin_foot(); exit; endif;
$rows = q("SELECT p.*, (SELECT COUNT(*) FROM sch_applicants a WHERE a.partner_id=p.id) refs, (SELECT COUNT(*) FROM partner_agreements g WHERE g.partner_id=p.id AND g.voided_at IS NULL) signed FROM partners p " . ($fs === 'all' ? '' : ($fs === 'pending' ? "WHERE p.status='pending' OR p.disengage_req=1" : "WHERE p.status=" . db()->quote($fs))) . " ORDER BY p.id DESC");
admin_head('Partners', 'partners'); ?>
<p>Scholarship funders and referrers. New partners wait here for your approval.</p>
<nav class="tabs" style="margin-bottom:12px"><?php foreach (['pending' => 'Needs attention', 'approved' => 'Approved', 'suspended' => 'Suspended', 'disengaged' => 'Disengaged', 'terminated' => 'Ended', 'all' => 'All'] as $k => $l): ?><a href="partners.php?status=<?= $k ?>" class="<?= $fs === $k ? 'on' : '' ?>" style="margin-right:10px;<?= $fs === $k ? 'font-weight:700' : '' ?>"><?= $l ?></a><?php endforeach; ?></nav>
<div class="card"><table><thead><tr><th>Partner</th><th>Rank</th><th>Status</th><th>Agreement</th><th>Referred</th><th>Registered</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><b><?= e($r['name']) ?></b><br><span class="muted small"><?= e($r['contact_name']) ?> · <?= e($r['email']) ?></span><?= $r['id_flag'] ? ' <span class="b b-pending">identity flag</span>' : '' ?></td><td><?= partner_rank_badge($r['rank_current'] ?: 'associate', (string)$r['rank_override'] !== '' && $r['rank_override'] === $r['rank_current']) ?><br><span class="muted small"><?= (int)$r['rank_points'] ?> pts</span></td><td><?= e(PARTNER_STATUS[$r['status']] ?? $r['status']) ?><?= $r['disengage_req'] ? '<br><span class="b b-pending">asked to disengage</span>' : '' ?></td><td><?= $r['signed'] ? 'Signed' : '–' ?></td><td><?= (int)$r['refs'] ?></td><td><?= e(dt($r['created_at'])) ?></td><td><a class="btn sm" href="partners.php?id=<?= (int)$r['id'] ?>">Open</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">Nothing here.</td></tr><?php endif; ?></tbody></table></div>
<?php if ($fs === 'approved'): ?>
<style>.p-rank{display:inline-block;padding:2px 10px;border-radius:99px;font-size:12px;font-weight:700;border:1.5px solid var(--rc)}</style>
<div class="card"><h3>🎁 Create a package for many partners</h3><p class="muted small">Creates one benefit for every approved partner at or above the rank you choose, and emails each to claim it.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="bulk"><div class="row"><div class="f"><label>Partners at rank or above</label><select name="minrank"><?php foreach (PARTNER_RANKS as $k => $d): ?><option value="<?= $k ?>"><?= e($d[0]) ?></option><?php endforeach; ?></select></div><div class="f"><label>Type</label><select name="kind"><?php foreach (PARTNER_BENEFIT_KINDS as $k): ?><option><?= e($k) ?></option><?php endforeach; ?></select></div></div>
  <div class="row"><div class="f"><label>Title</label><input name="title" maxlength="120" required></div><div class="f"><label>Value (optional)</label><input name="value" maxlength="80"></div><div class="f"><label>Claim by (optional)</label><input type="date" name="expires_on"></div></div><div class="f"><label>Details</label><textarea name="details" style="min-height:60px" maxlength="600"></textarea></div><button class="btn">Create for all and notify</button></form></div>
<?php if (is_super()): ?><div class="card"><h3>Rank points needed</h3><p class="muted small">Associate is the starting rank. Points come from contribution, offerings, commitment, duration, impact and special offerings. Changes apply to everyone straight away.</p>
  <form method="post" class="row" style="align-items:flex-end"><?= csrf_field() ?><input type="hidden" name="action" value="rankset"><?php foreach (['master', 'silver', 'gold'] as $k): ?><div class="f"><label><?= e(partner_rank_label($k)) ?></label><input name="t_<?= $k ?>" type="number" min="1" value="<?= partner_rank_threshold($k) ?>"></div><?php endforeach; ?><button class="btn">Save</button></form></div><?php endif; endif; ?>
<?php admin_foot();
