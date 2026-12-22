<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Partner agreement | Empre Technologies'; $desc = 'Read and sign the Scholarship Partnership Agreement.'; $active = 'training.php';
$p = require_partner(); $pid = (int)$p['id']; $pf = partner_profile($pid); $sig = partner_signed($pid); $errors = [];
$fund = (float)qv("SELECT COALESCE(SUM(amount),0) FROM partner_offerings WHERE partner_id=? AND kind='fund'", [$pid]);
$v = ['partner_name' => $p['name'], 'reg_no' => $pf['reg_no'], 'address' => trim($pf['address'] . ($pf['city'] ? ', ' . $pf['city'] : '')), 'contact' => $p['email'] . ' / ' . $p['phone'], 'amount' => $fund > 0 ? (string)(int)$fund : '', 'form' => $fund > 0 ? 'Cash (bank transfer)' : '', 'pay_date' => '', 'signer_name' => $p['contact_name'], 'signer_title' => $pf['title'], 'sig_type' => 'typed'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$sig && partner_can_edit($p)) {
    csrf_check(); foreach ($v as $k => $_) $v[$k] = line(post($k, 200));
    $amt = $v['amount'] === '' ? 0.0 : (float)str_replace(',', '', $v['amount']); $consents = 0; foreach (PARTNER_CONSENTS as $i => $_) if (post('c' . $i) === '1') $consents++;
    if (mb_strlen($v['partner_name']) < 3) $errors['f'] = 'Enter the Partner’s name.';
    elseif (mb_strlen($v['address']) < 5) $errors['f'] = 'Enter the Partner’s address.';
    elseif ($v['amount'] !== '' && (!is_numeric(str_replace(',', '', $v['amount'])) || $amt < 0)) $errors['f'] = 'Enter the contribution as a number, or leave it empty.';
    elseif (mb_strlen($v['form']) < 3) $errors['f'] = 'Say whether the contribution is cash, or describe it if it is in kind.';
    elseif ($v['pay_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['pay_date'])) $errors['f'] = 'Enter a valid payment date.';
    elseif (mb_strlen($v['signer_name']) < 3 || !str_contains($v['signer_name'], ' ')) $errors['sig'] = 'Type your full name (first and last name) to sign.';
    elseif ($consents < count(PARTNER_CONSENTS)) $errors['consent'] = 'Please tick every box to confirm you have read and agree.';
    else {
        $file = null;
        if ($v['sig_type'] === 'upload') { [$file, , $ue] = store_upload($_FILES['sig_file'] ?? null, ['png', 'jpg', 'jpeg']); if ($ue) { $errors['sig'] = $ue === 'nofile' ? 'Choose your signature image (PNG or JPG), or sign by typing your name.' : $ue; $file = null; } }
        if (!$errors) {
            run("UPDATE partner_profile SET reg_no=?, address=COALESCE(NULLIF(address,''),?), updated_at=? WHERE partner_id=?", [$v['reg_no'], $v['address'], now(), $pid]);
            $aid = run("INSERT INTO partner_agreements(partner_id,version,signer_name,signer_title,sig_type,sig_file,partner_name,reg_no,address,contact,amount,amount_words,form,pay_date,signed_at,ip,ua,empre_signer,empre_title,empre_signed_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                [$pid, PARTNER_AGR_VERSION, $v['signer_name'], $v['signer_title'], $v['sig_type'] === 'upload' ? 'upload' : 'typed', $file, $v['partner_name'], $v['reg_no'], $v['address'], $v['contact'], $amt ?: null, $amt ? partner_naira_words((int)$amt) : '', $v['form'], $v['pay_date'], now(), client_ip(), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200), 'Adejayi Adetunji', 'Co-Founder & CEO', now()]);
            log_act('partner', $pid, 'Signed the Partner Agreement'); partner_notify_admins('Partner signed the agreement: ' . $p['name'], "{$p['name']} signed the Partner Agreement ({$v['signer_name']}).\n\nView: " . site_url('admin/partners.php?id=' . $pid));
            partner_mail($p['email'], 'Your signed Empre Partner Agreement', 'Agreement signed ✓', "Thank you. Your signed Scholarship Partnership Agreement is saved on your partner profile, where you can open or print it any time.", 'Open the agreement', site_url('partner-agreement'));
            flash('Agreement signed. A copy is kept on your profile.'); redirect('partner-agreement.php');
        }
    }
}
$preview = ['partner_name' => $v['partner_name'], 'reg_no' => $v['reg_no'], 'address' => $v['address'], 'contact' => $v['contact'], 'amount' => $v['amount'] === '' ? 0 : (float)str_replace(',', '', $v['amount']), 'amount_words' => $v['amount'] !== '' && is_numeric(str_replace(',', '', $v['amount'])) ? partner_naira_words((int)str_replace(',', '', $v['amount'])) : '', 'form' => $v['form'], 'pay_date' => $v['pay_date']];
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
partner_page_start($p, 'partner-agreement.php'); echo partner_agreement_css();
if ($sig): ?>
<div class="no-print" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px"><span class="sd-pill ok">Signed <?= e(dt($sig['signed_at'])) ?></span><button class="btn btn-primary sm" type="button" onclick="window.print()">Print or save as PDF</button><span class="muted small">This copy stays on your profile for reference.</span></div>
<?= partner_agreement_html($sig + ['partner_name' => $sig['partner_name']], $sig); ?>
<?php else: ?>
<div class="sd-card no-print"><h2>Scholarship Partnership Agreement</h2><p class="muted" style="margin:0">Read the agreement below, fill in your details, then sign at the bottom. Empre’s part is already signed by Adejayi Adetunji, Co-Founder &amp; CEO. We only need your signature and the date.</p></div>
<?= partner_agreement_html($preview, null) ?>
<?php if (!partner_can_edit($p)): ?><p class="sd-lock" style="max-width:860px;margin:18px auto">Signing is not available right now.</p><?php else: ?>
<form method="post" enctype="multipart/form-data" class="sd-card no-print" style="max-width:860px;margin:18px auto"><?= csrf_field() ?><h2>Your details and signature</h2><?= $err('f') ?>
  <div class="form-row"><div class="field"><label for="partner_name">Partner name</label><input id="partner_name" name="partner_name" value="<?= e($v['partner_name']) ?>" required></div><div class="field"><label for="reg_no">Registration no. <small class="muted">(if any)</small></label><input id="reg_no" name="reg_no" value="<?= e($v['reg_no']) ?>"></div></div>
  <div class="field"><label for="address">Address</label><input id="address" name="address" value="<?= e($v['address']) ?>" required></div>
  <div class="field"><label for="contact">Email / phone</label><input id="contact" name="contact" value="<?= e($v['contact']) ?>" required></div>
  <h3 style="margin-top:18px">Your contribution (section 3)</h3>
  <div class="form-row"><div class="field"><label for="amount">Contribution (₦) <small class="muted">(leave empty if only in kind)</small></label><input id="amount" name="amount" inputmode="numeric" value="<?= e($v['amount']) ?>"></div><div class="field"><label for="form">Form</label><input id="form" name="form" value="<?= e($v['form']) ?>" placeholder="Cash, or describe what you will provide" required></div></div>
  <div class="field"><label for="pay_date">Payment date <small class="muted">(optional)</small></label><input id="pay_date" name="pay_date" type="date" value="<?= e($v['pay_date']) ?>"></div>
  <h3 style="margin-top:18px">Consent and acknowledgement</h3><?= $err('consent') ?>
  <?php foreach (PARTNER_CONSENTS as $i => $c): ?><label style="display:flex;gap:10px;align-items:flex-start;margin:8px 0"><input type="checkbox" name="c<?= $i ?>" value="1" style="width:auto;margin-top:4px" <?= post('c' . $i) === '1' ? 'checked' : '' ?>> <span><?= e($c) ?></span></label><?php endforeach; ?>
  <h3 style="margin-top:18px">Sign</h3><?= $err('sig') ?>
  <div class="form-row"><div class="field"><label for="signer_name">Full name of signatory</label><input id="signer_name" name="signer_name" value="<?= e($v['signer_name']) ?>" required></div><div class="field"><label for="signer_title">Title / position</label><input id="signer_title" name="signer_title" value="<?= e($v['signer_title']) ?>"></div></div>
  <div class="field"><label>How do you want to sign?</label><div style="display:flex;gap:18px;flex-wrap:wrap"><label><input type="radio" name="sig_type" value="typed" style="width:auto" <?= $v['sig_type'] !== 'upload' ? 'checked' : '' ?>> Type my full name as my signature</label><label><input type="radio" name="sig_type" value="upload" style="width:auto" <?= $v['sig_type'] === 'upload' ? 'checked' : '' ?>> Upload my signature (PNG or JPG)</label></div></div>
  <div class="field" id="sigup" hidden><label for="sig_file">Signature image</label><input id="sig_file" name="sig_file" type="file" accept="image/png,image/jpeg"></div>
  <p class="small">Date: <b><?= e(dt(now())) ?></b> <?= tip('The date is added automatically. By signing, you agree that this electronic signature has the same effect as a handwritten one.') ?></p>
  <button class="btn btn-primary">Sign the agreement</button></form>
<script>(function(){var r=document.querySelectorAll('input[name=sig_type]'),u=document.getElementById('sigup');function s(){u.hidden=!document.querySelector('input[name=sig_type][value=upload]').checked}r.forEach(function(x){x.onchange=s});s()})();</script>
<?php endif; endif; partner_page_end();
