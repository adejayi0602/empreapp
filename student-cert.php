<?php
require __DIR__ . '/lib/bootstrap.php';
$s = require_active_student();
$en = q1("SELECT * FROM enrollments WHERE id=? AND student_id=? AND cert_no IS NOT NULL", [(int)($_GET['e'] ?? 0), $s['id']]);
if (!$en) { http_response_code(404); exit('Certificate not available yet.'); }
header('X-Robots-Tag: noindex'); header('Cache-Control: private, no-store');
echo cert_html(cert_data($en));
