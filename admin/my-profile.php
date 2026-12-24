<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin();
$me = admin_user(); $aid = (int)$me['id']; $viewId = $aid; $readonly = false; $errors = [];
if (isset($_GET['id']) && (int)$_GET['id'] !== $aid) {   // a Super Admin (or staff manager) may read a tutor's profile; nobody else may edit it
    if (!can('staff.manage')) deny();
    $viewId = (int)$_GET['id']; $readonly = true;
}
$a = q1("SELECT * FROM admins WHERE id=?", [$viewId]); if (!$a) { flash('That profile does not exist.', 'err'); redirect('staff.php'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$readonly) {
    csrf_check(); $act = post('action', 20); $p = tutor_profile($aid);
    $back = fn(string $h = '') => redirect('my-profile.php' . $h);
    if ($act === 'details') {
        $d = ['name' => line(post('name', 100)), 'phone' => line(post('phone', 30)), 'gender' => post('gender', 20), 'dob' => post('dob', 10), 'location' => line(post('location', 120)), 'country' => line(post('country', 60)),
              'linkedin' => line(post('linkedin', 200)), 'about' => trim(post('about', 1200))];
        if (mb_strlen($d['name']) < 3 || !str_contains($d['name'], ' ')) $errors['details'] = 'Enter your full name (first and last).';
        elseif ($d['phone'] !== '' && !preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $d['phone'])) $errors['details'] = 'Enter a valid phone number.';
        elseif ($d['gender'] !== '' && !in_array($d['gender'], SEXES, true)) $errors['details'] = 'Choose a gender option.';
        elseif ($d['dob'] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['dob']) || $d['dob'] > date('Y-m-d') || $d['dob'] < '1920-01-01')) $errors['details'] = 'Enter a valid date of birth.';
        elseif ($d['linkedin'] !== '' && !valid_url(social_url($d['linkedin'], 'linkedin'))) $errors['details'] = 'The LinkedIn link must start with https://';
        else {
            run("UPDATE admins SET name=?, phone=? WHERE id=?", [$d['name'], $d['phone'], $aid]);
            run("UPDATE tutor_profile SET phone=?, gender=?, dob=?, location=?, country=?, linkedin=?, about=?, updated_at=? WHERE admin_id=?", [$d['phone'], $d['gender'], $d['dob'], $d['location'], $d['country'] ?: 'Nigeria', social_url($d['linkedin'], 'linkedin'), $d['about'], now(), $aid]);
            flash('Profile saved.'); $back();
        }
    } elseif ($act === 'photo') {
        [$file, $err] = profile_upload_ok('photo', TUTOR_PHOTO);
        if ($err) $errors['photo'] = $err; else { delete_upload($p['photo']); run("UPDATE tutor_profile SET photo=?, updated_at=? WHERE admin_id=?", [$file, now(), $aid]); flash('Profile picture updated.'); $back(); }
    } elseif ($act === 'add_hist') {
        $k = post('kind', 10) === 'work' ? 'work' : 'education'; $t = line(post('title', 120)); $o = line(post('org', 120));
        if ($t === '' || $o === '') $errors['hist'] = 'Enter at least the title and the organisation.';
        elseif ((int)qv("SELECT COUNT(*) FROM tutor_history WHERE admin_id=?", [$aid]) >= 40) $errors['hist'] = 'You can keep up to 40 entries.';
        else { run("INSERT INTO tutor_history(admin_id,kind,title,org,from_year,to_year,note) VALUES(?,?,?,?,?,?,?)", [$aid, $k, $t, $o, line(post('from_year', 4)), line(post('to_year', 7)), line(post('note', 200))]); flash('Entry added.'); $back('#hist'); }
    } elseif ($act === 'del_hist') { run("DELETE FROM tutor_history WHERE id=? AND admin_id=?", [(int)post('rid'), $aid]); flash('Entry removed.'); $back('#hist');
    } elseif ($act === 'add_skill') {
        $k = post('kind', 12) === 'competence' ? 'competence' : 'skill'; $n = line(post('name', 80)); $lv = in_array(post('level', 20), SKILL_LEVELS, true) ? post('level', 20) : '';
        if (mb_strlen($n) < 2) $errors['skills'] = 'Enter a skill or competence name.';
        elseif (q1("SELECT 1 FROM tutor_skills WHERE admin_id=? AND kind=? AND lower(name)=lower(?)", [$aid, $k, $n])) $errors['skills'] = 'You have already added that.';
        elseif ((int)qv("SELECT COUNT(*) FROM tutor_skills WHERE admin_id=? AND kind=?", [$aid, $k]) >= 40) $errors['skills'] = 'You can add up to 40 of each.';
        else { run("INSERT INTO tutor_skills(admin_id,kind,name,level) VALUES(?,?,?,?)", [$aid, $k, $n, $lv]); flash(($k === 'skill' ? 'Skill' : 'Competence') . ' added.'); $back('#skills'); }
    } elseif ($act === 'del_skill') { run("DELETE FROM tutor_skills WHERE id=? AND admin_id=?", [(int)post('rid'), $aid]); flash('Removed.'); $back('#skills');
    } elseif ($act === 'add_cert') {
        $n = line(post('name', 140)); $url = line(post('url', 300));
        if (mb_strlen($n) < 3) $errors['certs'] = 'Enter the certification name.';
        elseif ($url !== '' && !valid_url($url)) $errors['certs'] = 'The credential link must start with https://';
        elseif ((int)qv("SELECT COUNT(*) FROM tutor_certs WHERE admin_id=?", [$aid]) >= 40) $errors['certs'] = 'You can add up to 40 certifications.';
        else { run("INSERT INTO tutor_certs(admin_id,name,issuer,year,url) VALUES(?,?,?,?,?)", [$aid, $n, line(post('issuer', 120)), line(post('year', 4)), $url]); flash('Certification added.'); $back('#certs'); }
    } elseif ($act === 'del_cert') { run("DELETE FROM tutor_certs WHERE id=? AND admin_id=?", [(int)post('rid'), $aid]); flash('Certification removed.'); $back('#certs'); }
    $a = q1("SELECT * FROM admins WHERE id=?", [$aid]);
}
$p = tutor_profile($viewId); $items = tutor_items($viewId); $pct = completeness_pct($items);
$hist = q("SELECT * FROM tutor_history WHERE admin_id=? ORDER BY kind, COALESCE(NULLIF(to_year,''),'9999') DESC, id DESC", [$viewId]);
$skills = q("SELECT * FROM tutor_skills WHERE admin_id=? ORDER BY kind, name", [$viewId]); $certs = q("SELECT * FROM tutor_certs WHERE admin_id=? ORDER BY year DESC, id DESC", [$viewId]);
$myCourses = q("SELECT c.title FROM tutor_courses t JOIN courses c ON c.id=t.course_id WHERE t.admin_id=? ORDER BY c.title", [$viewId]);
$err = fn($k) => isset($errors[$k]) ? '<div class="flash err">' . e($errors[$k]) . '</div>' : '';
admin_head($readonly ? 'Profile: ' . $a['name'] : 'My profile', $readonly ? 'staff' : 'myprofile');
if ($readonly): ?><p><a href="staff.php" class="muted">← Staff &amp; access</a></p><?php endif;
if (!$readonly && $me['role'] === 'staff'): ?><div class="flash ok" style="margin-bottom:14px">⏳ <b>Your account is waiting for approval.</b> You can complete your profile and set up Account security now. The rest of the dashboard unlocks when an admin approves you, and we will email you.</div><?php endif; ?>
<div class="card"><div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap"><?= tutor_photo_html($viewId, 84) ?><div style="flex:1;min-width:240px"><h3 style="margin:0"><?= e($a['name']) ?></h3>
  <div class="muted"><?= e(role_label($a['role'])) ?> · <?= e($a['email']) ?><?= $a['status'] === 'pending' ? ' · <b>Waiting for approval</b>' : '' ?></div>
  <?php if ($myCourses): ?><div class="small" style="margin-top:4px">Teaches: <?= e(implode(', ', array_column($myCourses, 'title'))) ?></div><?php endif; ?></div></div>
  <?= progress_bar_html($pct, $readonly ? 'Profile completion' : 'My profile completion') ?>
  <?php if ($pct < 100 && !$readonly): ?><p class="muted small" style="margin:0">Still to add: <?= e(implode(' · ', array_column(array_filter($items, fn($i) => !$i[1]), 0))) ?></p><?php elseif ($pct >= 100): ?><p style="margin:0;color:#1A7F4B;font-weight:700">🎉 Your profile is 100% complete.</p><?php endif; ?></div>

<?php if (!$readonly): ?>
<div class="card"><h3>Profile picture</h3><?= $err('photo') ?><form method="post" enctype="multipart/form-data" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="photo">
  <div class="f" style="margin:0"><label for="photo">Choose a picture (PNG or JPG)</label><input id="photo" name="photo" type="file" accept=".png,.jpg,.jpeg" required></div><button class="btn sm">Upload picture</button></form></div>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="details"><h3>About me and basic details</h3><?= $err('details') ?>
  <div class="f"><label for="about">About me <small class="muted">(a short introduction students will read)</small></label><textarea id="about" name="about" maxlength="1200" style="min-height:110px"><?= e($p['about']) ?></textarea></div>
  <div class="row"><div class="f"><label for="name">Full name</label><input id="name" name="name" value="<?= e($a['name']) ?>" required></div><div class="f"><label for="phone">Phone / WhatsApp</label><input id="phone" name="phone" value="<?= e($p['phone'] ?: $a['phone']) ?>"></div></div>
  <div class="row"><div class="f"><label for="gender">Gender</label><select id="gender" name="gender"><option value="">Select…</option><?= opts(SEXES, (string)$p['gender']) ?></select></div><div class="f"><label for="dob">Date of birth</label><input id="dob" name="dob" type="date" value="<?= e($p['dob']) ?>"></div></div>
  <div class="row"><div class="f"><label for="location">City / State</label><input id="location" name="location" value="<?= e($p['location']) ?>"></div><div class="f"><label for="country">Country</label><input id="country" name="country" value="<?= e($p['country'] ?: 'Nigeria') ?>"></div></div>
  <div class="f"><label for="linkedin">LinkedIn profile link</label><input id="linkedin" name="linkedin" value="<?= e($p['linkedin']) ?>" placeholder="https://linkedin.com/in/your-name"></div>
  <button class="btn">Save details</button></form>
<?php else: ?>
<div class="card"><h3>About</h3><p><?= $p['about'] ? nl2br(e($p['about'])) : '<span class="muted">Not added yet.</span>' ?></p>
<dl class="kv"><p class="small"><b>Phone:</b> <?= e($p['phone'] ?: $a['phone'] ?: '—') ?> · <b>Gender:</b> <?= e($p['gender'] ?: '—') ?> · <b>Date of birth:</b> <?= e($p['dob'] ? dt($p['dob']) : '—') ?> · <b>Location:</b> <?= e(trim($p['location'] . ', ' . $p['country'], ', ') ?: '—') ?><br><b>LinkedIn:</b> <?= $p['linkedin'] ? '<a href="' . e($p['linkedin']) . '" target="_blank" rel="noopener">' . e($p['linkedin']) . '</a>' : '—' ?></p></dl></div>
<?php endif; ?>

<div class="card" id="hist"><h3>Education and work history</h3><?= $err('hist') ?>
<?php foreach (['education' => 'Education', 'work' => 'Work experience'] as $k => $lab): $rows = array_filter($hist, fn($h) => $h['kind'] === $k); ?><h4 style="margin:12px 0 6px"><?= $lab ?></h4>
  <?php foreach ($rows as $h): ?><div style="display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid #eee"><span><b><?= e($h['title']) ?></b> · <?= e($h['org']) ?><br><small class="muted"><?= e(trim($h['from_year'] . ($h['to_year'] ? ' – ' . $h['to_year'] : ''))) ?><?= $h['note'] ? ' · ' . e($h['note']) : '' ?></small></span>
    <?php if (!$readonly): ?><form method="post" data-confirm="Remove this entry?"><?= csrf_field() ?><input type="hidden" name="action" value="del_hist"><input type="hidden" name="rid" value="<?= (int)$h['id'] ?>"><button class="btn sm ghost">Remove</button></form><?php endif; ?></div><?php endforeach;
  if (!$rows) echo '<p class="muted small">None added yet.</p>'; endforeach; ?>
<?php if (!$readonly): ?><form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="add_hist"><h4 style="margin:0 0 8px">Add an entry</h4>
  <div class="row"><div class="f"><label for="hk">Type</label><select id="hk" name="kind"><option value="education">Education</option><option value="work">Work experience</option></select></div><div class="f"><label for="ht">Qualification or job title</label><input id="ht" name="title" maxlength="120" required></div></div>
  <div class="row"><div class="f"><label for="ho">School or company</label><input id="ho" name="org" maxlength="120" required></div><div class="f"><label for="hf">From (year)</label><input id="hf" name="from_year" maxlength="4" placeholder="2018"></div><div class="f"><label for="hy">To (year or Present)</label><input id="hy" name="to_year" maxlength="7" placeholder="2022"></div></div>
  <div class="f"><label for="hn">Note (optional)</label><input id="hn" name="note" maxlength="200"></div><button class="btn sm">Add entry</button></form><?php endif; ?></div>

<div class="card" id="skills"><h3>Basic skills and competence</h3><?= $err('skills') ?>
<?php foreach (['skill' => 'Basic skills', 'competence' => 'Competence'] as $k => $lab): $rows = array_filter($skills, fn($s) => $s['kind'] === $k); ?><h4 style="margin:12px 0 6px"><?= $lab ?></h4>
  <div style="display:flex;gap:8px;flex-wrap:wrap"><?php foreach ($rows as $s): ?><span style="display:inline-flex;gap:8px;align-items:center;background:#f4f0ec;border-radius:99px;padding:6px 12px"><b><?= e($s['name']) ?></b><?= $s['level'] ? '<small class="muted">' . e($s['level']) . '</small>' : '' ?>
    <?php if (!$readonly): ?><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="del_skill"><input type="hidden" name="rid" value="<?= (int)$s['id'] ?>"><button class="btn sm ghost" style="padding:0 7px;min-height:0" aria-label="Remove <?= e($s['name']) ?>">×</button></form><?php endif; ?></span><?php endforeach; if (!$rows) echo '<span class="muted small">None added yet.</span>'; ?></div><?php endforeach; ?>
<?php if (!$readonly): ?><form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="add_skill"><h4 style="margin:0 0 8px">Add one</h4>
  <div class="row"><div class="f"><label for="sk">Type</label><select id="sk" name="kind"><option value="skill">Basic skill</option><option value="competence">Competence</option></select></div><div class="f"><label for="sn">Name</label><input id="sn" name="name" maxlength="80" placeholder="e.g. JavaScript, Classroom teaching" required></div>
  <div class="f"><label for="sl">Level</label><select id="sl" name="level"><option value="">—</option><?= opts(SKILL_LEVELS) ?></select></div></div><button class="btn sm">Add</button></form><?php endif; ?></div>

<div class="card" id="certs"><h3>Certifications</h3><?= $err('certs') ?>
<?php foreach ($certs as $c): ?><div style="display:flex;justify-content:space-between;gap:10px;padding:8px 0;border-bottom:1px solid #eee"><span><b><?= e($c['name']) ?></b><?= $c['issuer'] ? ' · ' . e($c['issuer']) : '' ?><?= $c['year'] ? ' · ' . e($c['year']) : '' ?><?= $c['url'] ? ' · <a href="' . e($c['url']) . '" target="_blank" rel="noopener">View credential</a>' : '' ?></span>
  <?php if (!$readonly): ?><form method="post" data-confirm="Remove this certification?"><?= csrf_field() ?><input type="hidden" name="action" value="del_cert"><input type="hidden" name="rid" value="<?= (int)$c['id'] ?>"><button class="btn sm ghost">Remove</button></form><?php endif; ?></div><?php endforeach; if (!$certs) echo '<p class="muted small">None added yet.</p>'; ?>
<?php if (!$readonly): ?><form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="add_cert"><h4 style="margin:0 0 8px">Add a certification</h4>
  <div class="row"><div class="f"><label for="cn">Certification</label><input id="cn" name="name" maxlength="140" required></div><div class="f"><label for="ci">Issued by</label><input id="ci" name="issuer" maxlength="120"></div><div class="f"><label for="cy">Year</label><input id="cy" name="year" maxlength="4"></div></div>
  <div class="f"><label for="cu">Credential link (optional)</label><input id="cu" name="url" maxlength="300" placeholder="https://"></div><button class="btn sm">Add certification</button></form><?php endif; ?></div>
<?php admin_foot();
