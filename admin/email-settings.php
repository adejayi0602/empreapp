<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('settings.manage');
$me = admin_user()['name'] ?? 'Admin';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 12);
    if ($act === 'save') {
        $port = (int)post('smtp_port', 6); $sec = in_array(post('smtp_secure', 5), ['tls', 'ssl', 'none'], true) ? post('smtp_secure', 5) : 'tls';
        save_setting('smtp_host', line(post('smtp_host', 120))); save_setting('smtp_port', (string)($port > 0 && $port < 65536 ? $port : 587)); save_setting('smtp_secure', $sec);
        save_setting('smtp_user', line(post('smtp_user', 160))); save_setting('smtp_from', line(post('smtp_from', 160)));
        if (($_POST['smtp_pass'] ?? '') !== '') save_setting('smtp_pass', (string)$_POST['smtp_pass']);
        if (post('clear_pass') === '1') save_setting('smtp_pass', '');
        log_act('settings', 0, 'Email (SMTP) settings changed by ' . $me);
        flash('Email settings saved. Send a test to check them.');
    } elseif ($act === 'test') {
        $to = trim(post('to', 120));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) flash('Enter a valid email address for the test.', 'fail');
        else { $ok = send_mail($to, 'Test email from Empre Technologies', "This is a test sent by $me from the Empre admin. If you can read this, the site's emails can reach you.", null);
            flash($ok ? "Test email sent to $to using " . (smtp_on() ? 'SMTP (' . smtp_conf()['host'] . ')' : 'PHP mail()') . '. Check the inbox and the spam folder.' : 'The test failed: ' . ($GLOBALS['mail_error'] ?: 'unknown error'), $ok ? 'ok' : 'fail'); }
    }
    redirect('email-settings.php');
}
$c = smtp_conf(); $has = $c['pass'] !== '';
admin_head('Email settings', 'emailset'); ?>
<div class="card" style="padding:14px 18px;margin-bottom:14px">Now sending with: <b><?= smtp_on() ? 'SMTP mailbox (' . e($c['host']) . ')' : 'PHP mail() on the hosting' ?></b>.
<span class="muted small"><?= smtp_on() ? '' : 'If emails show as failed or land in spam, set up SMTP below. It sends through a real mailbox and is much more dependable.' ?></span></div>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<h3 style="margin-top:0">SMTP mailbox</h3>
<p class="muted small">In cPanel, open <b>Email Accounts</b> and create a mailbox such as <b>no-reply@empretechnologies.com.ng</b>. Then use its details here. In cPanel, the mailbox's <b>Connect Devices</b> link shows the server name and ports. Leave the host blank to go back to PHP mail().</p>
<div class="grid2" style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
<label>Mail server (host)<input name="smtp_host" value="<?= e($c['host']) ?>" placeholder="mail.empretechnologies.com.ng"></label>
<label>Port<input name="smtp_port" value="<?= (int)$c['port'] ?>" placeholder="587"></label>
<label>Encryption<select name="smtp_secure"><option value="tls" <?= $c['secure'] === 'tls' ? 'selected' : '' ?>>TLS / STARTTLS (port 587)</option><option value="ssl" <?= $c['secure'] === 'ssl' ? 'selected' : '' ?>>SSL (port 465)</option><option value="none" <?= $c['secure'] === 'none' ? 'selected' : '' ?>>None (not recommended)</option></select></label>
<label>Username (the full email address)<input name="smtp_user" value="<?= e($c['user']) ?>" placeholder="no-reply@empretechnologies.com.ng" autocomplete="off"></label>
<label>Password<input type="password" name="smtp_pass" placeholder="<?= $has ? 'Saved. Type only to change it' : 'Mailbox password' ?>" autocomplete="new-password"></label>
<label>Send emails from<input name="smtp_from" value="<?= e(setting('smtp_from')) ?>" placeholder="<?= e(FROM_EMAIL) ?>"><span class="muted small">Must be this mailbox, or one the server lets it send as.</span></label></div>
<?php if ($has): ?><label style="display:block;margin-top:8px"><input type="checkbox" name="clear_pass" value="1"> Remove the saved password</label><?php endif; ?>
<p class="muted small">The password is stored in the site database and is never shown again. Only people with the Settings permission can open this page.</p>
<button class="btn">Save settings</button></form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="test"><h3 style="margin-top:0">Send a test</h3>
<p class="muted small">Save first, then send a test to your own address. If it fails, the exact reason is shown.</p>
<div class="bar"><input name="to" type="email" placeholder="you@gmail.com" required style="max-width:320px"><button class="btn dark">Send test email</button></div></form>
<?php admin_foot();
