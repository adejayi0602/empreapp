<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'Partner profile | Empre Technologies'; $desc = 'Your partner profile.'; $active = 'training.php';
$p = require_partner(); $pid = (int)$p['id'];
$TABS = ['bio' => 'Biodata', 'education' => 'Education history', 'work' => 'Work history', 'fellowship' => 'Previous fellowships', 'security' => 'Account security'];
$tab = (string)($_GET['tab'] ?? 'bio'); if (!isset($TABS[$tab])) $tab = 'bio';
$KIND = ['education' => ['Qualification / programme', 'School / institution'], 'work' => ['Job title / role', 'Organisation'], 'fellowship' => ['Fellowship or programme', 'Organisation / who ran it']];
$errors = []; $codes = null; $can = partner_can_edit($p);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 20);
    if (in_array($a, ['details', 'hist_add', 'hist_del', 'photo', 'photo_del'], true) && !$can) { flash('Your profile is locked because your account is not open for editing right now.', 'err'); redirect('partner-profile.php?tab=' . $tab); }
    if ($a === 'photo' || $a === 'photo_del') {
        $tab = 'bio'; $old = (string)($pf0 = partner_profile($pid))['photo'];
        if ($a === 'photo_del') { delete_upload($old); run("UPDATE partner_profile SET photo=NULL, photo_name=NULL WHERE partner_id=?", [$pid]); flash('Picture removed.'); redirect('partner-profile.php?tab=bio'); }
        [$file, $fname, $ferr] = store_upload($_FILES['photo'] ?? null, ['png', 'jpg', 'jpeg']);
        if ($ferr) $errors['photo'] = $ferr === 'nofile' ? 'Choose a picture first.' : $ferr;
        else { delete_upload($old); run("UPDATE partner_profile SET photo=?, photo_name=?, updated_at=? WHERE partner_id=?", [$file, $fname, now(), $pid]); flash('Picture saved.'); redirect('partner-profile.php?tab=bio'); }
    } elseif ($a === 'details') {
        $tab = 'bio';
        $d = ['name' => line(post('name', 120)), 'contact_name' => line(post('contact_name', 100)), 'phone' => line(post('phone', 30)), 'entity' => post('entity', 20), 'title' => line(post('title', 100)), 'reg_no' => line(post('reg_no', 60)), 'address' => line(post('address', 200)), 'city' => line(post('city', 80)), 'country' => line(post('country', 60)),
              'dob' => post('dob', 10), 'sex' => post('sex', 20), 'website' => line(post('website', 150)), 'linkedin' => line(post('linkedin', 150)), 'bio' => trim(post('bio', 800))];
        if (mb_strlen($d['name']) < 3) $errors['name'] = 'Enter the partner name.';
        elseif (mb_strlen($d['contact_name']) < 3 || !str_contains($d['contact_name'], ' ')) $errors['name'] = 'Enter the contact person’s full name.';
        elseif (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $d['phone'])) $errors['phone'] = 'Enter a valid phone number.';
        elseif (!in_array($d['entity'], ['Individual', 'Organisation'], true)) $errors['name'] = 'Choose Individual or Organisation.';
        elseif ($d['dob'] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['dob']) || $d['dob'] > date('Y-m-d') || $d['dob'] < '1920-01-01')) $errors['dob'] = 'Enter a valid date of birth.';
        elseif ($d['website'] !== '' && !preg_match('#^https?://#i', $d['website'])) $errors['name'] = 'Website addresses must start with https://';
        elseif ($d['linkedin'] !== '' && !preg_match('#^https?://#i', $d['linkedin'])) $errors['name'] = 'LinkedIn addresses must start with https://';
        else {
            run("UPDATE partners SET name=?, contact_name=?, phone=?, fellowship_name=?, updated_at=? WHERE id=?", [$d['name'], $d['contact_name'], $d['phone'], $d['name'] . ' Fellowship', now(), $pid]);   // the link (slug) never changes
            run("UPDATE partner_profile SET entity=?,title=?,reg_no=?,address=?,city=?,country=?,dob=?,sex=?,website=?,linkedin=?,bio=?,updated_at=? WHERE partner_id=?", [$d['entity'], $d['title'], $d['reg_no'], $d['address'], $d['city'], $d['country'], $d['dob'], $d['sex'], $d['website'], $d['linkedin'], $d['bio'], now(), $pid]);
            log_act('partner', $pid, 'Profile updated'); flash('Profile saved.'); redirect('partner-profile.php?tab=bio');
        }
    } elseif ($a === 'hist_add') {
        $k = post('kind', 12); $tab = $k;
        if (!isset($KIND[$k])) redirect('partner-profile.php');
        $h = ['title' => line(post('title', 120)), 'org' => line(post('org', 120)), 'from' => line(post('from_year', 4)), 'to' => line(post('to_year', 7)), 'note' => trim(post('note', 300))];
        if (mb_strlen($h['title']) < 2) $errors['hist'] = 'Please fill in the first field.';
        elseif ($h['from'] !== '' && !preg_match('/^(19|20)\d\d$/', $h['from'])) $errors['hist'] = 'Use a four-digit year, like 2019.';
        else { run("INSERT INTO partner_history(partner_id,kind,title,org,from_year,to_year,note) VALUES(?,?,?,?,?,?,?)", [$pid, $k, $h['title'], $h['org'], $h['from'], $h['to'], $h['note']]); flash('Added.'); redirect('partner-profile.php?tab=' . $k); }
    } elseif ($a === 'hist_del') {
        $r = q1("SELECT kind FROM partner_history WHERE id=? AND partner_id=?", [(int)post('id', 10), $pid]); if ($r) { run("DELETE FROM partner_history WHERE id=?", [(int)post('id', 10)]); flash('Removed.'); redirect('partner-profile.php?tab=' . $r['kind']); }
    } elseif ($a === 'disengage') {
        $tab = 'security';
        if (!password_verify((string)($_POST['current'] ?? ''), (string)$p['password_hash'])) flash('Your current password is not correct.', 'err');
        else { run("UPDATE partners SET disengage_req=1, disengage_note=?, updated_at=? WHERE id=?", [trim(post('why', 500)), now(), $pid]); log_act('partner', $pid, 'Asked to disengage');
            partner_notify_admins('Partner asks to disengage: ' . $p['name'], "{$p['name']} ({$p['email']}) has asked to disengage from the partnership.\n\nReason: " . trim(post('why', 500)) . "\n\nReview: " . site_url('admin/partners.php?id=' . $pid));
            flash('Your request was sent to the Empre team. Your profile is now locked while they review it.'); }
        redirect('partner-profile.php?tab=security');
    } elseif ($a === 'deactivate') { flash('To step away, use “Ask to disengage” below.', 'err'); redirect('partner-profile.php?tab=security'); }
    else { $tab = 'security'; [$type, $msg, $codes] = array_pad(security_post('partners', $p, 10), 4, null); flash($msg, $type); $p = q1("SELECT * FROM partners WHERE id=?", [$pid]); if (!$codes) redirect('partner-profile.php?tab=security'); }
}
$pf = partner_profile($pid); $p = q1("SELECT * FROM partners WHERE id=?", [$pid]);
$err = fn($k) => isset($errors[$k]) ? '<span class="req-err">' . e($errors[$k]) . '</span>' : '';
partner_page_start($p, 'partner-profile.php');
if (!$can && $tab !== 'security') echo '<div class="sd-lock" style="margin-bottom:14px">Your profile is read-only right now' . ($p['disengage_req'] ? ' because you asked to disengage.' : '.') . '</div>';
?>
<nav class="pf-tabs" aria-label="Profile sections"><?php foreach ($TABS as $k => $lab): ?><a href="partner-profile.php?tab=<?= $k ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= e($lab) ?></a><?php endforeach; ?></nav>
<?php $ro = $can ? '' : 'disabled'; if ($tab === 'bio'): ?>
<div class="sd-card"><h2>Profile picture</h2><div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap"><?= partner_photo_html($p, 96) ?>
  <?php if ($can): ?><form method="post" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="photo"><div class="field" style="margin:0"><label for="photo">Choose a picture or logo (PNG or JPG, up to <?= e(upload_limit_label()) ?>)</label><input id="photo" name="photo" type="file" accept="image/png,image/jpeg"></div><button class="btn btn-primary">Upload</button><?php if ($pf['photo']): ?><button class="btn btn-outline-dark" name="action" value="photo_del" formnovalidate>Remove</button><?php endif; ?></form><?php endif; ?></div><?= $err('photo') ?></div>
<form method="post" class="sd-card"><?= csrf_field() ?><input type="hidden" name="action" value="details"><h2>Biodata</h2><?= $err('name') . $err('phone') . $err('dob') ?>
  <dl class="sd-kv"><dt>Partner ID</dt><dd><b><?= e($p['code']) ?></b></dd><dt>Email</dt><dd><?= e($p['email']) ?> <?= tip('To change your email address, please contact Empre.') ?></dd><dt>Type</dt><dd><?= e(PARTNER_TYPES[$p['partner_type']] ?? '') ?></dd><dt>Fellowship link</dt><dd><?= e(partner_fellowship_url($p)) ?></dd></dl>
  <div class="form-row" style="margin-top:14px"><div class="field"><label for="name">Partner name <small class="muted">(becomes “… Fellowship”)</small></label><input id="name" name="name" value="<?= e($p['name']) ?>" required <?= $ro ?>></div>
  <div class="field"><label for="entity">Individual or organisation</label><select id="entity" name="entity" <?= $ro ?>><?php foreach (['Individual', 'Organisation'] as $x): ?><option <?= $pf['entity'] === $x ? 'selected' : '' ?>><?= $x ?></option><?php endforeach; ?></select></div></div>
  <div class="form-row"><div class="field"><label for="contact_name">Contact person’s full name</label><input id="contact_name" name="contact_name" value="<?= e($p['contact_name']) ?>" required <?= $ro ?>></div>
  <div class="field"><label for="title">Title / position</label><input id="title" name="title" value="<?= e($pf['title']) ?>" placeholder="e.g. Founder, Programme Director" <?= $ro ?>></div></div>
  <div class="form-row"><div class="field"><label for="phone">Phone / WhatsApp</label><input id="phone" name="phone" value="<?= e($p['phone']) ?>" required <?= $ro ?>></div>
  <div class="field"><label for="reg_no">Registration no. <small class="muted">(organisations)</small></label><input id="reg_no" name="reg_no" value="<?= e($pf['reg_no']) ?>" <?= $ro ?>></div></div>
  <div class="form-row"><div class="field"><label for="dob">Date of birth <small class="muted">(individuals)</small></label><input id="dob" name="dob" type="date" value="<?= e($pf['dob']) ?>" <?= $ro ?>></div>
  <div class="field"><label for="sex">Sex <small class="muted">(individuals)</small></label><select id="sex" name="sex" <?= $ro ?>><option value=""></option><?php foreach (SEXES as $x): ?><option <?= $pf['sex'] === $x ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select></div></div>
  <div class="field"><label for="address">Address</label><input id="address" name="address" value="<?= e($pf['address']) ?>" <?= $ro ?>></div>
  <div class="form-row"><div class="field"><label for="city">City / State</label><input id="city" name="city" value="<?= e($pf['city']) ?>" <?= $ro ?>></div><div class="field"><label for="country">Country</label><input id="country" name="country" value="<?= e($pf['country']) ?>" <?= $ro ?>></div></div>
  <div class="form-row"><div class="field"><label for="website">Website</label><input id="website" name="website" value="<?= e($pf['website']) ?>" placeholder="https://" <?= $ro ?>></div><div class="field"><label for="linkedin">LinkedIn</label><input id="linkedin" name="linkedin" value="<?= e($pf['linkedin']) ?>" placeholder="https://" <?= $ro ?>></div></div>
  <div class="field"><label for="bio">About you or your organisation</label><textarea id="bio" name="bio" maxlength="800" style="min-height:90px" <?= $ro ?>><?= e($pf['bio']) ?></textarea></div>
  <?php if ($can): ?><button class="btn btn-primary">Save profile</button><?php endif; ?></form>
<?php elseif (isset($KIND[$tab])): $rows = q("SELECT * FROM partner_history WHERE partner_id=? AND kind=? ORDER BY COALESCE(NULLIF(from_year,''),'0') DESC, id DESC", [$pid, $tab]); ?>
<div class="sd-card"><h2><?= e($TABS[$tab]) ?></h2><?= $err('hist') ?>
  <?php if (!$rows): ?><p class="muted"><?= $tab === 'fellowship' ? 'None added yet. If you have not run or joined a fellowship before, you can leave this empty.' : 'Nothing added yet.' ?></p><?php endif; ?>
  <?php foreach ($rows as $r): ?><div class="sd-row"><div><b><?= e($r['title']) ?></b><?= $r['org'] ? ' · ' . e($r['org']) : '' ?><br><span class="muted small"><?= e(trim($r['from_year'] . ($r['to_year'] ? ' – ' . $r['to_year'] : ($r['from_year'] ? ' – present' : '')))) ?><?= $r['note'] ? ' · ' . e($r['note']) : '' ?></span></div>
    <?php if ($can): ?><form method="post" data-confirm="Remove this entry?"><?= csrf_field() ?><input type="hidden" name="action" value="hist_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-outline-dark sm">Remove</button></form><?php endif; ?></div><?php endforeach; ?></div>
<?php if ($can): ?><form method="post" class="sd-card"><?= csrf_field() ?><input type="hidden" name="action" value="hist_add"><input type="hidden" name="kind" value="<?= e($tab) ?>"><h3>Add <?= $tab === 'fellowship' ? 'another fellowship' : 'an entry' ?></h3>
  <div class="form-row"><div class="field"><label><?= e($KIND[$tab][0]) ?></label><input name="title" required></div><div class="field"><label><?= e($KIND[$tab][1]) ?></label><input name="org"></div></div>
  <div class="form-row"><div class="field"><label>From (year)</label><input name="from_year" inputmode="numeric" maxlength="4" placeholder="2019"></div><div class="field"><label>To (year or “present”)</label><input name="to_year" maxlength="7" placeholder="2022"></div></div>
  <div class="field"><label><?= $tab === 'fellowship' ? 'What it achieved' : 'Notes' ?> <small class="muted">(optional)</small></label><input name="note" maxlength="300"></div><button class="btn btn-primary">Add</button></form><?php endif; ?>
<?php else:
  $html = security_panel_html('partners', $p, 'student', $codes, 10, $p['email']); $cut = strpos($html, 'id="deact"'); if ($cut !== false) $html = substr($html, 0, strrpos(substr($html, 0, $cut), '<div'));
  echo $html; ?>
<div class="sd-card" id="deact"><h2>Ask to disengage</h2>
  <?php if ($p['disengage_req']): ?><p>Your request is with the Empre team. They will contact you.</p>
  <?php elseif ($p['status'] === 'approved' || $p['status'] === 'pending'): ?><p class="muted">If you want to step away from the partnership, tell us. Your profile is locked while we review, and the Empre team will confirm the end of the partnership in line with the agreement (14 days’ written notice).</p>
  <form method="post" data-confirm="Send a request to disengage?"><?= csrf_field() ?><input type="hidden" name="action" value="disengage"><div class="field"><label for="why">Reason <small class="muted">(optional)</small></label><textarea id="why" name="why" maxlength="500" style="min-height:70px"></textarea></div>
  <div class="field"><label for="dc">Current password</label><input id="dc" name="current" type="password" autocomplete="current-password" required></div><button class="btn btn-outline-dark">Ask to disengage</button></form><?php endif; ?></div>
<?php endif; partner_page_end();
