<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'My profile | Empre Technologies'; $desc = 'Your student profile.'; $active = 'training.php';
$s = require_student();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 20); $id = (int)$s['id'];
    if ($a === 'details') {
        $d = ['name' => line(post('name', 100)), 'phone' => line(post('phone', 30)), 'sex' => post('sex', 20), 'dob' => post('dob', 10), 'address' => line(post('address', 200)), 'state' => line(post('state', 60)), 'country' => line(post('country', 60)),
              'occupation' => line(post('occupation', 100)), 'bio' => trim(post('bio', 800)), 'linkedin' => line(post('linkedin', 200)), 'github' => line(post('github', 200)), 'emergency_name' => line(post('emergency_name', 100)), 'emergency_phone' => line(post('emergency_phone', 30))];
        if (mb_strlen($d['name']) < 3 || !str_contains($d['name'], ' ')) $errors['name'] = 'Enter your full name. It is printed on your certificate.';
        elseif (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $d['phone'])) $errors['phone'] = 'Enter a valid phone number.';
        elseif (!in_array($d['sex'], SEXES, true)) $errors['sex'] = 'Choose an option.';
        elseif ($d['dob'] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['dob']) || $d['dob'] > date('Y-m-d') || $d['dob'] < '1920-01-01')) $errors['dob'] = 'Enter a valid date of birth.';
        elseif (($d['linkedin'] !== '' && !valid_url($d['linkedin'])) || ($d['github'] !== '' && !valid_url($d['github']))) $errors['links'] = 'Links must start with http:// or https://';
        else {
            run("UPDATE students SET name=?,phone=?,sex=?,dob=?,address=?,state=?,country=?,occupation=?,bio=?,linkedin=?,github=?,emergency_name=?,emergency_phone=?,age=COALESCE(?,age),updated_at=? WHERE id=?",
                [$d['name'], $d['phone'], $d['sex'], $d['dob'], $d['address'], $d['state'], $d['country'], $d['occupation'], $d['bio'], $d['linkedin'], $d['github'], $d['emergency_name'], $d['emergency_phone'],
                 $d['dob'] ? max(10, (int)((time() - strtotime($d['dob'])) / 31557600)) : null, now(), $id]);
            flash('Profile saved.'); redirect('student-profile.php');
        }
    } elseif ($a === 'photo') {
        [$file, $fname, $ferr] = store_upload($_FILES['photo'] ?? null, STUDENT_PHOTO);
        if ($ferr) $errors['photo'] = $ferr === 'nofile' ? 'Choose a picture first.' : $ferr;
        else { delete_upload($s['photo']); run("UPDATE students SET photo=?, updated_at=? WHERE id=?", [$file, now(), $id]); flash('Profile picture updated.'); redirect('student-profile.php'); }
    } elseif ($a === 'add_hist') {
        $k = post('kind', 10) === 'work' ? 'work' : 'education'; $t = line(post('title', 120)); $o = line(post('org', 120));
        if ($t === '' || $o === '') $errors['hist'] = 'Enter at least the title and the organisation.';
        elseif ((int)qv("SELECT COUNT(*) FROM student_history WHERE student_id=?", [$id]) >= 20) $errors['hist'] = 'You can keep up to 20 entries.';
        else { run("INSERT INTO student_history(student_id,kind,title,org,from_year,to_year,note) VALUES(?,?,?,?,?,?,?)", [$id, $k, $t, $o, line(post('from_year', 4)), line(post('to_year', 7)), line(post('note', 200))]); flash('Entry added.'); redirect('student-profile.php#hist'); }
    } elseif ($a === 'del_hist') { run("DELETE FROM student_history WHERE id=? AND student_id=?", [(int)post('hid'), $id]); flash('Entry removed.'); redirect('student-profile.php#hist');
    } elseif ($a === 'password') {
        if (!password_verify((string)($_POST['current'] ?? ''), (string)$s['password_hash'])) $errors['pw'] = 'Your current password is not correct.';
        elseif (strlen((string)($_POST['new'] ?? '')) < 8) $errors['pw'] = 'The new password must be at least 8 characters.';
        elseif ($_POST['new'] !== ($_POST['new2'] ?? '')) $errors['pw'] = 'The new passwords do not match.';
        else { run("UPDATE students SET password_hash=? WHERE id=?", [password_hash((string)$_POST['new'], PASSWORD_DEFAULT), $id]); flash('Password changed.'); redirect('student-profile.php'); }
    }
    $s = q1("SELECT * FROM students WHERE id=?", [$id]) ?: $s;
    if ($errors && $a === 'details') foreach (['name', 'phone', 'sex', 'dob', 'address', 'state', 'country', 'occupation', 'bio', 'linkedin', 'github', 'emergency_name', 'emergency_phone'] as $k) if (isset($d[$k])) $s[$k] = $d[$k];
}
$hist = q("SELECT * FROM student_history WHERE student_id=? ORDER BY kind, COALESCE(NULLIF(to_year,''),'9999') DESC, id DESC", [$s['id']]);
$err = fn($k) => isset($errors[$k]) ? '<div class="alert fail">' . e($errors[$k]) . '</div>' : '';
include __DIR__ . '/inc/head.php';
student_bar($s, 'student-profile.php');
echo '<section class="section sd"><div class="container">';
foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="alert ' . ($t === 'ok' ? 'ok' : 'fail') . '">' . e($m) . '</div>'; unset($_SESSION['flash']);
?>
<div class="sd-grid">
 <div class="sd-card"><h2>Profile picture</h2><div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap"><?= student_photo_html($s, 96) ?>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="photo"><?= $err('photo') ?><div class="field"><label for="photo">Choose a picture (PNG or JPG)</label><input id="photo" name="photo" type="file" accept=".png,.jpg,.jpeg" required></div><button class="btn btn-primary sm" type="submit">Upload picture</button></form></div>
  <dl class="sd-kv" style="margin-top:18px"><dt>Student ID</dt><dd><b><?= e($s['student_code']) ?></b></dd><dt>Email</dt><dd><?= e($s['email']) ?></dd><dt>Member since</dt><dd><?= e(dt($s['created_at'])) ?></dd></dl></div>
 <div class="sd-card"><h2>Change password</h2><?= $err('pw') ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password">
  <div class="field"><label for="current">Current password</label><input id="current" name="current" type="password" autocomplete="current-password" required></div>
  <div class="form-row"><div class="field"><label for="new">New password</label><input id="new" name="new" type="password" autocomplete="new-password" minlength="8" required></div><div class="field"><label for="new2">Confirm</label><input id="new2" name="new2" type="password" autocomplete="new-password" required></div></div>
  <button class="btn btn-primary sm" type="submit">Change password</button></form></div>
</div>
<form method="post" class="sd-card"><?= csrf_field() ?><input type="hidden" name="action" value="details"><h2>Personal details</h2><?= $err('name') . $err('phone') . $err('sex') . $err('dob') . $err('links') ?>
  <div class="form-row"><div class="field"><label for="name">Full name <small class="muted">(printed on your certificate)</small></label><input id="name" name="name" value="<?= e($s['name']) ?>" required></div>
  <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" value="<?= e($s['phone']) ?>" required></div></div>
  <div class="form-row"><div class="field"><label for="sex">Sex</label><select id="sex" name="sex"><?php foreach (SEXES as $x): ?><option <?= $s['sex'] === $x ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="dob">Date of birth</label><input id="dob" name="dob" type="date" value="<?= e($s['dob']) ?>"></div></div>
  <div class="field"><label for="address">Home address</label><input id="address" name="address" value="<?= e($s['address']) ?>" maxlength="200"></div>
  <div class="form-row"><div class="field"><label for="state">City / State</label><input id="state" name="state" value="<?= e($s['state'] ?: $s['location']) ?>"></div><div class="field"><label for="country">Country</label><input id="country" name="country" value="<?= e($s['country'] ?: 'Nigeria') ?>"></div></div>
  <div class="field"><label for="occupation">Current occupation</label><input id="occupation" name="occupation" value="<?= e($s['occupation']) ?>" placeholder="e.g. Student, Teacher, Unemployed"></div>
  <div class="field"><label for="bio">Short bio</label><textarea id="bio" name="bio" style="min-height:90px" maxlength="800" placeholder="Tell us about yourself and what you want to achieve"><?= e($s['bio']) ?></textarea></div>
  <div class="form-row"><div class="field"><label for="linkedin">LinkedIn</label><input id="linkedin" name="linkedin" type="url" value="<?= e($s['linkedin']) ?>" placeholder="https://"></div><div class="field"><label for="github">GitHub</label><input id="github" name="github" type="url" value="<?= e($s['github']) ?>" placeholder="https://"></div></div>
  <div class="form-row"><div class="field"><label for="em">Emergency contact name</label><input id="em" name="emergency_name" value="<?= e($s['emergency_name']) ?>"></div><div class="field"><label for="ep">Emergency contact phone</label><input id="ep" name="emergency_phone" value="<?= e($s['emergency_phone']) ?>"></div></div>
  <button class="btn btn-primary" type="submit">Save profile</button></form>
<div class="sd-card" id="hist"><h2>Education and work history</h2><?= $err('hist') ?>
<?php foreach (['education' => 'Education', 'work' => 'Work experience'] as $k => $lab): $rows = array_filter($hist, fn($h) => $h['kind'] === $k); ?><h4><?= $lab ?></h4>
  <?php foreach ($rows as $h): ?><div class="sd-row"><span><b><?= e($h['title']) ?></b> · <?= e($h['org']) ?><br><small class="muted"><?= e(trim($h['from_year'] . ($h['to_year'] ? ' – ' . $h['to_year'] : ''))) ?><?= $h['note'] ? ' · ' . e($h['note']) : '' ?></small></span>
    <form method="post" data-confirm="Remove this entry?"><?= csrf_field() ?><input type="hidden" name="action" value="del_hist"><input type="hidden" name="hid" value="<?= (int)$h['id'] ?>"><button class="btn btn-outline-dark sm" type="submit">Remove</button></form></div><?php endforeach;
  if (!$rows) echo '<p class="muted small">None added yet (optional).</p>'; endforeach; ?>
  <form method="post" style="margin-top:18px"><?= csrf_field() ?><input type="hidden" name="action" value="add_hist"><h4>Add an entry</h4>
  <div class="form-row"><div class="field"><label for="hk">Type</label><select id="hk" name="kind"><option value="education">Education</option><option value="work">Work experience</option></select></div><div class="field"><label for="ht">Qualification or job title</label><input id="ht" name="title" maxlength="120" required></div></div>
  <div class="form-row"><div class="field"><label for="ho">School or company</label><input id="ho" name="org" maxlength="120" required></div><div class="form-row" style="grid-template-columns:1fr 1fr"><div class="field"><label for="hf">From (year)</label><input id="hf" name="from_year" maxlength="4" inputmode="numeric"></div><div class="field"><label for="hto">To (year or Present)</label><input id="hto" name="to_year" maxlength="7"></div></div></div>
  <div class="field"><label for="hn">Note (optional)</label><input id="hn" name="note" maxlength="200"></div><button class="btn btn-primary sm" type="submit">Add entry</button></form></div>
<?php echo '</div></section>'; include __DIR__ . '/inc/foot.php';
