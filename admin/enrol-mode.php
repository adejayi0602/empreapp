<?php
// Master enrolment setting: Super Admin changes it directly; other staff request a change that the Super Admin approves or declines.
require __DIR__ . '/../lib/admin_ui.php'; require_admin();
$me = admin_user()['name'] ?? 'Admin'; $meId = (int)(admin_user()['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');
csrf_check(); $act = post('action', 12); $to = post('to', 4) === 'off' ? 'off' : 'on'; $label = fn($m) => $m === 'on' ? 'All training on scholarship' : 'Scholarship off (normal enrolment)';
if ($act === 'set' && is_super()) {
    if ($to === enrol_master()) flash('That is already the current setting.');
    else {
        enrol_set_master($to, $me);
        run("UPDATE enrol_requests SET status='Superseded', decided_by=?, decided_at=? WHERE status='Pending'", [$me, now()]);
        flash('Master setting changed: ' . $label($to) . '. Courses with their own setting are not affected.');
    }
} elseif ($act === 'request' && !is_super() && (can('courses.edit') || can('assess.manage'))) {
    $reason = trim(post('reason', 300));
    if ($to === enrol_master()) flash('That is already the current setting.', 'fail');
    elseif (mb_strlen($reason) < 5) flash('Please give a short reason for the request.', 'fail');
    elseif ((int)qv("SELECT COUNT(*) FROM enrol_requests WHERE status='Pending' AND requested_by_id=?", [$meId])) flash('You already have a request waiting for the Super Admin.', 'fail');
    else {
        $id = run("INSERT INTO enrol_requests(requested_by,requested_by_id,from_mode,to_mode,reason,status,created_at) VALUES(?,?,?,?,?,'Pending',?)", [$me, $meId, enrol_master(), $to, $reason, now()]);
        log_act('settings', 0, "Request #$id by $me: change master enrolment setting to $to");
        foreach (array_column(q("SELECT email FROM admins WHERE role='super_admin' AND active=1"), 'email') as $em) send_mail($em, 'Approval needed: master enrolment setting', "$me asks to change the master enrolment setting to: {$label($to)}.\n\nReason: $reason\n\nApprove or decline on the Admin dashboard: " . site_url('admin/index.php'));
        flash('Request sent to the Super Admin. You will see the outcome on the dashboard.');
    }
} elseif (in_array($act, ['approve', 'decline'], true) && is_super()) {
    $r = q1("SELECT * FROM enrol_requests WHERE id=? AND status='Pending'", [(int)post('id')]);
    if (!$r) flash('That request is no longer pending.', 'fail');
    elseif ($act === 'approve') { enrol_set_master($r['to_mode'], $me . ' (approved request #' . $r['id'] . ' from ' . $r['requested_by'] . ')'); run("UPDATE enrol_requests SET status='Approved', decided_by=?, decided_at=? WHERE id=?", [$me, now(), $r['id']]); run("UPDATE enrol_requests SET status='Superseded', decided_by=?, decided_at=? WHERE status='Pending'", [$me, now()]); flash('Approved. The master setting is now: ' . $label($r['to_mode']) . '.'); }
    else { run("UPDATE enrol_requests SET status='Declined', decided_by=?, decided_at=? WHERE id=?", [$me, now(), $r['id']]); flash('Request declined.'); }
} else flash('You do not have permission to do that.', 'fail');
redirect('index.php');
