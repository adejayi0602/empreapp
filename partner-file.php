<?php
require __DIR__ . '/lib/bootstrap.php';
$id = (int)($_GET['id'] ?? 0); $ok = false;
$u = partner_user(); if ($u && (int)$u['id'] === $id) $ok = true;
if (!$ok) { require_once __DIR__ . '/lib/admin_ui.php'; if (admin_user() && can('partners.manage')) $ok = true; }
$pf = $ok ? q1("SELECT photo, photo_name FROM partner_profile WHERE partner_id=?", [$id]) : null;
if (!$pf || !$pf['photo']) { http_response_code(404); exit('Not found'); }
send_stored_file((string)$pf['photo'], 'partner-' . $id . '.' . pathinfo((string)$pf['photo'], PATHINFO_EXTENSION), true);
