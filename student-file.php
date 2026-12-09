<?php
/* Downloads for the signed-in student. Every file is checked against the student's own records first. */
require __DIR__ . '/lib/bootstrap.php';
$s = require_student(); $t = (string)($_GET['t'] ?? '');
function nf(): never { http_response_code(404); exit('Not found.'); }
if ($t === 'photo') { if (!$s['photo']) nf(); send_stored_file($s['photo'], 'photo.jpg', true); }
if (!$s['activated_at'] && $t !== 'proof') { http_response_code(403); exit('Your dashboard unlocks once your application fee is confirmed.'); }
if ($t === 'brief') {   // a work file for a course the student is enrolled in
    $w = q1("SELECT w.* FROM work_items w JOIN enrollments e ON e.course_id=w.course_id WHERE w.id=? AND w.published=1 AND e.student_id=? AND e.status IN ('Active','Completed')", [(int)($_GET['w'] ?? 0), $s['id']]);
    if (!$w || !$w['file']) nf(); send_stored_file($w['file'], $w['file_name'] ?: 'work-file');
}
if ($t === 'mine') {
    $x = q1("SELECT x.* FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id WHERE x.id=? AND e.student_id=?", [(int)($_GET['s'] ?? 0), $s['id']]);
    if (!$x || !$x['file']) nf(); send_stored_file($x['file'], $x['file_name'] ?: 'my-submission');
}
if ($t === 'proof') {
    $p = q1("SELECT * FROM payments WHERE id=? AND student_id=?", [(int)($_GET['p'] ?? 0), $s['id']]);
    if (!$p || !$p['proof']) nf(); send_stored_file($p['proof'], $p['proof_name'] ?: 'proof-of-payment');
}
nf();
