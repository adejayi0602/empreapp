<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach();
$me = admin_user(); $own = teach_level() === 'own'; $isSuper = is_super();
if (!in_array(teach_level(), ['all', 'own'], true)) deny();   // moderators and managers can look at results but not run challenges
$myIds = my_course_ids();
$courses = $isSuper ? q("SELECT id,title FROM courses ORDER BY sort,title") : array_values(array_filter(q("SELECT id,title FROM courses ORDER BY sort,title"), fn($c) => in_array((int)$c['id'], $myIds, true)));
function ch_visible(array $c): bool { return can_review_challenge($c); }
$id = (int)($_GET['id'] ?? 0); $ch = $id ? q1("SELECT ch.*, c.title ctitle FROM challenges ch LEFT JOIN courses c ON c.id=ch.course_id WHERE ch.id=?", [$id]) : null;
if ($ch && !ch_visible($ch)) deny();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 20);
    if ($act === 'create' || $act === 'save') {
        $t = line(post('title', 120)); $brief = trim(post('brief', 1500)); $cid = (int)post('course_id'); $bn = line(post('badge_name', 60)); $em = line(post('badge_emoji', 8)) ?: '🎯'; $due = post('due_date', 10);
        $cidv = $cid ?: null; $cat = challenge_cat(post('category', 40));
        if (mb_strlen($t) < 3) flash('Give the challenge a title.', 'err');
        elseif (!$cidv && $cat === 'Course') flash('Pick a course, or choose a topic such as Wellness, Love & Relationships or Personal Growth for a general challenge.', 'err');
        elseif ($cidv && !$isSuper && !in_array($cidv, $myIds, true)) flash('You can only create course challenges for your own courses. Choose "General" for a challenge that is not about a course.', 'err');
        elseif (badge_name_taken($bn ?: $t, $act === 'save' && $ch ? (int)$ch['id'] : 0)) flash('That badge name is already taken. Every challenge has its own unique badge, so please choose a different name.', 'err');
        elseif ($due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) flash('Enter a valid due date.', 'err');
        elseif ($act === 'create') {
            $nid = run("INSERT INTO challenges(title,brief,course_id,created_by,badge_name,badge_emoji,due_date,active,created_at,category,status) VALUES(?,?,?,?,?,?,?,1,?,?,'live')", [$t, $brief, $cidv, $me['id'], $bn ?: $t, $em, $due ?: null, now(), $cat]);
            log_act('challenge', (int)$nid, 'Challenge created by ' . $me['name']); flash('Challenge created. Students on the course can see it in their Achievements tab.'); redirect('challenges.php?id=' . $nid);
        } else {
            if (!$ch) deny();
            run("UPDATE challenges SET title=?,brief=?,course_id=?,badge_name=?,badge_emoji=?,due_date=?,category=? WHERE id=?", [$t, $brief, $cidv, $bn ?: $t, $em, $due ?: null, $cat, $ch['id']]); flash('Challenge saved.'); redirect('challenges.php?id=' . $ch['id']);
        }
    } elseif ($ch) {
        if ($act === 'approve_ch' || $act === 'reject_ch') {
            if ($ch['status'] !== 'pending') redirect('challenges.php?id=' . $ch['id']);
            $ns = $act === 'approve_ch' ? 'live' : 'rejected'; $note = trim(post('note', 300));
            if ($ns === 'live' && badge_name_taken($ch['badge_name'] ?: $ch['title'], (int)$ch['id'])) { flash('Another badge already uses that name. Edit the badge name first, then approve.', 'err'); redirect('challenges.php?id=' . $ch['id']); }
            if ($ns === 'rejected' && mb_strlen($note) < 3) { flash('Tell the student briefly why it was not approved.', 'err'); redirect('challenges.php?id=' . $ch['id']); }
            run("UPDATE challenges SET status=?, reviewed_by=? WHERE id=?", [$ns, $me['id'], $ch['id']]);
            $sx = $ch['student_by'] ? q1("SELECT name,email FROM students WHERE id=?", [$ch['student_by']]) : null;
            if ($sx) learn_mail($sx['email'], $ns === 'live' ? 'Your challenge is live: ' . $ch['title'] : 'About your challenge idea: ' . $ch['title'], $ns === 'live' ? 'Your challenge is live! ' . ($ch['badge_emoji'] ?: '🎯') : 'Thank you for your idea', $ns === 'live' ? "Your challenge \"{$ch['title']}\" was approved. Other students can now take it and earn the badge \"" . ($ch['badge_name'] ?: $ch['title']) . "\"." : "Your challenge idea \"{$ch['title']}\" was not approved this time.\n\nNote: $note", 'Open Achievements', 'student-profile.php?tab=achievements', $ns === 'live' ? 'ok' : 'warn', 'Challenge');
            flash($ns === 'live' ? 'Challenge approved and live.' : 'Challenge declined.');
        } elseif ($act === 'toggle') { run("UPDATE challenges SET active=1-active WHERE id=?", [$ch['id']]); flash($ch['active'] ? 'Challenge closed to new entries.' : 'Challenge re-opened.'); }
        elseif ($act === 'delete') {
            if (!$isSuper && (int)$ch['created_by'] !== (int)$me['id']) deny();
            run("DELETE FROM challenge_entries WHERE challenge_id=?", [$ch['id']]); run("DELETE FROM challenges WHERE id=?", [$ch['id']]); flash('Challenge deleted. Badges already awarded stay with the students.'); redirect('challenges.php');
        } elseif ($act === 'approve' || $act === 'reject') {
            $en = q1("SELECT * FROM challenge_entries WHERE id=? AND challenge_id=?", [(int)post('eid'), $ch['id']]);
            if ($en) {
                $note = trim(post('note', 300)); $st = q1("SELECT name,email FROM students WHERE id=?", [$en['student_id']]);
                if ($act === 'approve') {
                    run("UPDATE challenge_entries SET status='Approved', reviewer_note=?, reviewed_by=?, reviewed_at=? WHERE id=?", [$note, $me['id'], now(), $en['id']]);
                    badge_award_challenge((int)$ch['id'], (int)$en['student_id'], $en['enrollment_id'] ? (int)$en['enrollment_id'] : null, (int)$me['id']);
                    learn_mail($st['email'], 'You earned a badge: ' . ($ch['badge_name'] ?: $ch['title']), 'Challenge completed! ' . ($ch['badge_emoji'] ?: '🎯'), "Your entry for the challenge \"{$ch['title']}\" was approved, and the badge \"" . ($ch['badge_name'] ?: $ch['title']) . "\" has been added to your Achievements." . ($note ? "\n\nTutor note: $note" : ''), 'See my badges', 'student-profile.php?tab=achievements', 'good', 'New badge');
                    flash('Approved. The badge was awarded.');
                } else {
                    if (mb_strlen($note) < 3) { flash('Tell the student briefly why the entry was not accepted.', 'err'); redirect('challenges.php?id=' . $ch['id']); }
                    run("UPDATE challenge_entries SET status='Rejected', reviewer_note=?, reviewed_by=?, reviewed_at=? WHERE id=?", [$note, $me['id'], now(), $en['id']]);
                    learn_mail($st['email'], 'Challenge update: ' . $ch['title'], 'Please try again', "Your entry for \"{$ch['title']}\" needs another look.\n\nTutor note: $note\n\nYou can send a new entry from your Achievements tab.", 'Open Achievements', 'student-profile.php?tab=achievements', 'warn', 'Challenge');
                    flash('Entry sent back to the student.');
                }
            }
        } elseif ($act === 'award') {
            $sid = (int)post('student_id'); $okS = false;
            foreach (award_candidates($ch) as $s) if ((int)$s['id'] === $sid) { $okS = $s; break; }
            if (!$okS) flash('Choose a student you can award.', 'err');
            elseif (badge_award_challenge((int)$ch['id'], $sid, (int)$okS['eid'], (int)$me['id'], 'Awarded by ' . $me['name'])) {
                run("INSERT INTO challenge_entries(challenge_id,student_id,enrollment_id,proof,status,reviewed_by,reviewed_at,created_at) VALUES(?,?,?,?,'Approved',?,?,?) ON CONFLICT(challenge_id,student_id) DO UPDATE SET status='Approved', reviewed_by=excluded.reviewed_by, reviewed_at=excluded.reviewed_at", [$ch['id'], $sid, $okS['eid'], 'Awarded directly by ' . $me['name'], $me['id'], now(), now()]);
                learn_mail($okS['email'], 'You earned a badge: ' . ($ch['badge_name'] ?: $ch['title']), 'Challenge completed! ' . ($ch['badge_emoji'] ?: '🎯'), "Your tutor awarded you the badge \"" . ($ch['badge_name'] ?: $ch['title']) . "\" for the challenge \"{$ch['title']}\".", 'See my badges', 'student-profile.php?tab=achievements', 'good', 'New badge');
                flash('Badge awarded to ' . $okS['name'] . '.');
            } else flash('That student already has this badge.', 'err');
        }
        redirect('challenges.php?id=' . $ch['id']);
    }
    redirect('challenges.php');
}
function award_candidates(array $ch): array {
    $w = "e.status IN ('Active','Completed')"; $p = [];
    if ($ch['course_id']) { $w .= ' AND e.course_id=?'; $p[] = $ch['course_id']; }
    $rows = q("SELECT s.id, s.name, s.email, e.id eid, e.course_id, e.tutor_id FROM enrollments e JOIN students s ON s.id=e.student_id WHERE $w ORDER BY s.name", $p);
    return array_values(array_filter($rows, fn($r) => can_grade_enrollment($r)));
}
$list = array_values(array_filter(q("SELECT ch.*, c.title ctitle, (SELECT COUNT(*) FROM challenge_entries x WHERE x.challenge_id=ch.id AND x.status='Submitted') pending,
    (SELECT COUNT(*) FROM badges b WHERE b.challenge_id=ch.id) awarded, (SELECT name FROM students WHERE id=ch.student_by) sname FROM challenges ch LEFT JOIN courses c ON c.id=ch.course_id ORDER BY ch.id DESC"), 'ch_visible'));
admin_head($ch ? 'Challenge: ' . $ch['title'] : 'Challenges & badges', 'challenges');
$form = function (?array $c) use ($courses, $isSuper) { $c = $c ?: ['title' => '', 'brief' => '', 'course_id' => '', 'badge_name' => '', 'badge_emoji' => '🎯', 'due_date' => '', 'category' => 'Course']; ?>
<div class="row"><div class="f"><label>Challenge title</label><input name="title" required maxlength="120" value="<?= e($c['title']) ?>"></div><div class="f"><label>Topic</label><select name="category"><?php foreach (CHALLENGE_CATEGORIES as $k): ?><option <?= ($c['category'] ?? 'Course') === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select><small class="muted">Choose "Course" for a course task, or any other topic for a general, non-academic challenge.</small></div>
<div class="f"><label>Course (only for "Course" challenges)</label><select name="course_id"><option value="">General (not tied to a course)</option><?php foreach ($courses as $x): ?><option value="<?= (int)$x['id'] ?>" <?= (int)$c['course_id'] === (int)$x['id'] ? 'selected' : '' ?>><?= e($x['title']) ?></option><?php endforeach; ?></select></div></div>
<div class="f"><label>What students must do</label><textarea name="brief" maxlength="1500" style="min-height:100px" placeholder="Describe the challenge and how they will prove they completed it"><?= e($c['brief']) ?></textarea></div>
<div class="row"><div class="f"><label>Badge name</label><input name="badge_name" maxlength="60" value="<?= e($c['badge_name']) ?>" placeholder="e.g. Bug Hunter"></div><div class="f"><label>Badge emoji</label><input name="badge_emoji" maxlength="8" value="<?= e($c['badge_emoji']) ?>"></div><div class="f"><label>Due date (optional)</label><input type="date" name="due_date" value="<?= e((string)$c['due_date']) ?>"></div></div>
<?php };
if ($ch): $entries = q("SELECT x.*, s.name sname, s.email FROM challenge_entries x JOIN students s ON s.id=x.student_id WHERE x.challenge_id=? ORDER BY x.status='Submitted' DESC, x.id DESC", [$ch['id']]); $cands = award_candidates($ch); ?>
<p><a href="challenges.php" class="muted">← All challenges</a></p>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save"><h3><?= e($ch['badge_emoji']) ?> <?= e($ch['title']) ?> <?= $ch['active'] ? badge('Open') : badge('Closed') ?></h3><p class="muted small">Created <?= e(dt($ch['created_at'])) ?> · <?= e($ch['ctitle'] ?: ($ch['category'] ?: 'General')) ?><?= $ch['status'] === 'pending' ? ' · <b>Student idea waiting for approval</b>' : '' ?></p><?php $form($ch); ?><button class="btn">Save challenge</button></form>
<?php if ($ch['status'] === 'pending'): ?><div class="card" style="border-left:5px solid #F77F00"><h3>Student challenge idea</h3><p class="muted">Review it, edit the details above if needed, then approve it to make it visible to every student, or decline with a short note.</p><form method="post" style="display:flex;gap:8px;flex-wrap:wrap"><?= csrf_field() ?><input name="note" placeholder="Note (needed to decline)" style="flex:1;min-width:220px"><button class="btn" name="action" value="approve_ch">Approve</button><button class="btn danger" name="action" value="reject_ch">Decline</button></form></div><?php endif; ?>
<div class="card"><h3>Entries from students (<?= count($entries) ?>)</h3><?php if (!$entries) echo '<p class="muted">No entries yet.</p>'; ?>
<?php foreach ($entries as $x): ?><div style="border-top:1px solid #eee;padding:12px 0"><b><?= e($x['sname']) ?></b> <?= badge($x['status']) ?> <span class="muted small"><?= e(dt($x['created_at'], 'd M Y, H:i')) ?></span>
  <p style="margin:6px 0"><?= nl2br(e((string)$x['proof'])) ?><?= $x['link'] ? '<br><a href="' . e($x['link']) . '" target="_blank" rel="noopener nofollow">' . e($x['link']) . '</a>' : '' ?></p>
  <?php if ($x['reviewer_note']): ?><p class="muted small">Note: <?= e($x['reviewer_note']) ?></p><?php endif; ?>
  <?php if ($x['status'] === 'Submitted' || $x['status'] === 'Rejected'): ?><form method="post" style="display:flex;gap:8px;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="eid" value="<?= $x['id'] ?>"><input name="note" placeholder="Note to the student (needed to reject)" style="flex:1;min-width:220px"><button class="btn sm" name="action" value="approve">✓ Approve &amp; award badge</button><button class="btn sm ghost" name="action" value="reject">Send back</button></form><?php endif; ?></div><?php endforeach; ?></div>
<div class="card"><h3>Award the badge directly</h3><form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end"><?= csrf_field() ?><input type="hidden" name="action" value="award"><div class="f" style="margin:0;min-width:260px"><label>Student</label><select name="student_id" required><option value="">Select a student…</option><?php foreach ($cands as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div><button class="btn">Award badge</button></form></div>
<div class="card"><form method="post" style="display:inline"><?= csrf_field() ?><button class="btn ghost" name="action" value="toggle"><?= $ch['active'] ? 'Close this challenge' : 'Re-open this challenge' ?></button></form>
  <form method="post" style="display:inline" data-confirm="Delete this challenge and its entries? Badges already awarded stay with students."><?= csrf_field() ?><button class="btn danger" name="action" value="delete">Delete</button></form></div>
<?php else: ?>
<div class="card"><h3>How challenges work</h3><p class="muted" style="margin:0">Create a challenge for one of your courses, or a general one on any topic such as wellness, love and relationships, money or kindness. Every challenge gets its own unique badge. Students (and other tutors) can also suggest challenges, which wait here for approval. Students see live challenges in their <b>Achievements</b> tab and send their proof (a short description and/or a link). When you approve an entry, the student gets the badge you set. You can also award a badge directly. Challenges made by any tutor work the same way. At the end of the cohort, the student with the most badges can win a prize (see <b>Cohort prizes</b>).</p></div>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="create"><h3>New challenge</h3><?php $form(null); ?><button class="btn">Create challenge</button></form>
<div class="card"><h3>Challenges (<?= count($list) ?>)</h3><div class="tw"><table><thead><tr><th>Challenge</th><th>Course</th><th>Due</th><th>Waiting</th><th>Badges given</th><th></th></tr></thead><tbody>
<?php foreach ($list as $c): ?><tr><td><b><?= e($c['badge_emoji']) ?> <?= e($c['title']) ?></b> <?= $c['active'] ? '' : badge('Closed') ?><?= $c['status'] === 'pending' ? ' <span class="badge" style="background:#fff3cd">Student idea: needs approval</span>' : ($c['status'] === 'rejected' ? badge('Declined') : '') ?><?= $c['sname'] ? '<br><small class="muted">by ' . e($c['sname']) . '</small>' : '' ?></td><td><?= e($c['ctitle'] ?: ($c['category'] ?: 'General')) ?></td><td><?= e($c['due_date'] ? dt($c['due_date']) : '—') ?></td><td><?= (int)$c['pending'] ?></td><td><?= (int)$c['awarded'] ?></td><td class="num"><a class="btn sm ghost" href="challenges.php?id=<?= $c['id'] ?>">Open</a></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="6" class="muted">No challenges yet.</td></tr>'; ?></tbody></table></div></div>
<?php endif; admin_foot();
