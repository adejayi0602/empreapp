<?php
require __DIR__ . '/lib/bootstrap.php';
$v = cm_viewer(); if (!$v) { http_response_code(403); exit('Please sign in.'); }
$t = $_GET['t'] ?? '';
if ($t === 'av') { $s = q1("SELECT photo FROM students WHERE id=?", [(int)($_GET['s'] ?? 0)]); if (!$s || !$s['photo']) { http_response_code(404); exit; } send_stored_file($s['photo'], 'avatar', true); }
if ($t === 'img') {
    $p = q1("SELECT p.image,p.image_name,p.deleted,p.channel_id FROM posts p WHERE p.id=?", [(int)($_GET['p'] ?? 0)]); $c = $p ? q1("SELECT * FROM channels WHERE id=?", [$p['channel_id']]) : null;
    if (!$p || $p['deleted'] || !$p['image'] || !$c || !cm_can_see($v, $c)) { http_response_code(404); exit('Not found.'); }
    send_stored_file($p['image'], $p['image_name'] ?: 'image', true);
}
http_response_code(404);
