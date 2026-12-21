<?php
require __DIR__ . '/lib/bootstrap.php';
$title = 'My profile | Empre Technologies'; $desc = 'Your student profile.'; $active = 'training.php';
$s = require_student();
$TABS = ['profile' => 'Profile', 'history' => 'Education & work', 'social' => 'Social links', 'certificates' => 'Certificates', 'achievements' => 'Achievements', 'community' => 'Community activity', 'security' => 'Security'];
$tab = array_key_exists((string)($_GET['tab'] ?? 'profile'), $TABS) ? (string)($_GET['tab'] ?? 'profile') : 'profile';
$errors = []; $codes = null; $id = (int)$s['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 20);
    if ($a === 'details') {
        $tab = 'profile';
        $d = ['name' => line(post('name', 100)), 'phone' => line(post('phone', 30)), 'sex' => post('sex', 20), 'dob' => post('dob', 10), 'address' => line(post('address', 200)), 'state' => line(post('state', 60)), 'country' => line(post('country', 60)),
              'occupation' => line(post('occupation', 100)), 'bio' => trim(post('bio', 800)), 'emergency_name' => line(post('emergency_name', 100)), 'emergency_phone' => line(post('emergency_phone', 30))];
        if (mb_strlen($d['name']) < 3 || !str_contains($d['name'], ' ')) $errors['name'] = 'Enter your full name. It is printed on your certificate.';
        elseif (!preg_match('/^\+?[0-9][0-9 \-()]{6,18}$/', $d['phone'])) $errors['phone'] = 'Enter a valid phone number.';
        elseif (!in_array($d['sex'], SEXES, true)) $errors['sex'] = 'Choose an option.';
        elseif ($d['dob'] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['dob']) || $d['dob'] > date('Y-m-d') || $d['dob'] < '1920-01-01')) $errors['dob'] = 'Enter a valid date of birth.';
        else {
            run("UPDATE students SET name=?,phone=?,sex=?,dob=?,address=?,state=?,country=?,occupation=?,bio=?,emergency_name=?,emergency_phone=?,age=COALESCE(?,age),updated_at=? WHERE id=?",
                [$d['name'], $d['phone'], $d['sex'], $d['dob'], $d['address'], $d['state'], $d['country'], $d['occupation'], $d['bio'], $d['emergency_name'], $d['emergency_phone'],
                 $d['dob'] ? max(10, (int)((time() - strtotime($d['dob'])) / 31557600)) : null, now(), $id]);
            flash('Profile saved.'); redirect('student-profile.php?tab=profile');
        }
    } elseif ($a === 'social') {
        $tab = 'social';
        $in = ['linkedin' => social_url(line(post('linkedin', 200)), 'linkedin'), 'github' => social_url(line(post('github', 200)), 'github'), 'instagram' => social_url(line(post('instagram', 200)), 'instagram'),
               'facebook' => social_url(line(post('facebook', 200)), 'facebook'), 'x_handle' => social_url(line(post('x_handle', 200)), 'x')];
        foreach ($in as $v) if ($v !== '' && !valid_url($v)) $errors['social'] = 'Each link must be a full address starting with https:// (or just your username).';
        if (!$errors) { run("UPDATE students SET linkedin=?,github=?,instagram=?,facebook=?,x_handle=?,updated_at=? WHERE id=?", [$in['linkedin'], $in['github'], $in['instagram'], $in['facebook'], $in['x_handle'], now(), $id]); flash('Social links saved.'); redirect('student-profile.php?tab=social'); }
        foreach ($in as $k => $v) $s[$k] = $v;
    } elseif ($a === 'photo') {
        $tab = 'profile';
        [$file, $fname, $ferr] = store_upload($_FILES['photo'] ?? null, STUDENT_PHOTO);
        if ($ferr) $errors['photo'] = $ferr === 'nofile' ? 'Choose a picture first.' : $ferr;
        else { delete_upload($s['photo']); run("UPDATE students SET photo=?, updated_at=? WHERE id=?", [$file, now(), $id]); flash('Profile picture updated.'); redirect('student-profile.php?tab=profile'); }
    } elseif ($a === 'add_hist') {
        $tab = 'history';
        $k = post('kind', 10) === 'work' ? 'work' : 'education'; $t = line(post('title', 120)); $o = line(post('org', 120));
        if ($t === '' || $o === '') $errors['hist'] = 'Enter at least the title and the organisation.';
        elseif ((int)qv("SELECT COUNT(*) FROM student_history WHERE student_id=?", [$id]) >= 20) $errors['hist'] = 'You can keep up to 20 entries.';
        else { run("INSERT INTO student_history(student_id,kind,title,org,from_year,to_year,note) VALUES(?,?,?,?,?,?,?)", [$id, $k, $t, $o, line(post('from_year', 4)), line(post('to_year', 7)), line(post('note', 200))]); flash('Entry added.'); redirect('student-profile.php?tab=history'); }
    } elseif ($a === 'del_hist') { run("DELETE FROM student_history WHERE id=? AND student_id=?", [(int)post('hid'), $id]); flash('Entry removed.'); redirect('student-profile.php?tab=history');
    } elseif ($a === 'vote') {
        $cv = (int)post('challenge_id'); $ev = (int)post('entry_id'); $okc = false; foreach (student_challenges($id) as $c) if ((int)$c['id'] === $cv && ($c['judging'] ?? '') === 'votes' && !$c['declared_at'] && $c['active']) $okc = true;
        $ent = q1("SELECT * FROM challenge_entries WHERE id=? AND challenge_id=? AND status='Approved'", [$ev, $cv]);
        if ($okc && $ent && (int)$ent['student_id'] !== $id) { run("INSERT INTO challenge_votes(challenge_id,entry_id,voter_id,created_at) VALUES(?,?,?,?) ON CONFLICT(challenge_id,voter_id) DO UPDATE SET entry_id=excluded.entry_id, created_at=excluded.created_at", [$cv, $ev, $id, now()]); flash('Your vote was counted. Thank you!'); }
        else flash('That vote could not be counted.', 'err');
        redirect('student-profile.php?tab=achievements#challenges');
    } elseif ($a === 'suggest') {
        $tab = 'achievements'; $t = line(post('title', 120)); $br = trim(post('brief', 1500)); $bn = line(post('badge_name', 60)); $em = line(post('badge_emoji', 8)) ?: '🎯'; $cat = challenge_cat(post('category', 40)); $jd = post('judging', 12) === 'votes' ? 'votes' : 'completion';
        if (mb_strlen($t) < 3 || mb_strlen($br) < 10) $errors['suggest'] = 'Give your challenge a title and explain what people must do.';
        elseif ($bn === '') $errors['suggest'] = 'Give your badge a name.';
        elseif (badge_name_taken($bn)) $errors['suggest'] = 'That badge name is already taken. Every challenge has its own unique badge, so choose a different name.';
        elseif ((int)qv("SELECT COUNT(*) FROM challenges WHERE student_by=? AND status='pending'", [$id]) >= 3) $errors['suggest'] = 'You already have 3 ideas waiting for approval. Please wait for them to be reviewed.';
        else {
            run("INSERT INTO challenges(title,brief,course_id,created_by,student_by,badge_name,badge_emoji,active,created_at,category,status,judging) VALUES(?,?,NULL,NULL,?,?,?,1,?,?, 'pending',?)", [$t, $br, $id, $bn, $em, now(), $cat, $jd]);
            foreach (q("SELECT email FROM admins WHERE role='super_admin' AND active=1 AND COALESCE(status,'active')='active'") as $sa) learn_mail($sa['email'], 'New student challenge idea: ' . $t, 'A student suggested a challenge', "{$s['name']} suggested a challenge: \"$t\" (badge: $bn).", 'Review it', 'admin/challenges.php', 'info', 'Challenge');
            flash('Thank you! Your challenge was sent for approval.'); redirect('student-profile.php?tab=achievements');
        }
    } elseif ($a === 'pw_link') {
        pw_reset_request('students', $s['email'], true); flash('Reset link sent. Check your email (it expires in one hour).'); redirect('student-profile.php?tab=security');
    } elseif ($a === 'challenge') {
        $tab = 'achievements'; $cid = (int)post('challenge_id'); $proof = trim(post('proof', 800)); $link = line(post('link', 300));
        $ch = null; foreach (student_challenges($id) as $c) if ((int)$c['id'] === $cid) $ch = $c;
        if (!$ch) $errors['challenge'] = 'That challenge is not open to you.';
        elseif ($ch['due_date'] && $ch['due_date'] < date('Y-m-d')) $errors['challenge'] = 'That challenge has passed its due date.';
        elseif (in_array($ch['entry_status'], ['Submitted', 'Approved'], true)) $errors['challenge'] = 'You have already sent an entry for this challenge.';
        elseif (mb_strlen($proof) < 10 && $link === '') $errors['challenge'] = 'Describe what you did (at least a sentence), or add a link to your work.';
        elseif ($link !== '' && !valid_url($link)) $errors['challenge'] = 'The link must start with https://';
        else {
            $en = (int)qv("SELECT id FROM enrollments WHERE student_id=? AND (? IS NULL OR course_id=?) AND status IN ('Active','Completed') ORDER BY id DESC LIMIT 1", [$id, $ch['course_id'], $ch['course_id']]);
            run("INSERT INTO challenge_entries(challenge_id,student_id,enrollment_id,proof,link,status,created_at) VALUES(?,?,?,?,?,'Submitted',?) ON CONFLICT(challenge_id,student_id) DO UPDATE SET proof=excluded.proof, link=excluded.link, status='Submitted', reviewer_note=NULL, created_at=excluded.created_at", [$cid, $id, $en ?: null, $proof, $link, now()]);
            if ($ch['created_by']) { $t = q1("SELECT email,name FROM admins WHERE id=? AND active=1", [$ch['created_by']]); if ($t) send_mail($t['email'], 'Challenge entry: ' . $ch['title'], "{$s['name']} sent an entry for the challenge \"{$ch['title']}\".\n\nReview it: " . site_url('admin/challenges.php?id=' . $cid)); }
            flash('Entry sent. Your tutor will review it and you will get the badge when it is approved.'); redirect('student-profile.php?tab=achievements');
        }
    } else {   // password, mfa_*, deactivate
        $tab = 'security';
        [$type, $msg, $codes, $out] = array_pad(security_post('students', $s, 8), 4, null);
        flash($msg, $type === 'ok' ? 'ok' : 'err');
        if ($out) redirect('student-login.php');
        $s = q1("SELECT * FROM students WHERE id=?", [$id]) ?: $s;
        if (!$codes) redirect('student-profile.php?tab=security');
    }
    $s = q1("SELECT * FROM students WHERE id=?", [$id]) ?: $s;
    if ($errors && ($a ?? '') === 'details' && isset($d)) foreach (['name', 'phone', 'sex', 'dob', 'address', 'state', 'country', 'occupation', 'bio', 'emergency_name', 'emergency_phone'] as $k) if (isset($d[$k])) $s[$k] = $d[$k];
}
$items = student_items($s); $pct = completeness_pct($items);
$err = fn($k) => isset($errors[$k]) ? '<div class="alert fail">' . e($errors[$k]) . '</div>' : '';
include __DIR__ . '/inc/head.php';
student_bar($s, 'student-profile.php');
echo '<section class="section sd"><div class="container">';
foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="alert ' . ($t === 'ok' ? 'ok' : 'fail') . '">' . e($m) . '</div>'; unset($_SESSION['flash']);
?>
<div class="sd-card" style="margin-bottom:14px"><?= progress_bar_html($pct, 'Profile completion') ?>
  <?php if ($pct < 100): ?><p class="muted small" style="margin:0">Still to add: <?= e(implode(' · ', array_column(array_filter($items, fn($i) => !$i[1]), 0))) ?></p><?php else: ?><p style="margin:0;color:#1A7F4B;font-weight:700">🎉 Your profile is 100% complete.</p><?php endif; ?></div>
<nav class="pf-tabs" aria-label="Profile sections"><?php foreach ($TABS as $k => $lab): ?><a href="student-profile.php?tab=<?= $k ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= e($lab) ?></a><?php endforeach; ?></nav>

<?php if ($tab === 'profile'): ?>
<div class="sd-grid"><div class="sd-card"><h2>Profile picture</h2><div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap"><?= student_photo_html($s, 96) ?>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="photo"><?= $err('photo') ?><div class="field"><label for="photo">Choose a picture (PNG or JPG)</label><input id="photo" name="photo" type="file" accept=".png,.jpg,.jpeg" required></div><button class="btn btn-primary sm" type="submit">Upload picture</button></form></div>
  <dl class="sd-kv" style="margin-top:18px"><dt>Student ID</dt><dd><b><?= e($s['student_code']) ?></b></dd><dt>Email</dt><dd><?= e($s['email']) ?></dd><dt>Member since</dt><dd><?= e(dt($s['created_at'])) ?></dd></dl></div>
 <div class="sd-card"><h2>About me</h2><p class="muted small">A few lines about you and what you want to achieve. Save it with your details below.</p><p><?= $s['bio'] ? nl2br(e($s['bio'])) : '<span class="muted">Nothing added yet.</span>' ?></p></div></div>
<form method="post" class="sd-card"><?= csrf_field() ?><input type="hidden" name="action" value="details"><h2>Personal details</h2><?= $err('name') . $err('phone') . $err('sex') . $err('dob') ?>
  <div class="field"><label for="bio">About me</label><textarea id="bio" name="bio" style="min-height:90px" maxlength="800" placeholder="Tell us about yourself and what you want to achieve"><?= e($s['bio']) ?></textarea></div>
  <div class="form-row"><div class="field"><label for="name">Full name <small class="muted">(printed on your certificate)</small></label><input id="name" name="name" value="<?= e($s['name']) ?>" required></div>
  <div class="field"><label for="phone">Phone</label><input id="phone" name="phone" value="<?= e($s['phone']) ?>" required></div></div>
  <div class="form-row"><div class="field"><label for="sex">Sex</label><select id="sex" name="sex"><?php foreach (SEXES as $x): ?><option <?= $s['sex'] === $x ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="dob">Date of birth</label><input id="dob" name="dob" type="date" value="<?= e($s['dob']) ?>"></div></div>
  <div class="field"><label for="address">Home address</label><input id="address" name="address" value="<?= e($s['address']) ?>" maxlength="200"></div>
  <div class="form-row"><div class="field"><label for="state">City / State</label><input id="state" name="state" value="<?= e($s['state'] ?: $s['location']) ?>"></div><div class="field"><label for="country">Country</label><input id="country" name="country" value="<?= e($s['country'] ?: 'Nigeria') ?>"></div></div>
  <div class="field"><label for="occupation">Current occupation</label><input id="occupation" name="occupation" value="<?= e($s['occupation']) ?>" placeholder="e.g. Student, Teacher, Unemployed"></div>
  <div class="form-row"><div class="field"><label for="em">Emergency contact name</label><input id="em" name="emergency_name" value="<?= e($s['emergency_name']) ?>"></div><div class="field"><label for="ep">Emergency contact phone</label><input id="ep" name="emergency_phone" value="<?= e($s['emergency_phone']) ?>"></div></div>
  <button class="btn btn-primary" type="submit">Save profile</button></form>

<?php elseif ($tab === 'history'): $hist = q("SELECT * FROM student_history WHERE student_id=? ORDER BY kind, COALESCE(NULLIF(to_year,''),'9999') DESC, id DESC", [$id]); ?>
<div class="sd-card" id="hist"><h2>Education and work history</h2><?= $err('hist') ?>
<?php foreach (['education' => 'Education', 'work' => 'Work experience'] as $k => $lab): $rows = array_filter($hist, fn($h) => $h['kind'] === $k); ?><h4><?= $lab ?></h4>
  <?php foreach ($rows as $h): ?><div class="sd-row"><span><b><?= e($h['title']) ?></b> · <?= e($h['org']) ?><br><small class="muted"><?= e(trim($h['from_year'] . ($h['to_year'] ? ' – ' . $h['to_year'] : ''))) ?><?= $h['note'] ? ' · ' . e($h['note']) : '' ?></small></span>
    <form method="post" data-confirm="Remove this entry?"><?= csrf_field() ?><input type="hidden" name="action" value="del_hist"><input type="hidden" name="hid" value="<?= (int)$h['id'] ?>"><button class="btn btn-outline-dark sm" type="submit">Remove</button></form></div><?php endforeach;
  if (!$rows) echo '<p class="muted small">None added yet (optional).</p>'; endforeach; ?>
  <form method="post" style="margin-top:18px"><?= csrf_field() ?><input type="hidden" name="action" value="add_hist"><h4>Add an entry</h4>
  <div class="form-row"><div class="field"><label for="hk">Type</label><select id="hk" name="kind"><option value="education">Education</option><option value="work">Work experience</option></select></div><div class="field"><label for="ht">Qualification or job title</label><input id="ht" name="title" maxlength="120" required></div></div>
  <div class="form-row"><div class="field"><label for="ho">School or company</label><input id="ho" name="org" maxlength="120" required></div><div class="form-row" style="grid-template-columns:1fr 1fr"><div class="field"><label for="hf">From (year)</label><input id="hf" name="from_year" maxlength="4" placeholder="2020"></div><div class="field"><label for="hy">To (year or Present)</label><input id="hy" name="to_year" maxlength="7" placeholder="2023"></div></div></div>
  <div class="field"><label for="hn">Note (optional)</label><input id="hn" name="note" maxlength="200"></div><button class="btn btn-primary sm" type="submit">Add entry</button></form></div>

<?php elseif ($tab === 'social'): ?>
<form method="post" class="sd-card"><?= csrf_field() ?><input type="hidden" name="action" value="social"><h2>Social media links</h2><p class="muted small">Paste the full link or just your username. These help tutors and employers find your work.</p><?= $err('social') ?>
  <div class="form-row"><div class="field"><label for="linkedin">LinkedIn</label><input id="linkedin" name="linkedin" value="<?= e($s['linkedin']) ?>" placeholder="https://linkedin.com/in/your-name"></div><div class="field"><label for="github">GitHub</label><input id="github" name="github" value="<?= e($s['github']) ?>" placeholder="https://github.com/your-name"></div></div>
  <div class="form-row"><div class="field"><label for="instagram">Instagram</label><input id="instagram" name="instagram" value="<?= e($s['instagram']) ?>" placeholder="https://instagram.com/your-name"></div><div class="field"><label for="facebook">Facebook</label><input id="facebook" name="facebook" value="<?= e($s['facebook']) ?>" placeholder="https://facebook.com/your-name"></div></div>
  <div class="field"><label for="x_handle">X (Twitter)</label><input id="x_handle" name="x_handle" value="<?= e($s['x_handle']) ?>" placeholder="https://x.com/your-name"></div><button class="btn btn-primary" type="submit">Save links</button></form>

<?php elseif ($tab === 'certificates'): $certs = q("SELECT e.*, c.title ctitle FROM enrollments e JOIN courses c ON c.id=e.course_id WHERE e.student_id=? AND e.cert_no IS NOT NULL ORDER BY e.cert_issued_at DESC", [$id]);
  $inprog = q("SELECT e.*, c.title ctitle FROM enrollments e JOIN courses c ON c.id=e.course_id WHERE e.student_id=? AND e.cert_no IS NULL AND e.status='Active'", [$id]); ?>
<div class="sd-card"><h2>My certificates</h2><p class="muted small">Certificates you earn from Empre Technologies appear here when you finish a course. Download or print them as PDF any time.</p>
<?php foreach ($certs as $c): ?><div class="sd-row" style="align-items:center"><span><b>🎓 <?= e($c['ctitle']) ?></b><br><small class="muted">Issued <?= e(dt($c['cert_issued_at'])) ?> · No. <?= e($c['cert_no']) ?> · <a href="verify.php?c=<?= e(urlencode($c['cert_no'])) ?>" target="_blank" rel="noopener">Verification page</a></small></span>
  <a class="btn btn-primary sm" href="student-cert.php?e=<?= (int)$c['id'] ?>#print" target="_blank" rel="noopener">Download certificate</a></div><?php endforeach;
if (!$certs): ?><p class="muted">You have not earned a certificate yet. Pass every required assessment, assignment and your capstone to unlock it.</p><?php endif; ?>
<?php foreach ($inprog as $c): $pr = learn_progress($c); ?><p class="small" style="margin:10px 0 0">In progress: <b><?= e($c['ctitle']) ?></b> · <?= (int)$pr['progress'] ?>% done</p><?php endforeach; ?></div>

<?php elseif ($tab === 'achievements'): badge_check_student($id); $badges = student_badges($id); $chal = student_challenges($id); $prizes = student_prizes($id); $coh = student_cohort($id); $nStudents = max(1, (int)qv("SELECT COUNT(*) FROM students"));
  $board = $coh !== '' ? cohort_badge_board($coh) : []; $rank = 0; foreach ($board as $i => $r) if ((int)$r['student_id'] === $id) $rank = $i + 1;
  $byCode = []; $byGrade = []; foreach ($badges as $b) { if ($b['code']) $byCode[$b['code']] = $b; if ($b['kind'] === 'grade') $byGrade[$b['name']] = ($byGrade[$b['name']] ?? 0) + 1; }
  $mine = q("SELECT * FROM challenges WHERE student_by=? ORDER BY id DESC", [$id]); ?>
<div class="sd-grid"><div class="sd-card"><h2>My badges</h2><p style="font-size:34px;font-weight:800;margin:0"><?= count($badges) ?> <small style="font-size:15px;font-weight:600" class="muted">badge<?= count($badges) === 1 ? '' : 's' ?> earned</small></p>
  <?php if ($coh !== '' && $board): ?><p class="muted small" style="margin:6px 0 0">Cohort: <b><?= e($coh) ?></b> · Your rank: <b>#<?= $rank ?></b> of <?= count($board) ?> by number of badges. The student with the most badges at the end of the cohort wins a prize!</p><?php endif; ?></div>
 <div class="sd-card"><h2>Prizes</h2><?php foreach ($prizes as $p): ?><p style="margin:0 0 8px">🏆 <b><?= e($p['title']) ?></b><br><small class="muted"><?= e($p['cohort']) ?><?= $p['note'] ? ' · ' . e($p['note']) : '' ?></small></p><?php endforeach; if (!$prizes) echo '<p class="muted">No prizes yet. Earn badges and join the community to win one at the end of the cohort.</p>'; ?></div></div>
<?php foreach (BADGE_CATS as $ck => [$clab, $ccol, $cdesc]): ?>
<div class="sd-card"><h2><?= e($clab) ?></h2><p class="muted small"><?= e($cdesc) ?>. <b>Locked</b> badges show what you can still earn.</p><div class="medals">
<?php if ($ck === 'grade'): foreach (array_reverse(BADGE_BANDS, true) as $min => $bb): $n = $byGrade[$bb[0]] ?? 0; echo medal_html(['name' => $bb[0], 'emoji' => $bb[1], 'category' => 'grade', 'kind' => 'grade'], $n > 0, ($min === 100 ? 'Score 100%' : 'Score ' . $min . '–' . ($min + 9) . '%') . ($n > 1 ? ' · earned ×' . $n : ''), badge_rarity(badge_holders('name', $bb[0]), $nStudents)[1]); endforeach;
elseif ($ck === 'weekly'): $nf = count(array_filter($badges, fn($b) => $b['code'] && str_starts_with($b['code'], 'face_'))); echo medal_html(['name' => 'Face of the Week', 'emoji' => '🌟', 'category' => 'weekly', 'kind' => 'weekly'], $nf > 0, 'Be the top achiever of a week' . ($nf > 1 ? ' · earned ×' . $nf : ''), badge_rarity(badge_holders('name', 'Face of the Week'), $nStudents)[1]);
  foreach ([['Cohort Champion', '🥇', 'Finish a cohort as the overall winner'], ['Cohort Runner-up', '🥈', 'Finish a cohort as the runner-up']] as [$wn, $we, $wd]) echo medal_html(['name' => $wn, 'emoji' => $we, 'category' => 'weekly', 'kind' => 'weekly'], (bool)array_filter($badges, fn($b) => $b['name'] === $wn), $wd, badge_rarity(badge_holders('name', $wn), $nStudents)[1]);
elseif ($ck === 'challenge'): $cb = array_filter($badges, fn($b) => $b['kind'] === 'challenge'); foreach ($cb as $b) { echo medal_html($b, true, (string)$b['note'], badge_rarity(badge_holders('challenge', (string)$b['challenge_id']), $nStudents)[1]); } echo $cb ? '' : '<p class="muted" style="grid-column:1/-1">No challenge badges yet. Pick a challenge below. Every challenge has its own unique badge.</p>';
else: foreach (BADGE_CATALOG as $code => $c): if ($c[0] !== $ck) continue; $got = $byCode[$code] ?? null; echo medal_html(['name' => $c[1], 'emoji' => $c[2], 'category' => $ck, 'kind' => 'activity'], (bool)$got, $c[3], badge_rarity(badge_holders('code', $code), $nStudents)[1]); endforeach; endif; ?>
</div></div><?php endforeach; ?>
<div class="sd-card" id="challenges"><h2>Challenges</h2><p class="muted small">Challenges can be about your course or about life: wellness, relationships, money, kindness and more. Complete one, send your proof, and earn its own unique badge when it is approved.</p><?= $err('challenge') ?>
<?php foreach ($chal as $c): $closed = ($c['due_date'] && $c['due_date'] < date('Y-m-d')) || $c['declared_at']; $jm = $c['judging'] ?? 'completion'; ?><div style="border-top:1px solid #eee;padding:14px 0"><b><?= e($c['badge_emoji']) ?> <?= e($c['title']) ?></b> <small class="muted">· <?= e($c['ctitle'] ?: ($c['category'] ?: 'General')) ?><?= $c['due_date'] ? ' · due ' . e(dt($c['due_date'])) : '' ?></small>
  <?php if ($c['brief']): ?><p style="margin:6px 0"><?= nl2br(e($c['brief'])) ?></p><?php endif; ?><p class="small" style="margin:4px 0">Badge: <b><?= e($c['badge_name'] ?: $c['title']) ?></b></p>
  <?php if ($jm !== 'completion'): ?><p class="small muted" style="margin:2px 0">The badge goes to the winner: <b><?= e(['graded' => 'highest score', 'votes' => 'most votes', 'activity' => 'most course activity'][$jm]) ?></b><?= (int)$c['winners'] > 1 ? ' (top ' . (int)$c['winners'] . ')' : '' ?>.</p><?php endif; ?>
  <?php if ($c['declared_at']): $wn = array_column(challenge_winners((int)$c['id']), 'name'); ?><p class="small" style="margin:4px 0">🏆 Winner<?= count($wn) === 1 ? '' : 's' ?>: <b><?= e(implode(', ', $wn) ?: 'none this time') ?></b></p><?php endif; ?>
  <?php if ($c['entry_status'] === 'Approved' && $jm === 'completion'): ?><span class="sd-pill ok">✓ Completed. Badge earned</span>
  <?php elseif ($c['entry_status'] === 'Approved' && $c['entry_winner']): ?><span class="sd-pill ok">🏆 You won! Badge earned</span>
  <?php elseif ($c['entry_status'] === 'Approved' && $c['declared_at']): ?><span class="sd-pill warn">Completed. Someone else won this time</span>
  <?php elseif ($c['entry_status'] === 'Approved'): ?><span class="sd-pill ok">✓ Entry accepted. Winner is picked when the challenge closes</span>
  <?php elseif ($c['entry_status'] === 'Submitted'): ?><span class="sd-pill warn">Waiting for review</span>
  <?php elseif ($closed || !$c['active']): ?><span class="sd-pill warn">Closed</span>
  <?php else: ?><?php if ($c['entry_status'] === 'Rejected'): ?><div class="alert fail" style="margin:6px 0">Sent back: <?= e((string)$c['entry_note']) ?> You can send a new entry.</div><?php endif; ?>
  <form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="challenge"><input type="hidden" name="challenge_id" value="<?= (int)$c['id'] ?>">
    <div class="field"><label>What did you do?</label><textarea name="proof" maxlength="800" style="min-height:70px" placeholder="Describe how you completed the challenge"></textarea></div>
    <div class="field"><label>Link to your work (optional)</label><input name="link" maxlength="300" placeholder="https://"></div><button class="btn btn-primary sm" type="submit">Submit my entry</button></form><?php endif; ?>
  <?php if ($jm === 'votes' && !$c['declared_at']): $ents = q("SELECT x.id, x.proof, x.link, s.name FROM challenge_entries x JOIN students s ON s.id=x.student_id WHERE x.challenge_id=? AND x.status='Approved' AND x.student_id<>? ORDER BY x.id", [$c['id'], $id]); if ($ents): ?>
  <details style="margin-top:10px"><summary><b>Vote for the best entry</b> (<?= count($ents) ?>)</summary><?php foreach ($ents as $en): ?><div style="border-top:1px solid #eee;padding:8px 0"><b><?= e(preg_replace('/^(\S+)\s.*?(\S)\S*$/u', '$1 $2.', $en['name'])) ?></b><p style="margin:4px 0"><?= nl2br(e((string)$en['proof'])) ?></p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="vote"><input type="hidden" name="challenge_id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="entry_id" value="<?= (int)$en['id'] ?>"><?= (int)$c['my_vote'] === (int)$en['id'] ? '<span class="sd-pill ok">✓ Your vote</span>' : '<button class="btn btn-outline-dark sm" type="submit">' . ($c['my_vote'] ? 'Move my vote here' : '👍 Vote') . '</button>' ?></form></div><?php endforeach; ?></details><?php endif; endif; ?></div><?php endforeach;
if (!$chal) echo '<p class="muted">No open challenges right now. Check back soon, or suggest one below.</p>'; ?></div>
<div class="sd-card" id="suggest"><h2>Suggest a challenge</h2><p class="muted small">Have an idea? Students, tutors and admins can all create challenges. Yours will go live for everyone after a tutor or admin approves it, and it gets its own unique badge.</p><?= $err('suggest') ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="suggest">
  <div class="field"><label>Challenge title</label><input name="title" maxlength="120" required placeholder="e.g. Write a thank-you note to someone who helped you"></div>
  <div class="field"><label>Topic</label><select name="category"><?php foreach (CHALLENGE_CATEGORIES as $k): if ($k === 'Course') continue; ?><option><?= e($k) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label>What must people do?</label><textarea name="brief" maxlength="1500" style="min-height:80px" required></textarea></div>
  <div class="field"><label>Name of the badge</label><input name="badge_name" maxlength="60" required placeholder="e.g. Grateful Heart"></div><div class="field"><label>Badge emoji <small class="muted">(the picture on your badge. Tap one or type your own)</small></label><input name="badge_emoji" id="bemo" maxlength="8" value="🎯" style="font-size:22px;width:90px"><?= emoji_picker_html('bemo') ?></div>
  <div class="field"><label>Who earns the badge?</label><select name="judging"><option value="completion">Everyone who completes it</option><option value="votes">The entry with the most votes</option></select></div>
  <button class="btn btn-primary sm" type="submit">Send for approval</button></form>
<?php if ($mine): ?><h3 style="margin-top:18px">My suggestions</h3><?php foreach ($mine as $m): ?><p style="margin:6px 0"><?= e($m['badge_emoji']) ?> <b><?= e($m['title']) ?></b> <span class="sd-pill <?= $m['status'] === 'live' ? 'ok' : 'warn' ?>"><?= $m['status'] === 'live' ? 'Live' : ($m['status'] === 'pending' ? 'Waiting for approval' : 'Not approved') ?></span></p><?php endforeach; endif; ?></div>

<?php elseif ($tab === 'community'): $me = community_points($id); $coh = student_cohort($id); $act = $coh !== '' ? cohort_activity($coh) : []; $mine = null; $rank = 0;
  foreach ($act as $i => $r) if ((int)$r['student_id'] === $id) { $mine = $r; $rank = $i + 1; } $prizes = array_filter(student_prizes($id), fn($p) => $p['category'] === 'community'); ?>
<div class="sd-grid"><div class="sd-card"><h2>My community activity</h2>
  <p style="font-size:34px;font-weight:800;margin:0"><?= $mine ? e($mine['pct']) : '0' ?>% <small style="font-size:15px;font-weight:600" class="muted">of your cohort's activity</small></p>
  <?= progress_bar_html((int)round($mine['pct'] ?? 0), 'Share of cohort activity') ?>
  <dl class="sd-kv"><dt>Posts</dt><dd><b><?= (int)$me['posts'] ?></b> <small class="muted">× <?= COMMUNITY_POINTS['post'] ?> points</small></dd><dt>Replies &amp; comments</dt><dd><b><?= (int)$me['replies'] ?></b> <small class="muted">× <?= COMMUNITY_POINTS['reply'] ?> points</small></dd><dt>Reactions given</dt><dd><b><?= (int)$me['reactions'] ?></b> <small class="muted">× <?= COMMUNITY_POINTS['reaction'] ?> point</small></dd><dt>Total points</dt><dd><b><?= (int)$me['points'] ?></b></dd>
  <?php if ($rank): ?><dt>Rank in cohort</dt><dd><b>#<?= $rank ?></b> of <?= count($act) ?></dd><?php endif; ?></dl>
  <a class="btn btn-primary sm" href="community.php">Go to the community</a></div>
 <div class="sd-card"><h2>Top of the cohort</h2><?php foreach (array_slice($act, 0, 3) as $i => $r): ?><p style="margin:0 0 8px"><?= ['🥇', '🥈', '🥉'][$i] ?> <b><?= e(explode(' ', $r['name'])[0]) ?></b> <small class="muted">· <?= e($r['pct']) ?>% · <?= (int)$r['points'] ?> points</small></p><?php endforeach; if (!$act) echo '<p class="muted">No activity yet. Be the first to post!</p>'; ?>
  <p class="muted small">At the end of the cohort, the student with the highest activity share wins a prize.</p><?php foreach ($prizes as $p): ?><p style="margin:8px 0 0">🏆 <b><?= e($p['title']) ?></b> <small class="muted">(<?= e($p['cohort']) ?>)</small></p><?php endforeach; ?></div></div>

<?php elseif ($tab === 'security'): echo security_panel_html('students', $s, 'student', $codes, 8, $s['email']); ?>
<div class="sd-card"><h2>Forgot your current password?</h2><p class="muted small">We can email a link to <b><?= e($s['email']) ?></b> so you can choose a new password without typing the old one.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pw_link"><button class="btn btn-outline-dark sm" type="submit">Email me a reset link</button></form></div>
<?php endif; ?>
<?php echo '</div></section>'; include __DIR__ . '/inc/foot.php';
