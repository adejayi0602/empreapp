<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('settings.manage');
$me = admin_user()['name'] ?? 'Admin';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 12);
    if ($act === 'resend') {
        if (($_POST['resend_key'] ?? '') !== '') save_setting('resend_key', trim((string)$_POST['resend_key']));
        if (post('clear_key') === '1') save_setting('resend_key', '');
        save_setting('resend_from', line(post('resend_from', 160)));
        log_act('settings', 0, 'Resend email settings changed by ' . $me);
        flash('Resend settings saved. Send a test to check them.');
    } elseif ($act === 'save') {
        $port = (int)post('smtp_port', 6); $sec = in_array(post('smtp_secure', 5), ['tls', 'ssl', 'none'], true) ? post('smtp_secure', 5) : 'tls';
        save_setting('smtp_host', line(post('smtp_host', 120))); save_setting('smtp_port', (string)($port > 0 && $port < 65536 ? $port : 587)); save_setting('smtp_secure', $sec);
        save_setting('smtp_user', line(post('smtp_user', 160))); save_setting('smtp_from', line(post('smtp_from', 160)));
        if (($_POST['smtp_pass'] ?? '') !== '') save_setting('smtp_pass', (string)$_POST['smtp_pass']);
        if (post('clear_pass') === '1') save_setting('smtp_pass', '');
        log_act('settings', 0, 'Email (SMTP) settings changed by ' . $me);
        flash('SMTP settings saved. ' . (resend_on() ? 'Note: Resend is switched on, so it is used first. Remove the Resend key to use SMTP.' : 'Send a test to check them.'));
    } elseif ($act === 'test') {
        $to = trim(post('to', 120));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) flash('Enter a valid email address for the test.', 'fail');
        else { $ok = send_mail($to, 'Test email from Empre Technologies', "This is a test sent by $me from the Empre admin. If you can read this, the site's emails can reach you.", null);
            $via = ['resend' => 'Resend', 'smtp' => 'SMTP (' . smtp_conf()['host'] . ')', 'phpmail' => 'PHP mail()'][mail_route()];
            flash($ok ? "Test email sent to $to through $via. Check the inbox and the spam folder." : "The test failed ($via): " . ($GLOBALS['mail_error'] ?: 'unknown error'), $ok ? 'ok' : 'fail'); }
    }
    redirect('email-settings.php');
}
$c = smtp_conf(); $has = $c['pass'] !== ''; $rk = trim(setting('resend_key')) !== ''; $route = mail_route();
$names = ['resend' => 'Resend', 'smtp' => 'an SMTP mailbox (' . $c['host'] . ')', 'phpmail' => 'PHP mail() on the hosting'];
admin_head('Email settings', 'emailset'); ?>
<div class="card" style="padding:14px 18px;margin-bottom:14px">Now sending with: <b><?= e($names[$route]) ?></b>.
<span class="muted small"><?= $route === 'phpmail' ? 'This hosting often blocks or drops these emails. Set up Resend below.' : '' ?></span></div>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="resend">
<h3 style="margin-top:0">Resend (recommended)</h3>
<p class="muted small">Sends over the normal web connection, so it works even where the hosting blocks email ports. It also lets the site check whether each email was delivered or bounced.</p>
<ol class="muted small" style="margin:0 0 12px 18px;line-height:1.7"><li>At resend.com, add your domain under <b>Domains</b>, add the DNS records it shows, and wait until it says <b>Verified</b>.</li>
<li>Under <b>API Keys</b>, create a key with <b>Full access</b> (a sending-only key cannot check delivery status) and paste it here.</li></ol>
<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
<label>API key<input type="password" name="resend_key" placeholder="<?= $rk ? 'Saved. Type only to change it' : 're_...' ?>" autocomplete="new-password"></label>
<label>Send emails from<input name="resend_from" value="<?= e(setting('resend_from')) ?>" placeholder="<?= e(FROM_EMAIL) ?>"><span class="muted small">An address on your verified domain. It needs no mailbox.</span></label></div>
<?php if ($rk): ?><label style="display:block;margin-top:8px"><input type="checkbox" name="clear_key" value="1"> Remove the saved key (switches Resend off)</label><?php endif; ?>
<p class="muted small">The key is stored in the site database and never shown again. Only people with the Settings permission can open this page.</p>
<button class="btn">Save Resend settings</button></form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="test"><h3 style="margin-top:0">Send a test</h3>
<p class="muted small">Save first, then send a test to your own address. If it fails, the exact reason is shown.</p>
<div class="bar"><input name="to" type="email" placeholder="you@gmail.com" required style="max-width:320px"><button class="btn dark">Send test email</button></div></form>
<details class="card"<?= !$rk && smtp_on() ? ' open' : '' ?>><summary style="cursor:pointer"><b>Other option: SMTP mailbox</b> <span class="muted small">(used only when no Resend key is saved. Many shared hosts block SMTP ports.)</span></summary>
<form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
<label>Mail server (host)<input name="smtp_host" value="<?= e($c['host']) ?>" placeholder="smtp.office365.com"></label>
<label>Port<input name="smtp_port" value="<?= (int)$c['port'] ?>" placeholder="587"></label>
<label>Encryption<select name="smtp_secure"><option value="tls" <?= $c['secure'] === 'tls' ? 'selected' : '' ?>>TLS / STARTTLS (port 587)</option><option value="ssl" <?= $c['secure'] === 'ssl' ? 'selected' : '' ?>>SSL (port 465)</option><option value="none" <?= $c['secure'] === 'none' ? 'selected' : '' ?>>None (not recommended)</option></select></label>
<label>Username<input name="smtp_user" value="<?= e($c['user']) ?>" autocomplete="off"></label>
<label>Password<input type="password" name="smtp_pass" placeholder="<?= $has ? 'Saved. Type only to change it' : 'Password' ?>" autocomplete="new-password"></label>
<label>Send emails from<input name="smtp_from" value="<?= e(setting('smtp_from')) ?>" placeholder="<?= e(FROM_EMAIL) ?>"></label></div>
<?php if ($has): ?><label style="display:block;margin-top:8px"><input type="checkbox" name="clear_pass" value="1"> Remove the saved password</label><?php endif; ?>
<p><button class="btn ghost">Save SMTP settings</button></p></form></details>
<?php admin_foot();
