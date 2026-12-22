<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
$me = admin_user(); $id = (int)($_GET['id'] ?? 0);
$staff = q("SELECT id,name,role FROM admins WHERE active=1 AND role IN ('super_admin','manager','intake','billing') ORDER BY name");
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 16); $id = (int)post('id', 10); $t = q1("SELECT * FROM sch_tickets WHERE id=?", [$id]); if (!$t) redirect('support-tickets.php');
    $ap = $t['applicant_id'] ? q1("SELECT * FROM sch_applicants WHERE id=?", [$t['applicant_id']]) : null;
    if ($act === 'assign') { $to = (int)post('assigned_to', 10) ?: null; run("UPDATE sch_tickets SET assigned_to=?, status=CASE WHEN status='Open' AND ? IS NOT NULL THEN 'In progress' ELSE status END, updated_at=? WHERE id=?", [$to, $to, now(), $id]); flash('Assigned.'); }
    elseif ($act === 'status') { $st = post('status', 12); if (in_array($st, ['Open', 'In progress', 'Resolved'], true)) run("UPDATE sch_tickets SET status=?, updated_at=? WHERE id=?", [$st, now(), $id]); flash('Status updated.'); }
    elseif ($act === 'reply') {
        $msg = trim(post('reply', 3000)); if (mb_strlen($msg) < 3) flash('Write a reply first.', 'fail');
        else { run("UPDATE sch_tickets SET reply=CASE WHEN reply='' THEN ? ELSE reply || char(10) || char(10) || ? END, status=?, updated_at=? WHERE id=?", [dt(now(), 'j M g:ia') . ' ' . $me['name'] . ': ' . $msg, dt(now(), 'j M g:ia') . ' ' . $me['name'] . ': ' . $msg, post('resolve', 1) === '1' ? 'Resolved' : 'In progress', now(), $id]);
            sch_mail($t['email'], 'Re: your scholarship request ' . $t['code'], 'A reply from Empre Academy', $msg . "\n\nReference: {$t['code']}", '', '', 'info', 'Support'); flash('Reply emailed to ' . $t['email'] . '.'); }
    }
    elseif ($act === 'reopen' && $ap) { sch_reopen((int)$ap['id'], $me['name']); run("UPDATE sch_tickets SET status='Resolved', reply=reply || char(10) || ? , updated_at=? WHERE id=?", [dt(now(), 'j M g:ia') . ' ' . $me['name'] . ': assessment reopened', now(), $id]); flash('Assessment reopened. The applicant was emailed a fresh link.'); }
    elseif ($act === 'reenrol' && $ap) {   // reconsidered: the person may retake the assessment, the new link goes to the address they wrote from
        if (strtolower($ap['email']) !== strtolower($t['email'])) { run("UPDATE sch_applicants SET email=?, notes=notes || char(10) || ?, updated_at=? WHERE id=?", [$t['email'], dt(now(), 'j M Y') . ': e-mail changed from ' . $ap['email'] . ' after re-enrolment request ' . $t['code'], now(), (int)$ap['id']]); }
        sch_reopen((int)$ap['id'], $me['name']); run("UPDATE sch_tickets SET status='Resolved', reply=reply || char(10) || ? , updated_at=? WHERE id=?", [dt(now(), 'j M g:ia') . ' ' . $me['name'] . ': re-enrolment approved, assessment link emailed', now(), $id]); flash('Re-enrolment approved. The person was emailed a link to retake the assessment.');
    }
    elseif ($act === 'newlink' && $ap && $ap['score'] !== null) { sch_invite((int)$ap['id'], $me['name']); run("UPDATE sch_tickets SET status='Resolved', reply=reply || char(10) || ? , updated_at=? WHERE id=?", [dt(now(), 'j M g:ia') . ' ' . $me['name'] . ': new enrol link sent', now(), $id]); flash('A new enrol link was emailed.'); }
    elseif ($act === 'newlink') flash('This request is not linked to a scored applicant.', 'fail');
    redirect('support-tickets.php?id=' . $id);
}
$t = $id ? q1("SELECT t.*, a.code app_code, a.status app_status, a.score app_score, a.id aid FROM sch_tickets t LEFT JOIN sch_applicants a ON a.id=t.applicant_id WHERE t.id=?", [$id]) : null;
$fs = (string)($_GET['status'] ?? 'Open');
admin_head('Support requests', 'tickets');
if ($t): $names = array_column($staff, 'name', 'id'); ?>
<p><a href="support-tickets.php">← All requests</a></p>
<div class="grid g2"><div class="card" style="margin:0"><h3><?= e($t['code']) ?> · <?= e($t['kind']) ?> <?= badge($t['status']) ?></h3>
<p class="muted small">From <b><?= e($t['name']) ?></b> · <?= e($t['email']) ?> · <?= e($t['phone']) ?> · <a target="_blank" rel="noopener" href="https://wa.me/<?= e(preg_replace('/\D/', '', preg_replace('/^0/', '234', $t['phone']))) ?>">WhatsApp</a> · <?= e(dt($t['created_at'], 'j M, g:ia')) ?></p>
<p style="white-space:pre-wrap;background:#faf9f8;border-radius:10px;padding:12px"><?= e($t['message']) ?></p>
<?php if ($t['aid']): ?><p>Applicant: <a href="assessment-view.php?id=<?= $t['aid'] ?>"><b><?= e($t['app_code']) ?></b></a> · <?= e($t['app_status']) ?><?= $t['app_score'] !== null ? ' · ' . e($t['app_score']) . '%' : '' ?></p><?php else: ?><p class="muted small">No applicant record matched this email or application number.</p><?php endif; ?>
<?php if ($t['reply']): ?><h3 style="margin-top:14px">Conversation</h3><p style="white-space:pre-wrap;font-size:14px"><?= e($t['reply']) ?></p><?php endif; ?></div>
<div class="card" style="margin:0"><h3>Handle this request</h3>
<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $t['id'] ?>"><input type="hidden" name="action" value="assign">
<select name="assigned_to"><option value="">Unassigned</option><?php foreach ($staff as $s): ?><option value="<?= $s['id'] ?>" <?= (int)$t['assigned_to'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select><button class="btn sm">Assign staff</button>
<?php if ((int)$t['assigned_to'] !== (int)$me['id']): ?><button class="btn sm ghost" name="assigned_to" value="<?= (int)$me['id'] ?>">Take it myself</button><?php endif; ?></form>
<?php if ($t['assigned_to']): ?><p class="muted small" style="margin-top:-4px">Assigned to <b><?= e($names[$t['assigned_to']] ?? 'staff') ?></b></p><?php endif; ?>
<?php if ($t['aid']): ?><form method="post" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $t['id'] ?>">
<?php if ($t['kind'] === 'Re-enrolment request'): ?><button class="btn" name="action" value="reenrol" onclick="return confirm('Approve re-enrolment and email a link to retake the assessment?')">✅ Approve re-enrolment (email assessment link)</button><?php endif; ?>
<button class="btn" name="action" value="reopen" onclick="return confirm('Void this applicant\'s attempt and open the assessment again?')">🔄 Reopen assessment</button>
<button class="btn ghost" name="action" value="newlink" <?= $t['app_score'] !== null ? '' : 'disabled' ?> onclick="return confirm('Email a new enrol link?')">🔗 Send new enrol link</button></form><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $t['id'] ?>"><input type="hidden" name="action" value="reply"><div class="f"><label>Reply by email</label><textarea name="reply" style="min-height:110px" placeholder="Your reply is emailed to <?= e($t['email']) ?>"></textarea></div>
<label style="display:flex;gap:8px;align-items:center;margin:6px 0"><input type="checkbox" name="resolve" value="1"> Mark as resolved</label><button class="btn">Send reply</button></form>
<form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $t['id'] ?>"><input type="hidden" name="action" value="status"><select name="status"><?php foreach (['Open', 'In progress', 'Resolved'] as $s): ?><option <?= $t['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select> <button class="btn sm ghost">Set status</button></form></div></div>
<?php else:
$cnt = array_column(q("SELECT status, COUNT(*) n FROM sch_tickets GROUP BY status"), 'n', 'status');
$rows = q("SELECT t.*, ad.name aname FROM sch_tickets t LEFT JOIN admins ad ON ad.id=t.assigned_to" . (in_array($fs, ['Open', 'In progress', 'Resolved'], true) ? " WHERE t.status=?" : '') . " ORDER BY t.id DESC LIMIT 200", in_array($fs, ['Open', 'In progress', 'Resolved'], true) ? [$fs] : []); ?>
<p class="muted">Requests from the scholarship help page. Each one is also emailed to <b><?= e(sch('support_email')) ?></b>. For a retake, open the request and press <b>Reopen assessment</b>.</p>
<div class="tabs"><?php foreach (['Open', 'In progress', 'Resolved', 'All'] as $s): ?><a href="?status=<?= $s ?>" class="<?= $fs === $s ? 'on' : '' ?>"><?= $s ?><i><?= $s === 'All' ? array_sum($cnt) : (int)($cnt[$s] ?? 0) ?></i></a><?php endforeach; ?></div>
<div class="card"><div class="tw"><table><thead><tr><th>Ref</th><th>From</th><th>Type</th><th>Status</th><th>Assigned</th><th>When</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><b><?= e($r['code']) ?></b></td><td><?= e($r['name']) ?><br><span class="muted small"><?= e($r['email']) ?></span></td><td><?= e($r['kind']) ?></td><td><?= badge($r['status']) ?></td><td class="small"><?= e($r['aname'] ?: '—') ?></td><td class="muted small"><?= e(ago($r['created_at'])) ?></td><td class="num"><a class="btn sm ghost" href="?id=<?= $r['id'] ?>">Open</a></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">Nothing here. 🎉</td></tr><?php endif; ?></tbody></table></div></div>
<?php endif; admin_foot();
