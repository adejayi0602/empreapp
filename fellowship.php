<?php
/* A partner's Fellowship link: count the visit, remember the partner, and send the visitor straight to the scholarship application. */
require __DIR__ . '/lib/bootstrap.php';
$p = partner_for_link((string)($_GET['p'] ?? ''));
if (!$p) { header('Location: /training/apply-scholarship'); exit; }   // unknown, unapproved or unsigned link: still lead people to the scholarship
partner_log_visit((int)$p['id']);
setcookie('emp_fellow', $p['slug'], ['expires' => time() + 30 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
header('Location: /training/apply-scholarship?fellow=' . urlencode($p['slug'])); exit;   // root-relative, because this page is served from /fellowship/<name>
