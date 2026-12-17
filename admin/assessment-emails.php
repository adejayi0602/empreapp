<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
$me = admin_user()['name'] ?? 'Admin';
$tab = in_array($_GET['tab'] ?? '', ['waitlist', 'all'], true) ? $_GET['tab'] : 'invited';
$fs = (string)($_GET['s'] ?? '');   // '', 'noproof', 'failed', 'confirmed'
$fq = trim((string)($_GET['q'] ?? ''));
$back = 'assessment-emails.php?' . http_build_query(array_filter(['tab' => $tab === 'invited' ? '' : $tab, 's' => $fs, 'q' => $fq]));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 20); @set_time_limit(300);
    if ($act === 'check') {
        @set_time_limit(180); $n = 0; $bad = '';
        $pend = q("SELECT id, provider_id FROM mail_log WHERE template='scholarship' AND provider_id IS NOT NULL AND (delivery IS NULL OR delivery NOT IN ('delivered','opened','clicked','bounced','complained','failed','suppressed')) ORDER BY id DESC LIMIT 40");
        foreach ($pend as $m) { $ev = resend_event($m['provider_id']); if ($ev === '') { $bad = $GLOBALS['mail_error'] ?? ''; break; } run("UPDATE mail_log SET delivery=?, delivery_at=? WHERE id=?", [$ev, now(), $m['id']]); $n++; }
        flash($bad !== '' ? "Could not check: $bad" : "Checked $n email(s) with Resend." . (count($pend) === 40 ? ' Click again to check more.' : ''), $bad !== '' ? 'fail' : 'ok');
    } elseif ($act === 'test') {
        $to = trim(post('to', 120));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) flash('Enter a valid email address for the test.', 'fail');
        else { $ok = sch_mail($to, 'Test email from Empre Technologies', 'Test email', "This is a test from the Empre admin, sent by $me. If you can read this, the site's emails are reaching you.\n\nIf it landed in spam, mark it as not spam so the congratulation emails arrive in the inbox too.", '', '', 'info', 'Test');
            flash($ok ? "Test email handed to the mail server for $to. Check the inbox and the spam folder." : 'The mail server refused the test email. PHP mail() may be disabled on the hosting.', $ok ? 'ok' : 'fail'); }
    } else {
        $ids = array_unique(array_map('intval', (array)($_POST['ids'] ?? []))); if ($act === 'resend1') $ids = [(int)post('id')];
        $n = 0; $bad = 0;
        foreach ($ids as $id) {
            $a = q1("SELECT * FROM sch_applicants WHERE id=?", [$id]); if (!$a || $a['status'] === 'Enrolled') continue;
            if ($a['status'] === 'Waitlisted') { $m = q1("SELECT * FROM mail_log WHERE lower(to_email)=lower(?) AND template='scholarship' AND subject LIKE '%waitlist%' ORDER BY id DESC LIMIT 1", [$a['email']]);
                if ($m && brand_send_html($m['to_email'], $m['subject'], (string)$m['body_html'], (string)$m['body_text'])) { log_mail($m['to_email'], $m['subject'], 'scholarship', 'sent', (string)$m['body_html'], (string)$m['body_text']); $n++; } else $bad++; continue; }
            // Invited: a fresh link is the safest resend (the old one may have expired, and only the newest link works)
            if (sch_invite($id, $me)) $n++; else $bad++;
        }
        flash("$n email(s) sent again" . ($bad ? ", $bad could not be sent." : '.') . ' Invited applicants get a fresh link, and the older link stops working.', $bad ? 'fail' : 'ok');
    }
    redirect($back);
}
$cond = $tab === 'waitlist' ? "a.waitlisted_at IS NOT NULL AND a.status='Waitlisted'" : ($tab === 'all' ? "(a.invited_at IS NOT NULL OR a.waitlisted_at IS NOT NULL)" : "a.invited_at IS NOT NULL");
$subj = $tab === 'waitlist' ? "m.subject LIKE '%waitlist%'" : "m.subject LIKE 'Congratulations!%'";
$sel = "SELECT a.id,a.code,a.name,a.email,a.phone,a.status,a.token_expires,a.invited_at,a.waitlisted_at,a.invites,a.link_opened_at,c.title ctitle,
 (SELECT status FROM mail_log m WHERE lower(m.to_email)=lower(a.email) AND m.template='scholarship' AND $subj ORDER BY m.id DESC LIMIT 1) mstatus,
 (SELECT created_at FROM mail_log m WHERE lower(m.to_email)=lower(a.email) AND m.template='scholarship' AND $subj ORDER BY m.id DESC LIMIT 1) msent,
 (SELECT error FROM mail_log m WHERE lower(m.to_email)=lower(a.email) AND m.template='scholarship' AND $subj ORDER BY m.id DESC LIMIT 1) merror,
 (SELECT delivery FROM mail_log m WHERE lower(m.to_email)=lower(a.email) AND m.template='scholarship' AND $subj ORDER BY m.id DESC LIMIT 1) mdelivery,
 (SELECT provider_id FROM mail_log m WHERE lower(m.to_email)=lower(a.email) AND m.template='scholarship' AND $subj ORDER BY m.id DESC LIMIT 1) mpid,
 (SELECT COUNT(*) FROM mail_log m WHERE lower(m.to_email)=lower(a.email) AND m.template='scholarship' AND $subj) mcount
 FROM sch_applicants a JOIN courses c ON c.id=a.course_id WHERE $cond";
$all = q($sel . " ORDER BY COALESCE(a.invited_at, a.waitlisted_at) DESC LIMIT 800");
function mail_state(array $r): array {   // [key, badge class, label, note]
    if ($r['status'] === 'Enrolled') return ['confirmed', 'b-active', 'Delivered ✓', 'Enrolled, so the email arrived'];
    if ($r['link_opened_at']) return ['confirmed', 'b-active', 'Delivered ✓', 'Opened the link ' . ago($r['link_opened_at'])];
    if (in_array($r['mdelivery'], ['bounced', 'complained', 'failed', 'suppressed'], true)) return ['failed', 'b-cancelled', 'Bounced', 'Resend reports: ' . $r['mdelivery'] . '. The address may be wrong or the inbox refused it. Check the address, then resend.'];
    if (in_array($r['mdelivery'], ['delivered', 'opened', 'clicked'], true)) return ['confirmed', 'b-active', 'Delivered ✓', 'Resend confirms it reached the inbox provider'];
    if (!$r['mstatus']) return ['noproof', 'b-pending', 'Not logged', 'Sent before the email log existed. Resend to be sure.'];
    if ($r['mstatus'] === 'failed') return ['failed', 'b-cancelled', 'Failed', ($r['merror'] ?: 'The mail server refused it.') . ' Fix it in Email settings, then resend.'];
    return ['noproof', 'b-pending', 'Sent, not confirmed', (resend_on() && $r['mpid'] ? 'Accepted by Resend ' . ago((string)$r['msent']) . ($r['mdelivery'] ? ' (' . $r['mdelivery'] . ')' : '') . '. Click “Check delivery status”.' : 'Handed to the mail server ' . ago((string)$r['msent']) . '. No click on the link yet.')];
}
$rows = []; $cnt = ['confirmed' => 0, 'noproof' => 0, 'failed' => 0];
foreach ($all as $r) { $st = mail_state($r); $r['_st'] = $st; $cnt[$st[0]]++;
    if ($fs !== '' && $st[0] !== $fs) continue;
    if ($fq !== '' && stripos($r['name'] . ' ' . $r['email'] . ' ' . $r['code'] . ' ' . $r['phone'], $fq) === false) continue;
    $rows[] = $r; }
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="scholarship-emails-' . date('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w'); fputcsv($o, ['Application no.', 'Name', 'Email', 'Phone', 'Course', 'Applicant status', 'Email sent', 'Times sent', 'Delivery', 'Link opened']);
    foreach ($rows as $r) fputcsv($o, [$r['code'], $r['name'], $r['email'], $r['phone'], $r['ctitle'], $r['status'], $r['msent'], $r['mcount'], $r['_st'][2], $r['link_opened_at']]);
    exit;
}
$qs = fn(array $x) => '?' . http_build_query(array_filter($x + ['tab' => $tab === 'invited' ? '' : $tab, 's' => $fs, 'q' => $fq], fn($v) => $v !== '' && $v !== null));
admin_head('Scholarship emails', 'assess'); ?>
<p><a href="assessments.php">← Assessments</a> · <a href="maillog.php">All emails sent by the site</a></p>
<div class="tabs"><a href="<?= e($qs(['tab' => ''])) ?>" class="<?= $tab === 'invited' ? 'on' : '' ?>">Congratulation emails</a><a href="<?= e($qs(['tab' => 'waitlist'])) ?>" class="<?= $tab === 'waitlist' ? 'on' : '' ?>">Waitlist emails</a><a href="<?= e($qs(['tab' => 'all'])) ?>" class="<?= $tab === 'all' ? 'on' : '' ?>">Both</a></div>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:14px">
<?php foreach ([['', count($all), 'contacted', '#373434'], ['confirmed', $cnt['confirmed'], 'delivered (link opened or enrolled)', '#1A7F4B'], ['noproof', $cnt['noproof'], 'sent, not confirmed', '#F77F00'], ['failed', $cnt['failed'], 'failed or bounced', '#b3261e']] as [$k, $n, $l, $c]): ?>
<a href="<?= e($qs(['s' => $k])) ?>" class="card" style="margin:0;text-align:center;padding:14px 10px;text-decoration:none;color:inherit"><div style="font-size:28px;font-weight:800;color:<?= $c ?>"><?= $n ?></div><div class="muted small"><?= $l ?></div></a><?php endforeach; ?></div>
<div class="card" style="padding:12px 16px;margin-bottom:14px"><b>What “delivered” means here.</b> <span class="muted small"><?= resend_on() ? 'Emails go through Resend, which reports whether each was delivered or bounced. Click “Check delivery status” to update the list. An email also counts as delivered once the applicant clicks the link. ' : '' ?>The site hands each email to your hosting’s mail server, and that is the most it can see. “Sent, not confirmed” means the server accepted it, but we cannot see the inbox. We mark an email <b>Delivered</b> only when the applicant clicks the link in it or enrols. If many show “not confirmed”, the emails are probably landing in spam. Send a test below, and ask applicants to check their spam or junk folder.</span></div>
<?php if (resend_on()): ?><form method="post" class="bar" style="margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="action" value="check"><button class="btn sm">🔄 Check delivery status with Resend</button> <span class="muted small">Asks Resend whether each email was delivered or bounced.</span></form><?php endif; ?>
<form method="post" class="bar" style="margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="action" value="test"><input name="to" type="email" placeholder="Send a test email to…" style="max-width:300px" required><button class="btn sm dark">Send test</button></form>
<form method="get" class="bar"><input type="hidden" name="tab" value="<?= e($tab === 'invited' ? '' : $tab) ?>"><input class="grow" name="q" placeholder="Search name, email, application no., phone" value="<?= e($fq) ?>">
<select name="s"><option value="">Any delivery status</option><option value="confirmed" <?= $fs === 'confirmed' ? 'selected' : '' ?>>Delivered</option><option value="noproof" <?= $fs === 'noproof' ? 'selected' : '' ?>>Sent, not confirmed</option><option value="failed" <?= $fs === 'failed' ? 'selected' : '' ?>>Failed</option></select>
<button class="btn dark">Filter</button><a class="btn ghost" href="<?= e($qs(['export' => 'csv'])) ?>">Export CSV</a></form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="resend">
<div style="margin-bottom:10px"><button class="btn sm" onclick="return chk('Send the email again to the selected applicants? Invited people get a fresh link.')">✉️ Resend to selected</button> <span class="muted small">Tick the people who did not get it.</span></div>
<div class="tw"><table><thead><tr><th><input type="checkbox" id="all" aria-label="Select all"></th><th>Applicant</th><th>Course</th><th>Email</th><th>Delivery</th><th>Link</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): [$k, $bc, $lab, $note] = $r['_st']; $wl = $r['status'] === 'Waitlisted'; ?><tr>
<td><?= $r['status'] === 'Enrolled' ? '' : '<input type="checkbox" name="ids[]" value="' . $r['id'] . '" class="pick">' ?></td>
<td><a href="assessment-view.php?id=<?= $r['id'] ?>"><b><?= e($r['name']) ?></b></a><br><span class="muted small"><?= e($r['code']) ?> · <?= e($r['email']) ?> · <?= e($r['phone']) ?></span></td>
<td><?= e($r['ctitle']) ?><br><?= sch_status_badge($r) ?></td>
<td><?= $wl ? 'Waitlist' : 'Congratulation' ?><br><span class="muted small"><?= $r['msent'] ? e(dt($r['msent'], 'd M Y, H:i')) : '—' ?><?= (int)$r['mcount'] > 1 ? ' · sent ' . (int)$r['mcount'] . ' times' : '' ?></span></td>
<td><span class="b <?= $bc ?>"><?= e($lab) ?></span><br><span class="muted small"><?= e($note) ?></span></td>
<td class="muted small"><?php if ($wl): ?>—<?php elseif ($r['status'] === 'Enrolled'): ?>Used<?php elseif ($r['token_expires'] && strtotime($r['token_expires']) < time()): ?><span style="color:#b3261e">Expired <?= e(dt($r['token_expires'])) ?></span><?php else: ?>Valid to <?= e(dt($r['token_expires'])) ?><?php endif; ?></td>
<td class="num"><?php if ($r['status'] !== 'Enrolled'): ?><button class="btn sm ghost" name="action" value="resend1" onclick="document.getElementById('one').value=<?= (int)$r['id'] ?>">Resend</button><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">Nobody has been emailed yet<?= $fs || $fq ? ' for this filter' : '' ?>. Invite applicants from <a href="assessments.php">Assessments</a>.</td></tr><?php endif; ?></tbody></table></div>
<input type="hidden" name="id" id="one" value=""></form>
<script>function chk(m){var n=document.querySelectorAll('.pick:checked').length;if(!n){alert('Tick at least one applicant first.');return false}return confirm(m+' ('+n+' selected)')}
var all=document.getElementById('all');if(all)all.addEventListener('change',function(e){document.querySelectorAll('.pick').forEach(function(c){c.checked=e.target.checked})});</script>
<?php admin_foot();
