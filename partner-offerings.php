<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'My offerings | Empre Technologies'; $desc = 'What you offer the scholarship.'; $active = 'training.php';
$p = require_partner(true); $pid = (int)$p['id'];
$cohorts = array_values(array_unique(array_filter(array_merge([cohort_default_for_new()], array_column(cohort_list(), 'name')))));
$errors = []; $v = ['cohort' => $cohorts[0] ?? '', 'kind' => '', 'amount' => '', 'reason' => '', 'refer_scholars' => '', 'audience' => '', 'refer_count' => '', 'gadget' => '', 'gadget_desc' => '', 'qty' => ''];
$can = partner_can_edit($p);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 12);
    if (!$can) { flash('Your account is not open for changes right now.', 'err'); redirect('partner-offerings.php'); }
    if ($a === 'withdraw') {
        $o = q1("SELECT * FROM partner_offerings WHERE id=? AND partner_id=?", [(int)post('id', 10), $pid]);
        if ($o && $o['status'] === 'Submitted') { run("DELETE FROM partner_offerings WHERE id=?", [(int)$o['id']]); flash('Offering withdrawn.'); } else flash('Only offerings that have not been confirmed can be withdrawn. Please contact Empre.', 'err');
        redirect('partner-offerings.php');
    }
    foreach ($v as $k => $_) $v[$k] = $k === 'reason' || $k === 'gadget_desc' ? trim(post($k, 600)) : line(post($k, 120));
    if (!in_array($v['cohort'], $cohorts, true)) $errors['cohort'] = 'Choose a cohort.';
    elseif (!isset(PARTNER_OFFER[$v['kind']])) $errors['kind'] = 'Choose what you want to commit.';
    elseif (mb_strlen($v['reason']) < 5) $errors['reason'] = 'Please tell us why.';
    elseif ($v['kind'] === 'fund' && (!is_numeric(str_replace(',', '', $v['amount'])) || (float)str_replace(',', '', $v['amount']) < 1000)) $errors['amount'] = 'Enter the amount in naira (at least ₦1,000).';
    elseif ($v['kind'] === 'refer' && (!ctype_digit($v['refer_scholars']) || (int)$v['refer_scholars'] < 1 || mb_strlen($v['audience']) < 3 || !ctype_digit($v['refer_count']) || (int)$v['refer_count'] < 1)) $errors['refer'] = 'Fill in the number of scholars, your target audience and the number of referrals.';
    elseif ($v['kind'] === 'gadget' && (!in_array($v['gadget'], PARTNER_GADGETS, true) || !ctype_digit($v['qty']) || (int)$v['qty'] < 1 || ($v['gadget'] === 'Others' && mb_strlen($v['gadget_desc']) < 3))) $errors['gadget'] = 'Choose the gadget, how many, and describe it if you chose “Others”.';
    elseif (throttled('poffer:' . $pid, 20, 3600)) $errors['reason'] = 'Too many submissions. Please try again later.';
    else {
        throttle_hit('poffer:' . $pid);
        $id = run("INSERT INTO partner_offerings(partner_id,cohort,kind,amount,reason,refer_scholars,audience,refer_count,gadget,gadget_desc,qty,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,'Submitted',?,?)",
            [$pid, $v['cohort'], $v['kind'], $v['kind'] === 'fund' ? (float)str_replace(',', '', $v['amount']) : null, $v['reason'], $v['kind'] === 'refer' ? (int)$v['refer_scholars'] : null, $v['kind'] === 'refer' ? $v['audience'] : null, $v['kind'] === 'refer' ? (int)$v['refer_count'] : null,
             $v['kind'] === 'gadget' ? $v['gadget'] : null, $v['kind'] === 'gadget' ? $v['gadget_desc'] : null, $v['kind'] === 'gadget' ? (int)$v['qty'] : null, now(), now()]);
        log_act('partner', $pid, 'Offering: ' . PARTNER_OFFER[$v['kind']] . ' (' . $v['cohort'] . ')');
        partner_notify_admins('Partner offering: ' . $p['name'] . ' · ' . PARTNER_OFFER[$v['kind']], "{$p['name']} offered: " . PARTNER_OFFER[$v['kind']] . " for {$v['cohort']}.\n\nWhy: {$v['reason']}\n\nReview: " . site_url('admin/partners.php?id=' . $pid));
        flash('Thank you. Your offering was recorded.'); redirect('partner-offerings.php' . ($v['kind'] === 'fund' ? '?pay=' . $id : ''));
    }
}
$pay = (int)($_GET['pay'] ?? 0) ? q1("SELECT * FROM partner_offerings WHERE id=? AND partner_id=? AND kind='fund'", [(int)$_GET['pay'], $pid]) : null;
$offers = q("SELECT * FROM partner_offerings WHERE partner_id=? ORDER BY id DESC", [$pid]);
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
$bank = fn() => '<dl class="sd-kv"><dt>Bank</dt><dd><b>' . e(setting('bank_name') ?: 'Provided by Empre on request') . '</b></dd><dt>Account name</dt><dd><b>' . e(setting('account_name') ?: 'Empre Technologies Limited') . '</b></dd><dt>Account number</dt><dd><b>' . e(setting('account_number') ?: 'Provided by Empre on request') . '</b></dd></dl>';
partner_page_start($p, 'partner-offerings.php');
if ($pay): ?>
<div class="sd-card hl"><h2>Complete your contribution</h2><p>You committed <b><?= e(money($pay['amount'])) ?></b> to <b><?= e($pay['cohort']) ?></b>. Please pay by bank transfer to the Empre Technologies account below and use <b><?= e($p['code']) ?></b> as the payment reference.</p><?= $bank() ?>
  <p class="muted small">After you pay, email your proof of payment to <?= e(NOTIFY_EMAIL) ?>. We will confirm it here. Your agreement and report will carry the amount.</p></div>
<?php endif; ?>
<div class="sd-card"><h2>My offerings</h2>
<?php if (!$offers): ?><p class="muted">You have not made an offering yet. Add one below. You can add as many as you like.</p><?php endif;
foreach ($offers as $o): $d = $o['kind'] === 'fund' ? money($o['amount']) : ($o['kind'] === 'refer' ? (int)$o['refer_scholars'] . ' scholars · audience: ' . $o['audience'] . ' · ' . (int)$o['refer_count'] . ' referrals' : (int)$o['qty'] . ' × ' . ($o['gadget'] === 'Others' ? $o['gadget_desc'] : $o['gadget'])); ?>
  <div class="sd-row"><div><b><?= e(PARTNER_OFFER[$o['kind']] ?? $o['kind']) ?></b> · <?= e($o['cohort']) ?> <span class="sd-pill <?= in_array($o['status'], ['Confirmed', 'Received'], true) ? 'ok' : ($o['status'] === 'Declined' ? 'warn' : '') ?>"><?= e($o['status']) ?></span><br><span class="small"><?= e($d) ?></span><br><span class="muted small">“<?= e($o['reason']) ?>” · <?= e(dt($o['created_at'])) ?><?= $o['admin_note'] ? ' · Empre: ' . e($o['admin_note']) : '' ?></span></div>
    <div style="display:flex;gap:8px"><?php if ($o['kind'] === 'fund'): ?><a class="btn btn-outline-dark sm" href="partner-offerings.php?pay=<?= (int)$o['id'] ?>">Payment details</a><?php endif; ?>
    <?php if ($o['status'] === 'Submitted' && $can): ?><form method="post" data-confirm="Withdraw this offering?"><?= csrf_field() ?><input type="hidden" name="action" value="withdraw"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><button class="btn btn-outline-dark sm">Withdraw</button></form><?php endif; ?></div></div>
<?php endforeach; ?></div>
<?php if ($can): ?>
<form method="post" class="sd-card" id="offerform"><?= csrf_field() ?><input type="hidden" name="action" value="add"><h2>Add an offering</h2>
  <div class="form-row"><div class="field"><label for="cohort">Cohort</label><select id="cohort" name="cohort"><?php foreach ($cohorts as $c): ?><option <?= $v['cohort'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select><?= $err('cohort') ?></div>
  <div class="field"><label for="kind">Your commitment</label><select id="kind" name="kind"><option value="">Select</option><?php foreach (PARTNER_OFFER as $k => $l): ?><option value="<?= $k ?>" <?= $v['kind'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= $err('kind') ?></div></div>
  <div class="of of-fund" hidden><div class="field"><label for="amount">Amount (₦)</label><input id="amount" name="amount" inputmode="numeric" value="<?= e($v['amount']) ?>" placeholder="e.g. 500000"><?= $err('amount') ?></div></div>
  <div class="of of-refer" hidden><?= $err('refer') ?><div class="form-row"><div class="field"><label for="refer_scholars">Number of scholars</label><input id="refer_scholars" name="refer_scholars" inputmode="numeric" value="<?= e($v['refer_scholars']) ?>"></div>
    <div class="field"><label for="refer_count">Number of referrals</label><input id="refer_count" name="refer_count" inputmode="numeric" value="<?= e($v['refer_count']) ?>"></div></div>
    <div class="field"><label for="audience">Target audience</label><input id="audience" name="audience" value="<?= e($v['audience']) ?>" placeholder="e.g. Unemployed graduates in Ondo State"></div></div>
  <div class="of of-gadget" hidden><?= $err('gadget') ?><div class="form-row"><div class="field"><label for="gadget">Gadget type</label><select id="gadget" name="gadget"><option value="">Select</option><?php foreach (PARTNER_GADGETS as $g): ?><option <?= $v['gadget'] === $g ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="qty">Quantity</label><input id="qty" name="qty" inputmode="numeric" value="<?= e($v['qty']) ?>"></div></div>
    <div class="field" id="gdesc" hidden><label for="gadget_desc">Describe the gadget</label><input id="gadget_desc" name="gadget_desc" value="<?= e($v['gadget_desc']) ?>"></div></div>
  <div class="field"><label for="reason">Why do you want to do this?</label><textarea id="reason" name="reason" maxlength="600" style="min-height:80px"><?= e($v['reason']) ?></textarea><?= $err('reason') ?></div>
  <button class="btn btn-primary">Save offering</button></form>
<script>(function(){var k=document.getElementById('kind'),g=document.getElementById('gadget');function s(){document.querySelectorAll('.of').forEach(function(x){x.hidden=!x.classList.contains('of-'+k.value)});document.getElementById('gdesc').hidden=!(k.value==='gadget'&&g.value==='Others')}k.onchange=g.onchange=s;s()})();</script>
<?php endif; partner_page_end();
