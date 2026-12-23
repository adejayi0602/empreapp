<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
$me = admin_user()['name'] ?? 'Admin'; $id = (int)($_GET['id'] ?? 0); $editErr = []; $editOpen = false; $ev = null;
$a = q1("SELECT a.*, c.title ctitle FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE a.id=?", [$id]); if (!$a) { flash('Applicant not found.', 'fail'); redirect('assessments.php'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 20); $back = 'assessment-view.php?id=' . $id;
    if ($act === 'invite') { if ($a['score'] === null) flash('This applicant has not finished the assessment yet.', 'fail'); elseif (sch_invite($id, $me)) flash('Congratulation email sent with a fresh ' . (int)sch('link_days') . '-day enrol link.'); else flash('Could not send.', 'fail'); }
    elseif ($act === 'exempt') { if (sch_exempt($id, $me, trim(post('note', 200)))) flash('Marked as Exception. The congratulation email with an enrol link has been sent, and the assessment is skipped.'); else flash('Could not exempt this applicant.', 'fail'); }
    elseif ($act === 'wa_invite') {   // opens WhatsApp with the enrolment message ready; the admin presses Send there
        $u = sch_wa_invite_url($a);
        if ($u === '') { flash(sch_wa_number((string)$a['phone']) === '' ? 'This phone number cannot be used for WhatsApp. Edit the details to correct it.' : 'There is no live enrolment link to send. Use Send congratulation email first.', 'fail'); }
        else {   // a same-site page that hands over to WhatsApp: the site's security policy does not let a form redirect straight to another site
            log_act('scholarship', $id, 'WhatsApp congratulation message opened by ' . $me);
            echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Opening WhatsApp</title><meta http-equiv="refresh" content="0;url=' . e($u) . '"></head><body style="font-family:system-ui,sans-serif;text-align:center;padding:60px 20px"><p>Opening WhatsApp for ' . e($a['name']) . '…</p><p><a href="' . e($u) . '" style="display:inline-block;background:#25D366;color:#073b1d;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:700">Open WhatsApp</a></p></body></html>'; exit;
        }
    }
    elseif ($act === 'nudge') { flash(!sch_can_nudge($a) ? 'Only applicants who are still at Applied can be reminded.' : (sch_nudge($id, $me) ? 'Reminder emailed.' : 'A reminder was already emailed in the last 12 hours.'), sch_can_nudge($a) && !empty($a['nudged_at']) && strtotime($a['nudged_at']) > time() - 12 * 3600 ? 'fail' : 'ok'); }
    elseif ($act === 'wa_nudge') {
        $u = sch_wa_nudge_url($a);
        if ($u === '') flash(!sch_can_nudge($a) ? 'Only applicants who are still at Applied can be reminded.' : 'This phone number cannot be used for WhatsApp. Edit the details to correct it.', 'fail');
        else {
            log_act('scholarship', $id, 'Reminder to take the assessment opened in WhatsApp by ' . $me);
            echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Opening WhatsApp</title><meta http-equiv="refresh" content="0;url=' . e($u) . '"></head><body style="font-family:system-ui,sans-serif;text-align:center;padding:60px 20px"><p>Opening WhatsApp for ' . e($a['name']) . '…</p><p><a href="' . e($u) . '" style="display:inline-block;background:#25D366;color:#073b1d;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:700">Open WhatsApp</a></p></body></html>'; exit;
        }
    }
    elseif ($act === 'waitlist_resend') { if (sch_waitlist_resend($id, $me)) flash('Waitlist email sent again.'); else flash('This applicant is not on the waitlist.', 'fail'); }
    elseif ($act === 'waitlist') { if (sch_waitlist($id, $me)) flash('Moved to the waitlist and emailed.'); else flash('Could not waitlist this applicant.', 'fail'); }
    elseif ($act === 'reopen') { sch_reopen($id, $me); flash('Assessment reopened. The applicant has been emailed a fresh link.'); }
    elseif ($act === 'resend_assess') { sch_send_assess_link($a); flash('Assessment link emailed again.'); }
    elseif ($act === 'extra_time') { $m = max(0, min(120, (int)post('extra_minutes', 4))); run("UPDATE sch_applicants SET extra_minutes=?, updated_at=? WHERE id=?", [$m, now(), $id]); log_act('scholarship', $id, "Extra time set to $m minutes (reasonable adjustment) by $me"); flash($m ? "Extra time of $m minutes saved. It applies the next time the assessment is started (use Reopen if they have already started)." : 'Extra time removed.'); }
    elseif ($act === 'delete') { if (!is_super()) { flash('Only the Super Admin can delete an applicant.', 'fail'); } else { sch_delete_applicant($id, $me); flash('Applicant and all their assessment data deleted.'); redirect('assessments.php'); } }
    elseif ($act === 'edit') {
        $ev = []; foreach (['name', 'age', 'sex', 'location', 'email', 'phone', 'course_id'] as $k) $ev[$k] = line(post($k, 120));
        $ev['laptop'] = post('laptop') === '1'; $ev['internet'] = post('internet') === '1';
        $res = sch_edit_applicant($a, $ev, $me); $editErr = $res['errors'];
        if ($editErr) { $editOpen = true; }   // stay on the page with the typed values and the problems shown
        else {
            flash($res['changed'] ? 'Details updated (' . implode(', ', $res['changed']) . ').' . (in_array('email', $res['changed'], true) && $a['status'] !== 'Invited' ? ' The assessment link was sent to the old email, so use Resend assessment link to send it to the new one.' : '') : 'No changes to save.');
            redirect($back);
        }
    }
    elseif ($act === 'notes') { run("UPDATE sch_applicants SET notes=?, updated_at=? WHERE id=?", [trim(post('notes', 1500)), now(), $id]); flash('Notes saved.'); }
    if (empty($editErr)) redirect($back);
}
$cut = sch_cutoff((int)$a['course_id']); $has = $a['score'] !== null; $pass = $has && sch_passed($a);
$att = q("SELECT * FROM sch_attempts WHERE applicant_id=? ORDER BY id DESC", [$id]);
$dupes = q("SELECT id,code,name,email FROM sch_applicants WHERE id<>? AND (replace(replace(phone,' ',''),'-','')=? OR lower(email)=lower(?))", [$id, str_replace([' ', '-'], '', (string)$a['phone']), $a['email']]);
$trail = q("SELECT * FROM activity WHERE entity='scholarship' AND entity_id=? ORDER BY id DESC LIMIT 30", [$id]);
$tickets = q("SELECT * FROM sch_tickets WHERE applicant_id=? ORDER BY id DESC", [$id]);
$bk = []; $last = null; foreach ($att as $t) if ($t['status'] === 'Submitted') { $last = $t; break; }
if ($last) { $ans = json_decode($last['answers'], true) ?: [];
    foreach (json_decode($last['qids'], true) ?: [] as $qid) { $qq = q1("SELECT section,correct FROM sch_questions WHERE id=?", [$qid]); if (!$qq) continue; $bk[$qq['section']]['t'] = ($bk[$qq['section']]['t'] ?? 0) + 1; if (($ans[$qid] ?? '') === $qq['correct']) $bk[$qq['section']]['c'] = ($bk[$qq['section']]['c'] ?? 0) + 1; } }
admin_head('Applicant ' . $a['code'], 'assess'); ?>
<p><a href="assessments.php">← All applicants</a></p>
<div class="grid g2">
<div class="card" style="margin:0"><h3><?= e($a['name']) ?> <?= sch_status_badge($a) ?><?= $a['late'] ? ' <span class="b b-pending">late registration</span>' : '' ?></h3>
<p class="muted small"><?= e($a['code']) ?> · applied <?= e(dt($a['applied_at'], 'j M Y, g:ia')) ?></p>
<table><tbody><tr><td class="muted">Course</td><td><b><?= e($a['ctitle']) ?></b></td></tr><tr><td class="muted">Email</td><td><?= e($a['email']) ?></td></tr><tr><td class="muted">Phone</td><td><?= e($a['phone']) ?> · <a href="https://wa.me/<?= e(preg_replace('/\D/', '', preg_replace('/^0/', '234', $a['phone']))) ?>" target="_blank" rel="noopener">WhatsApp</a></td></tr>
<tr><td class="muted">Age · sex</td><td><?= (int)$a['age'] ?> · <?= e($a['sex']) ?></td></tr><tr><td class="muted">Location</td><td><?= e($a['location']) ?></td></tr>
<tr><td class="muted">Referred by</td><td><?= !empty($a['referred']) ? '🤝 ' . e((string)$a['referrer_name']) : '<span class="muted">Not referred</span>' ?></td></tr>
<tr><td class="muted">Consent</td><td><?= $a['consent_at'] ? '✅ Terms and privacy notice accepted ' . e(dt($a['consent_at'], 'j M Y, g:ia')) : '<span class="muted">Not recorded (applied before consent was collected)</span>' ?></td></tr>
<?php if ($dupes): ?><tr><td class="muted">⚠ Possible duplicate</td><td><?php foreach ($dupes as $d): ?><a href="assessment-view.php?id=<?= (int)$d['id'] ?>"><?= e($d['code']) ?></a> (<?= e($d['name']) ?>) <?php endforeach; ?><span class="muted small">same phone number or email</span></td></tr><?php endif; ?>
<tr><td class="muted">Laptop and internet</td><td><?= $a['laptop'] && $a['internet'] ? '✅ Confirmed on the form. <span class="muted small">Verify before approving payment.</span>' : '❌ Not confirmed' ?></td></tr>
<?php if ($a['student_id']): ?><tr><td class="muted">Student record</td><td><a href="student.php?id=<?= (int)$a['student_id'] ?>">Open student →</a></td></tr><?php endif; ?></tbody></table>
<?php if (sch_can_edit($a)):
  $ev = $ev ?? ['name' => $a['name'], 'age' => (string)$a['age'], 'sex' => $a['sex'], 'location' => $a['location'], 'email' => $a['email'], 'phone' => $a['phone'], 'course_id' => (string)$a['course_id'], 'laptop' => (bool)$a['laptop'], 'internet' => (bool)$a['internet']];
  $ce = sch_course_editable($a); $er = fn($k) => !empty($editErr[$k]) ? '<div class="small" style="color:#b3261e">' . e($editErr[$k]) . '</div>' : '';
  $cl = q("SELECT id,title FROM courses WHERE active=1 OR id=? ORDER BY title", [(int)$a['course_id']]); ?>
<details <?= $editOpen ? 'open' : '' ?> style="margin-top:12px"><summary class="btn ghost sm" style="display:inline-block;cursor:pointer">✏️ Edit details</summary>
<form method="post" style="margin-top:10px"><div style="display:flex;gap:6px;align-items:center;margin-bottom:6px"><b>Edit applicant details</b><?= tip('Correct a mistake in what the applicant typed. Available until they become a student. Every change is recorded in History.') ?></div><?= csrf_field() ?><input type="hidden" name="action" value="edit"><?= $er('form') ?>
<div class="f"><label>Full name</label><input name="name" value="<?= e($ev['name']) ?>" required><?= $er('name') ?></div>
<div class="grid g2" style="gap:10px"><div class="f"><label>Age</label><input name="age" type="number" min="10" max="99" value="<?= e($ev['age']) ?>" required><?= $er('age') ?></div>
<div class="f"><label>Sex</label><select name="sex"><?php foreach (SEXES as $x): ?><option <?= $ev['sex'] === $x ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select><?= $er('sex') ?></div></div>
<div class="f"><label>Location (city / state)</label><input name="location" value="<?= e($ev['location']) ?>" required><?= $er('location') ?></div>
<div class="grid g2" style="gap:10px"><div class="f"><label>Email</label><input name="email" type="email" value="<?= e($ev['email']) ?>" required><?= $er('email') ?></div>
<div class="f"><label>Phone</label><input name="phone" value="<?= e($ev['phone']) ?>" required><?= $er('phone') ?></div></div>
<div class="f"><label>Course<?= $ce ? '' : tip('The course is locked once the applicant has started the assessment, because the questions and the cut-off depend on it.') ?></label>
<?php if ($ce): ?><select name="course_id"><?php foreach ($cl as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (string)$ev['course_id'] === (string)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select><?= $er('course_id') ?>
<?php else: ?><input value="<?= e($a['ctitle']) ?>" disabled><input type="hidden" name="course_id" value="<?= (int)$a['course_id'] ?>"><?php endif; ?></div>
<div style="display:flex;gap:18px;flex-wrap:wrap;margin:6px 0"><label><input type="checkbox" name="laptop" value="1" <?= $ev['laptop'] ? 'checked' : '' ?>> Has a laptop or computer</label><label><input type="checkbox" name="internet" value="1" <?= $ev['internet'] ? 'checked' : '' ?>> Has reliable internet</label></div>
<button class="btn">Save changes</button></form></details>
<?php endif; ?>
</div>
<div class="card" style="margin:0"><h3>Score</h3>
<?php if ($has): ?><div style="font-size:44px;font-weight:800;color:<?= $pass ? '#1A7F4B' : '#b3261e' ?>"><?= e(rtrim(rtrim(number_format((float)$a['score'], 1), '0'), '.')) ?>%</div>
<p><?= (int)$a['correct'] ?> of <?= (int)$a['total'] ?> correct · cut-off for this course <b><?= $cut ?>%</b> · <b><?= $pass ? 'above the cut-off' : 'below the cut-off' ?></b></p>
<?php foreach ($bk as $sk => $b): ?><div style="display:flex;justify-content:space-between;border-bottom:1px solid #eee;padding:4px 0"><span><?= e(SCH_SECTIONS[$sk] ?? $sk) ?></span><b><?= (int)($b['c'] ?? 0) ?> / <?= (int)$b['t'] ?></b></div><?php endforeach; ?>
<p class="muted small" style="margin-top:8px">Submitted <?= e(dt($a['scored_at'], 'j M Y, g:ia')) ?> · attempts used: <?= (int)$a['attempts'] ?></p>
<?php else: ?><p class="muted">No score yet. <?= $a['status'] === 'Assessing' ? 'The applicant has started the assessment.' : 'The applicant has not started the assessment.' ?></p><?php endif; ?></div></div>
<div class="card"><h3>Actions</h3><form method="post" style="display:flex;gap:8px;flex-wrap:wrap"><?= csrf_field() ?>
<?php if ($a['status'] !== 'Enrolled'): ?>
<button class="btn" name="action" value="invite" <?= $has ? '' : 'disabled' ?> onclick="return confirm('Send the congratulation email with an enrol link<?= $has && !$pass ? ' (this applicant is BELOW the cut-off)' : '' ?>?')">🎉 <?= $a['status'] === 'Invited' ? 'Send a new enrol link' : 'Send congratulation + enrol link' ?></button>
<button class="btn" style="background:#F77F00;border-color:#F77F00" name="action" value="exempt" onclick="return confirm('Skip the assessment, mark this applicant as Exception and email an enrol link?')">⭐ Exempt &amp; invite<?= !empty($a['referred']) ? ' (referred)' : '' ?></button>
<?php if ($a['status'] === 'Invited'): ?><button class="btn" style="background:#25D366;border-color:#25D366;color:#073b1d" name="action" value="wa_invite" formtarget="_blank" <?= sch_wa_invite_url($a) !== '' ? '' : 'disabled' ?>>💬 Notify on WhatsApp</button><?= tip('Opens WhatsApp with a short congratulation message asking this applicant to check their email for the next steps (the enrolment link is in that email). Available once they have been invited and the link has not expired.') ?><?php endif; ?>
<button class="btn ghost" name="action" value="waitlist" <?= $a['status'] !== 'Invited' ? '' : 'disabled' ?>>⏳ Move to waitlist</button>
<?php if ($a['status'] === 'Waitlisted'): ?><button class="btn ghost" name="action" value="waitlist_resend">📧 Resend waitlist email</button><?php endif; ?>
<button class="btn ghost" name="action" value="reopen" onclick="return confirm('Void the current attempt and let this applicant sit the assessment again?')">🔄 Reopen assessment (retake)</button>
<?php if (sch_can_nudge($a)): ?><button class="btn" name="action" value="nudge">⏰ Remind to take assessment</button><?= tip('Emails this applicant a reminder with their private assessment link. Only for applicants still at Applied. It cannot be sent twice within 12 hours.') ?>
<button class="btn" style="background:#25D366;border-color:#25D366;color:#073b1d" name="action" value="wa_nudge" formtarget="_blank" <?= sch_wa_nudge_url($a) !== '' ? '' : 'disabled' ?>>💬 Remind on WhatsApp</button><?= tip('Opens WhatsApp with a short reminder and their private assessment link, ready to send. Only for applicants still at Applied.') ?>
<?php if (!empty($a['nudge_count'])): ?><span class="muted small">Reminded by email <?= (int)$a['nudge_count'] ?>×, last <?= e(dt($a['nudged_at'], 'j M, g:i a')) ?></span><?php endif; ?>
<?php endif; ?>
<button class="btn ghost" name="action" value="resend_assess">📧 Resend assessment link</button>
<?php else: ?><span class="muted">Enrolled <?= e(dt($a['enrolled_at'])) ?>. Nothing more to do here. Payment is handled under Payments to confirm.</span><?php endif; ?></form>
<?php if ($a['status'] === 'Invited' && $a['token_expires']): ?><p class="muted small" style="margin-top:10px">Invited <?= e(dt($a['invited_at'], 'j M Y')) ?> · link <?= strtotime($a['token_expires']) < time() ? '<b style="color:#b3261e">expired</b>' : 'valid until' ?> <?= e(dt($a['token_expires'], 'j M Y')) ?> · emails sent: <?= (int)$a['invites'] ?></p><?php endif; ?></div>
<div class="grid g2"><div class="card" style="margin:0"><h3>Internal notes</h3><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="notes"><textarea name="notes" style="min-height:90px" placeholder="Visible to staff only"><?= e($a['notes']) ?></textarea><p><button class="btn sm">Save notes</button></p></form></div>
<div class="card" style="margin:0"><h3>Support requests <span class="badge"><?= count($tickets) ?></span></h3><?php foreach ($tickets as $t): ?><p><a href="support-tickets.php?id=<?= $t['id'] ?>"><b><?= e($t['code']) ?></b></a> · <?= e($t['kind']) ?> · <?= badge($t['status']) ?><br><span class="muted small"><?= e(ago($t['created_at'])) ?></span></p><?php endforeach; if (!$tickets) echo '<p class="muted">None.</p>'; ?>
<h3 style="margin-top:14px">Attempts</h3><?php foreach ($att as $t): ?><p class="small"><?= e(dt($t['started_at'], 'j M, g:ia')) ?> · <?= badge($t['status']) ?><?= $t['pct'] !== null ? ' · ' . e($t['pct']) . '%' : '' ?><?php if ((int)$t['leaves'] > 0): ?> · <span class="b <?= (int)$t['leaves'] >= 3 ? 'b-closed' : 'b-pending' ?>">left the page <?= (int)$t['leaves'] ?>×</span><?php endif; ?></p><?php endforeach; if (!$att) echo '<p class="muted">None.</p>'; ?></div></div>
<div class="grid g2"><div class="card" style="margin:0"><h3>Reasonable adjustment: extra time</h3><form method="post" style="display:flex;gap:8px;align-items:end"><?= csrf_field() ?><input type="hidden" name="action" value="extra_time"><div class="f" style="margin:0"><label>Extra minutes (on top of <?= (int)sch('minutes') ?>)</label><input type="number" name="extra_minutes" min="0" max="120" value="<?= (int)$a['extra_minutes'] ?>"></div><button class="btn sm">Save</button></form><p class="muted small" style="margin-top:8px">For applicants who asked for an adjustment (for example a disability). Recorded in the history.</p></div>
<div class="card" style="margin:0"><h3>History</h3><?php foreach ($trail as $t): ?><p class="small" style="margin:0 0 6px"><span class="muted"><?= e(dt($t['created_at'], 'j M, g:ia')) ?> · <?= e($t['admin']) ?></span><br><?= e($t['text']) ?></p><?php endforeach; if (!$trail) echo '<p class="muted">Nothing yet.</p>'; ?>
<?php if (is_super()): ?><form method="post" style="margin-top:14px" onsubmit="return confirm('Permanently delete this applicant and all their assessment data? This cannot be undone.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn sm ghost" style="color:#b3261e">Delete applicant data (right to erasure)</button></form><?php endif; ?></div></div>
<?php admin_foot();
