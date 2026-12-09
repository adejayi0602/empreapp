<?php
/* Staff downloads for the learning portal. Each file is checked against what the signed-in staff member may see. */
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_teach_or_billing();
function require_teach_or_billing(): void { if (teach_level() === '' && !can('billing.view') && !can('students.view')) deny(); }
$t = (string)($_GET['t'] ?? '');
function nf(): never { http_response_code(404); exit('Not found.'); }
if ($t === 'sub') {
    $x = q1("SELECT x.*, e.course_id, e.tutor_id FROM submissions x JOIN enrollments e ON e.id=x.enrollment_id WHERE x.id=?", [(int)($_GET['id'] ?? 0)]);
    if (!$x || !$x['file'] || !can_view_enrollment($x)) nf();
    send_stored_file($x['file'], $x['file_name'] ?: 'submission');
}
if ($t === 'brief') {
    $w = q1("SELECT * FROM work_items WHERE id=?", [(int)($_GET['id'] ?? 0)]);
    if (!$w || !$w['file'] || !can_view_course((int)$w['course_id'])) nf();
    send_stored_file($w['file'], $w['file_name'] ?: 'file');
}
if ($t === 'photo') {
    $s = q1("SELECT id,photo FROM students WHERE id=?", [(int)($_GET['id'] ?? 0)]);
    if (!$s || !$s['photo']) nf();
    if (teach_level() === 'own' && !(int)qv("SELECT COUNT(*) FROM enrollments WHERE student_id=? AND tutor_id=?", [$s['id'], admin_user()['id']])) nf();
    send_stored_file($s['photo'], 'photo.jpg', true);
}
if ($t === 'proof') {
    if (!can('billing.view')) deny();
    $p = q1("SELECT * FROM payments WHERE id=?", [(int)($_GET['id'] ?? 0)]);
    if (!$p || !$p['proof']) nf(); send_stored_file($p['proof'], $p['proof_name'] ?: 'proof-of-payment');
}
nf();
