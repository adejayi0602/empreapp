<?php
/* Staff profile pictures. Any signed-in staff member may view them. */
require __DIR__ . '/../lib/admin_ui.php'; require_admin();
$p = q1("SELECT photo FROM tutor_profile WHERE admin_id=?", [(int)($_GET['id'] ?? 0)]);
if (!$p || !$p['photo']) { http_response_code(404); exit('Not found.'); }
send_stored_file($p['photo'], 'photo.jpg', true);
