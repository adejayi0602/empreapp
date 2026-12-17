<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (post('action') === 'resend') {
        $m = q1("SELECT * FROM mail_log WHERE id=?", [(int)post('id')]);
        if ($m) {
            $ok = brand_send_html($m['to_email'], $m['subject'], (string)$m['body_html'], (string)$m['body_text']);
            log_mail($m['to_email'], $m['subject'], (string)$m['template'], $ok ? 'sent' : 'failed', (string)$m['body_html'], (string)$m['body_text']);
            log_act('mail', 0, 'Resent email #' . (int)$m['id'] . ': ' . ($ok ? 'sent' : 'failed'));
            flash($ok ? 'Email sent again.' : 'The email could not be sent: ' . ($GLOBALS['mail_error'] ?? ''), $ok ? 'ok' : 'fail');
        }
    }
    redirect('maillog.php' . (isset($_GET['status']) ? '?status=' . urlencode((string)$_GET['status']) : ''));
}
$fs = (string)($_GET['status'] ?? ''); $fq = trim((string)($_GET['q'] ?? ''));
$w = []; $p = [];
if (in_array($fs, ['sent', 'failed'], true)) { $w[] = 'status=?'; $p[] = $fs; }
if ($fq !== '') { $w[] = '(to_email LIKE ? OR subject LIKE ?)'; $p[] = "%$fq%"; $p[] = "%$fq%"; }
$rows = q("SELECT * FROM mail_log" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY id DESC LIMIT 200", $p);
$c = array_column(q("SELECT status, COUNT(*) n FROM mail_log GROUP BY status"), 'n', 'status');
admin_head('Email log', 'maillog'); ?>
<div class="tabs"><a href="?" class="<?= $fs === '' ? 'on' : '' ?>">All<i><?= array_sum($c) ?></i></a><a href="?status=sent" class="<?= $fs === 'sent' ? 'on' : '' ?>">Sent<i><?= (int)($c['sent'] ?? 0) ?></i></a><a href="?status=failed" class="<?= $fs === 'failed' ? 'on' : '' ?>">Failed<i><?= (int)($c['failed'] ?? 0) ?></i></a></div>
<form method="get" class="bar"><input name="q" value="<?= e($fq) ?>" placeholder="Search email address or subject" style="max-width:320px"><?= $fs ? '<input type="hidden" name="status" value="' . e($fs) . '">' : '' ?><button class="btn sm">Search</button></form>
<?php if (!empty($c['failed'])): ?><div class="flash err" style="margin-bottom:16px">Some emails could not be handed to the mail server. The reason is shown under each failed email. The most reliable fix is to send through Resend: set it up in <a href="email-settings.php">Email settings</a>, send a test, then use <b>Resend</b> on the failed emails.</div><?php endif; ?>
<div class="card"><div class="tw"><table><thead><tr><th>When</th><th>To</th><th>Email</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
 <td class="muted small"><?= e(dt($r['created_at'], 'd M Y, H:i')) ?><br><?= e($r['sent_by']) ?></td>
 <td><?= e($r['to_email']) ?></td>
 <td><b><?= e(ucfirst((string)$r['template'])) ?></b><br><span class="muted small"><?= e($r['subject']) ?></span>
   <details class="mail-view"><summary>Show email</summary><iframe title="Email" srcdoc="<?= e($r['body_html']) ?>" sandbox></iframe></details></td>
 <td><span class="b <?= $r['status'] === 'sent' ? 'b-completed' : 'b-closed' ?>"><?= e($r['status']) ?></span><?= !empty($r['error']) ? '<br><span class="muted small" style="color:#b3261e">' . e($r['error']) . '</span>' : '' ?></td>
 <td class="num"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn sm ghost">Resend</button></form></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="5" class="muted">No emails yet. They appear here when the site emails a student or applicant.</td></tr><?php endif; ?></tbody></table></div></div>
<?php admin_foot();
