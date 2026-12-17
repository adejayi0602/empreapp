<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin(); require_perm('assess.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action', 14); @set_time_limit(300);
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
    if ($act === 'resend' || $act === 'resend_sel') {
        if ($act === 'resend') $ids = [(int)post('id')];
        $ok = 0; $bad = 0; $why = '';
        foreach ($ids as $id) {
            $m = q1("SELECT * FROM mail_log WHERE id=?", [$id]); if (!$m) continue;
            $sent = brand_send_html($m['to_email'], $m['subject'], (string)$m['body_html'], (string)$m['body_text']);
            log_mail($m['to_email'], $m['subject'], (string)$m['template'], $sent ? 'sent' : 'failed', (string)$m['body_html'], (string)$m['body_text']);
            if ($sent) $ok++; else { $bad++; $why = $GLOBALS['mail_error'] ?? ''; }
        }
        log_act('mail', 0, "Resent $ok email(s), $bad failed");
        if (!$ids) flash('Tick at least one email first.', 'fail');
        elseif ($bad) flash("$ok sent again, $bad could not be sent" . ($why !== '' ? ": $why" : '.'), 'fail');
        else flash($ok === 1 ? 'Email sent again.' : "$ok emails sent again.");
    } elseif ($act === 'delete_sel' || $act === 'delete') {
        if ($act === 'delete') $ids = [(int)post('id')];
        if (!$ids) flash('Tick at least one email first.', 'fail');
        else {
            $in = implode(',', array_fill(0, count($ids), '?'));
            // failed emails can be removed by anyone who manages the intake; emails that were sent are kept as a record unless a Super Admin removes them
            $st = db()->prepare("DELETE FROM mail_log WHERE id IN ($in)" . (is_super() ? '' : " AND status='failed'")); $st->execute($ids); $n = $st->rowCount();
            $kept = count($ids) - (int)$n;
            log_act('mail', 0, "Removed $n email log entr" . ($n === 1 ? 'y' : 'ies'));
            flash("$n email log entr" . ($n === 1 ? 'y' : 'ies') . ' removed.' . ($kept > 0 ? " $kept sent email(s) were kept: only a Super Admin can remove those." : ''), $n ? 'ok' : 'fail');
        }
    } elseif ($act === 'clear_failed') {
        $st = db()->prepare("DELETE FROM mail_log WHERE status='failed'"); $st->execute(); $n = $st->rowCount();
        log_act('mail', 0, "Cleared $n failed email log entr" . ($n === 1 ? 'y' : 'ies'));
        flash("$n failed email" . ($n === 1 ? '' : 's') . ' cleared from the log.');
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
<?php if (!empty($c['failed'])): ?><div class="flash err" style="margin-bottom:16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap"><span style="flex:1;min-width:240px">Some emails could not be handed to the mail server. The reason is shown under each failed email. The most reliable fix is to send through Resend: set it up in <a href="email-settings.php">Email settings</a>, send a test, then resend the failed emails.</span>
<form method="post" style="margin:0" onsubmit="return confirm('Remove all <?= (int)$c['failed'] ?> failed emails from the log? Emails that were sent are not touched.')"><?= csrf_field() ?><input type="hidden" name="action" value="clear_failed"><button class="btn sm dark">🧹 Clear <?= (int)$c['failed'] ?> failed</button></form></div><?php endif; ?>
<form method="post" id="bulk" class="card" style="padding:12px 16px;display:flex;gap:8px;flex-wrap:wrap;align-items:center"><?= csrf_field() ?>
<b><span id="bulkN">0</span> selected</b>
<button class="btn sm" name="action" value="resend_sel" onclick="return chk('Send the selected emails again?')">✉️ Resend</button>
<button class="btn sm ghost" name="action" value="delete_sel" onclick="return chk('Remove the selected emails from the log?')">🗑 Remove from log</button>
<button class="btn sm ghost" type="button" id="pickFailed">Select all failed</button>
<span class="muted small">Failed emails can be removed by anyone who manages the intake. Removing emails that were sent needs a Super Admin.</span></form>
<div class="card"><div class="tw"><table><thead><tr><th><input type="checkbox" id="selAll" aria-label="Select all"></th><th>When</th><th>To</th><th>Email</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr data-st="<?= e($r['status']) ?>">
 <td><input type="checkbox" form="bulk" class="selm" name="ids[]" value="<?= (int)$r['id'] ?>" aria-label="Select email"></td>
 <td class="muted small"><?= e(dt($r['created_at'], 'd M Y, H:i')) ?><br><?= e($r['sent_by']) ?></td>
 <td><?= e($r['to_email']) ?></td>
 <td><b><?= e(ucfirst((string)$r['template'])) ?></b><br><span class="muted small"><?= e($r['subject']) ?></span>
   <details class="mail-view"><summary>Show email</summary><iframe title="Email" srcdoc="<?= e($r['body_html']) ?>" sandbox></iframe></details></td>
 <td><span class="b <?= $r['status'] === 'sent' ? 'b-completed' : 'b-closed' ?>"><?= e($r['status']) ?></span><?= !empty($r['error']) ? '<br><span class="muted small" style="color:#b3261e">' . e($r['error']) . '</span>' : '' ?></td>
 <td class="num"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn sm ghost">Resend</button></form>
  <form method="post" style="margin-top:6px" onsubmit="return confirm('Remove this email from the log?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn sm ghost">Remove</button></form></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6" class="muted">No emails yet. They appear here when the site emails a student or applicant.</td></tr><?php endif; ?></tbody></table></div></div>
<script>function chk(m){var n=document.querySelectorAll('.selm:checked').length;if(!n){alert('Tick at least one email first.');return false}return confirm(m+' ('+n+' selected)')}
document.addEventListener('DOMContentLoaded',function(){var all=document.getElementById('selAll'),n=document.getElementById('bulkN');function b(){return document.querySelectorAll('.selm')}function upd(){var c=0;b().forEach(function(x){if(x.checked)c++});n.textContent=c;all.checked=c>0&&c===b().length}
b().forEach(function(x){x.addEventListener('change',upd)});all.addEventListener('change',function(){b().forEach(function(x){x.checked=all.checked});upd()});
document.getElementById('pickFailed').addEventListener('click',function(){b().forEach(function(x){x.checked=x.closest('tr').getAttribute('data-st')==='failed'});upd()})});</script>
<?php admin_foot();
