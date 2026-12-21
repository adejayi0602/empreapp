<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin();
$me = q1("SELECT * FROM admins WHERE id=?", [admin_user()['id']]); $codes = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); [$type, $msg, $codes, $out] = array_pad(security_post('admins', $me, 10), 4, null);
    flash($msg, $type);
    if ($out) redirect('login.php');
    $me = q1("SELECT * FROM admins WHERE id=?", [$me['id']]);
    if (!$codes) redirect('my-security.php');
}
admin_head('Account security', 'mysecurity');
foreach (($_SESSION['flash'] ?? []) as $_) { /* shown by admin_head */ }
echo security_panel_html('admins', $me, 'admin', $codes, 10, $me['email']);
admin_foot();
