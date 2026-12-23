<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
$me = admin_user()['name'] ?? 'Admin';
$fc = (int)($_GET['course'] ?? 0); $fs = (string)($_GET['status'] ?? ''); $fr = (string)($_GET['result'] ?? ''); $fq = trim((string)($_GET['q'] ?? ''));
$fa = (string)($_GET['from'] ?? ''); $fb = (string)($_GET['to'] ?? ''); $fp = (string)($_GET['partner'] ?? '');
$STAT = ['Applied', 'Assessing', 'Scored', 'Invited', 'Enrolled', 'Waitlisted'];
$def = (int)sch('cutoff');
$cut = "COALESCE(c.assess_cutoff, $def)";
function sch_filter(): array {
    global $fc, $fs, $fr, $fq, $fa, $fb, $fp, $STAT, $cut; $w = []; $p = [];
    if ($fc) { $w[] = 'a.course_id=?'; $p[] = $fc; }
    if ($fp === 'none') $w[] = 'a.partner_id IS NULL'; elseif (ctype_digit($fp) && (int)$fp > 0) { $w[] = 'a.partner_id=?'; $p[] = (int)$fp; $w[] = PARTNER_LIVE; }
    if (in_array($fs, $STAT, true)) { $w[] = 'a.status=?'; $p[] = $fs; }
    if ($fr === 'referred') $w[] = 'a.referred=1'; elseif ($fr === 'exception') $w[] = 'a.exception=1'; elseif ($fr === 'above') $w[] = "a.score IS NOT NULL AND a.score >= $cut"; elseif ($fr === 'below') $w[] = "a.score IS NOT NULL AND a.score < $cut";
    if ($fq !== '') { $w[] = '(a.name LIKE ? OR a.code LIKE ? OR a.email LIKE ? OR a.phone LIKE ?)'; array_push($p, "%$fq%", "%$fq%", "%$fq%", "%$fq%"); }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fa)) { $w[] = 'date(a.applied_at)>=?'; $p[] = $fa; }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fb)) { $w[] = 'date(a.applied_at)<=?'; $p[] = $fb; }
    return [$w, $p];
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 20); @set_time_limit(300); $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    $ret = 'assessments.php?' . http_build_query(array_filter(['course' => $fc, 'status' => $fs, 'result' => $fr, 'q' => $fq, 'from' => $fa, 'to' => $fb, 'partner' => $fp]));
    if ($act === 'invite_above' || $act === 'waitlist_below') {   // everything currently shown that has a score and has not been acted on
        [$w, $p] = sch_filter(); $w[] = "a.status='Scored'"; $w[] = $act === 'invite_above' ? "a.score >= $cut" : "a.score < $cut";
        $ids = array_column(q("SELECT a.id FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE " . implode(' AND ', $w), $p), 'id'); $act = $act === 'invite_above' ? 'invite' : 'waitlist';
    }
    if ($act === 'nudge_all') {   // every Applied applicant in the current filter
        [$w, $p] = sch_filter(); $w[] = "a.status='Applied'";
        $ids = array_column(q("SELECT a.id FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE " . implode(' AND ', $w), $p), 'id'); $act = 'nudge';
    }
    $ok = 0; $skip = 0;
    foreach (array_unique($ids) as $id) {
        $a = q1("SELECT * FROM sch_applicants WHERE id=?", [$id]); if (!$a) continue;
        if ($act === 'exempt') { if ($a['status'] !== 'Enrolled' && sch_exempt($id, $me)) $ok++; else $skip++; }
        elseif ($act === 'waitlist_resend') { if (sch_waitlist_resend($id, $me)) $ok++; else $skip++; }
        elseif ($act === 'invite') { if ($a['score'] !== null && $a['status'] !== 'Enrolled' && sch_invite($id, $me)) $ok++; else $skip++; }
        elseif ($act === 'waitlist') { if (sch_waitlist($id, $me)) $ok++; else $skip++; }
        elseif ($act === 'nudge') { if (sch_nudge($id, $me)) $ok++; else $skip++; }
        elseif ($act === 'reopen') { if ($a['status'] !== 'Enrolled') { sch_reopen($id, $me); $ok++; } else $skip++; }
    }
    $word = ['invite' => 'congratulation email(s) sent', 'waitlist' => 'waitlist email(s) sent', 'exempt' => 'exception(s) invited to enrol, assessment skipped', 'waitlist_resend' => 'waitlist email(s) sent again', 'reopen' => 'assessment(s) reopened', 'nudge' => 'reminder email(s) sent'][$act] ?? 'done';
    flash("$ok $word" . ($skip ? ", $skip skipped (not at Applied, already reminded in the last 12 hours, already enrolled or already handled)." : '.')); redirect($ret);
}
[$w, $p] = sch_filter();
$rows = q("SELECT a.*, c.title ctitle, $cut cut, (SELECT code FROM partners WHERE id=a.partner_id) pcode, (SELECT name FROM partners WHERE id=a.partner_id) pname FROM sch_applicants a JOIN courses c ON c.id=a.course_id" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY (a.score IS NULL), a.score DESC, a.id DESC LIMIT 600", $p);
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="scholarship-applicants-' . date('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w'); fputcsv($o, ['Application no.', 'Name', 'Email', 'Phone', 'Course', 'Age', 'Sex', 'Location', 'Score %', 'Cut-off %', 'Status', 'Applied', 'Late registration', 'Referred by']);
    foreach ($rows as $r) fputcsv($o, [$r['code'], $r['name'], $r['email'], $r['phone'], $r['ctitle'], $r['age'], $r['sex'], $r['location'], $r['score'], $r['cut'], $r['status'], $r['applied_at'], $r['late'] ? 'yes' : '', $r['referrer_name'] ?? '']);
    exit;
}
$tot = sch_count_applicants(); $cap = (int)sch('apply_cap');
$cnt = array_column(q("SELECT status, COUNT(*) n FROM sch_applicants GROUP BY status"), 'n', 'status');
$above = (int)qv("SELECT COUNT(*) FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE a.status='Scored' AND a.score >= $cut");
$below = (int)qv("SELECT COUNT(*) FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE a.status='Scored' AND a.score < $cut");
$avg = qv("SELECT AVG(score) FROM sch_applicants WHERE score IS NOT NULL");
$courses = q("SELECT id,title FROM courses ORDER BY sort,title"); $win = sch_window();
$qs = http_build_query(array_filter(['course' => $fc, 'status' => $fs, 'result' => $fr, 'q' => $fq, 'from' => $fa, 'to' => $fb, 'partner' => $fp]));
admin_head('Assessments', 'assess');
$tile = fn($n, $l, $c = '#373434') => '<div class="card" style="margin:0;text-align:center;padding:14px 10px"><div style="font-size:28px;font-weight:800;color:' . $c . '">' . $n . '</div><div class="muted small">' . $l . '</div></div>'; ?>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px;margin-bottom:14px">
<?= $tile($tot . ($cap > 0 ? ' / ' . $cap : ''), 'applications' . ($cap > 0 && $tot >= $cap ? ' (FULL)' : ''), $cap > 0 && $tot >= $cap ? '#b3261e' : '#F77F00') ?>
<?= $tile((int)($cnt['Scored'] ?? 0), 'scored, awaiting review') ?><?= $tile($above, 'above cut-off, not yet invited', '#1A7F4B') ?><?= $tile($below, 'below cut-off, not yet handled', '#b3261e') ?>
<?= $tile((int)($cnt['Invited'] ?? 0), 'invited') ?><?= $tile((int)($cnt['Enrolled'] ?? 0), 'enrolled', '#1A7F4B') ?><?= $tile((int)($cnt['Waitlisted'] ?? 0), 'waitlisted') ?><?= $tile($avg !== false && $avg !== null ? round((float)$avg) . '%' : '—', 'average score') ?></div>
<p class="muted small" style="margin:-4px 0 12px">Default cut-off <b><?= $def ?>%</b> (a course can have its own, see <a href="assessment-settings.php">Intake settings</a>). Applications: <b><?= e($win['state']) ?></b><?= $win['msg'] ? ' · ' . e($win['msg']) : '' ?>.</p>
<form class="bar" method="get"><input class="grow" name="q" placeholder="Search name, application no., email, phone…" value="<?= e($fq) ?>">
<select name="course"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= $fc === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['title']) ?></option><?php endforeach; ?></select>
<select name="status"><option value="">Any status</option><?php foreach ($STAT as $s): ?><option <?= $fs === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
<select name="result"><option value="">Any score</option><option value="above" <?= $fr === 'above' ? 'selected' : '' ?>>At or above cut-off</option><option value="below" <?= $fr === 'below' ? 'selected' : '' ?>>Below cut-off</option><option value="referred" <?= $fr === 'referred' ? 'selected' : '' ?>>🤝 Referred applicants</option><option value="exception" <?= $fr === 'exception' ? 'selected' : '' ?>>⭐ Exceptions</option></select>
<select name="partner" title="Referred by a partner"><option value="">Any source</option><option value="none" <?= $fp === 'none' ? 'selected' : '' ?>>Direct (no partner)</option><?php foreach (q("SELECT id,code,name FROM partners ORDER BY name") as $pt): ?><option value="<?= (int)$pt['id'] ?>" <?= $fp === (string)$pt['id'] ? 'selected' : '' ?>><?= e($pt['name']) ?> (<?= e($pt['code']) ?>)</option><?php endforeach; ?></select>
<input type="date" name="from" value="<?= e($fa) ?>" title="Applied from"><input type="date" name="to" value="<?= e($fb) ?>" title="Applied to">
<button class="btn dark">Filter</button><a class="btn ghost" href="?<?= e($qs . ($qs ? '&' : '')) ?>export=csv">Export CSV</a><a class="btn ghost" href="assessment-emails.php">📧 Emails sent &amp; delivery</a><a class="btn ghost" href="assessment-feedback.php">💬 Feedback &amp; referrals</a></form>
<?php if (trim(sch('waitlist_url')) === ''): ?><div class="alert warn">The WhatsApp group link is not set yet, so waitlist emails go out without it. Add it under <a href="assessment-settings.php">Intake settings</a>, then use “Resend waitlist email”.</div><?php endif; ?>
<form method="post" id="bulk" class="card"><?= csrf_field() ?>
<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
<b>With selected:</b>
<button class="btn sm" name="action" value="invite" onclick="return chk('Send the congratulation email with an enrol link to the selected applicants?')">🎉 Send congratulation</button>
<button class="btn sm" style="background:#F77F00;border-color:#F77F00" name="action" value="exempt" onclick="return chk('EXEMPT the selected applicants from the assessment, mark them as Exception and email them an enrol link? This works for referred applicants and for anyone else you choose.')">⭐ Exempt &amp; invite</button>
<button class="btn sm ghost" name="action" value="waitlist" onclick="return chk('Move the selected applicants to the waitlist? They get the waitlist email with the WhatsApp group link straight away. This works with or without a score.')">⏳ Move to waitlist</button>
<button class="btn sm ghost" name="action" value="waitlist_resend" onclick="return chk('Send the waitlist email with the WhatsApp group link again to the selected waitlisted applicants?')">📧 Resend waitlist email</button>
<button class="btn sm ghost" name="action" value="nudge" onclick="return chk('Email a reminder to take the assessment to the selected applicants? Only those still at Applied receive it.')">⏰ Remind to take assessment</button><?= tip('Emails a reminder with their private assessment link. Only applicants still at Applied are sent one, and nobody is emailed twice within 12 hours.') ?>
<button class="btn sm ghost" name="action" value="reopen" onclick="return chk('Void the selected assessments and let those applicants sit it again?')">🔄 Reopen assessment</button>
<span class="muted small" style="margin-left:auto">Or act on everyone shown:</span>
<button class="btn sm ghost" name="action" value="nudge_all" onclick="return confirm('Email a reminder to take the assessment to EVERY applicant shown here who is still at Applied?')">⏰ Remind all Applied</button>
<button class="btn sm" name="action" value="invite_above" onclick="return confirm('Email EVERY scored applicant shown here who is at or above the cut-off and not yet invited?')">🎉 Invite all above cut-off</button>
<button class="btn sm ghost" name="action" value="waitlist_below" onclick="return confirm('Waitlist EVERY scored applicant shown here who is below the cut-off and not yet handled?')">⏳ Waitlist all below</button></div>
<?php foreach (['course' => $fc, 'status' => $fs, 'result' => $fr, 'q' => $fq, 'from' => $fa, 'to' => $fb, 'partner' => $fp] as $k => $v): if ($v): ?><input type="hidden" name="<?= $k ?>" value="<?= e((string)$v) ?>"><?php endif; endforeach; ?>
<div class="tw"><table><thead><tr><th><input type="checkbox" id="all" aria-label="Select all"></th><th>Applicant</th><th>Course</th><th class="num">Score</th><th>Result</th><th>Status</th><th>Applied</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $has = $r['score'] !== null; $pass = $has && (float)$r['score'] >= (int)$r['cut']; ?><tr>
<td><input type="checkbox" name="ids[]" value="<?= $r['id'] ?>" class="pick"></td>
<td><a href="assessment-view.php?id=<?= $r['id'] ?>"><b><?= e($r['name']) ?></b></a><?= $r['late'] ? ' <span class="b b-pending">late</span>' : '' ?><br><span class="muted small"><?= e($r['code']) ?> · <?= e($r['email']) ?> · <?= e($r['phone']) ?><?= !empty($r['referred']) ? '<br>🤝 Referred by ' . e((string)$r['referrer_name']) : '' ?></span></td>
<td><?= e($r['ctitle']) ?><?= $r['pcode'] ? '<br><span class="b b-pending" title="' . e($r['pname']) . '">🤝 ' . e($r['pcode']) . '</span>' : '' ?></td>
<td class="num"><?= $has ? '<b>' . e(rtrim(rtrim(number_format((float)$r['score'], 1), '0'), '.')) . '%</b><br><span class="muted small">' . (int)$r['correct'] . '/' . (int)$r['total'] . '</span>' : '—' ?></td>
<td><?= $has ? ($pass ? '<span class="b b-active">Above ' . (int)$r['cut'] . '%</span>' : '<span class="b b-cancelled">Below ' . (int)$r['cut'] . '%</span>') : '<span class="muted small">no score</span>' ?></td>
<td><?= sch_status_badge($r) ?></td><td class="muted small"><?= e(dt($r['applied_at'])) ?></td>
<td class="num"><?php if (sch_wa_nudge_url($r) !== ''): ?><button class="btn sm" style="background:#25D366;border-color:#25D366;color:#073b1d" formaction="assessment-view.php?id=<?= (int)$r['id'] ?>" formtarget="_blank" name="action" value="wa_nudge" title="Remind on WhatsApp to take the assessment" aria-label="Remind on WhatsApp to take the assessment">💬</button> <?php endif; ?><?php if (sch_wa_invite_url($r) !== ''): ?><button class="btn sm" style="background:#25D366;border-color:#25D366;color:#073b1d" formaction="assessment-view.php?id=<?= (int)$r['id'] ?>" formtarget="_blank" name="action" value="wa_invite" title="Notify on WhatsApp: asks them to check their email" aria-label="Notify on WhatsApp">💬</button> <?php endif; ?><a class="btn sm ghost" href="assessment-view.php?id=<?= $r['id'] ?>">Open</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No applicants match.</td></tr><?php endif; ?></tbody></table></div></form>
<script>function chk(m){var n=document.querySelectorAll('.pick:checked').length;if(!n){alert('Tick at least one applicant first.');return false}return confirm(m+' ('+n+' selected)')}
document.getElementById('all').addEventListener('change',function(e){document.querySelectorAll('.pick').forEach(function(c){c.checked=e.target.checked})});</script>
<?php admin_foot();
