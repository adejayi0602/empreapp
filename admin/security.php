<?php
require __DIR__ . '/../lib/admin_ui.php'; require_admin();
if (!is_super()) deny();
require_once __DIR__ . '/../lib/guard.php';
$me = admin_user(); $g = guard_db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $a = post('action', 20);
    switch ($a) {
    case 'run':      set_time_limit(120); guard_run('manual', false); guard_audit(true); flash('Security checks completed in ' . guard_get('last_run_ms') . ' ms.'); break;
    case 'intel':    set_time_limit(180); guard_set('last_cve', '0'); guard_set('last_drop', '0'); guard_intel(); flash('CVE and threat-list data refreshed.'); break;
    case 'approve':  guard_approve_all(); log_act('security', 0, 'Approved current code as the trusted baseline'); flash('Current code approved as the trusted baseline.'); break;
    case 'resolve':  $g->prepare("UPDATE findings SET status='resolved',last_ts=? WHERE fkey=?")->execute([time(), post('k', 200)]); flash('Marked as resolved.'); break;
    case 'ignore':   $g->prepare("UPDATE findings SET status='ignored',last_ts=? WHERE fkey=?")->execute([time(), post('k', 200)]); flash('Ignored. It will not alert again.'); break;
    case 'unban':    $g->prepare("DELETE FROM bans WHERE ip=?")->execute([post('ip', 60)]); flash('Address unblocked.'); break;
    case 'ban':      $ip = post('ip', 60); if (!filter_var($ip, FILTER_VALIDATE_IP)) { flash('Enter a valid IP address.', 'err'); break; } if ($ip === guard_ip()) { flash('That is your own address.', 'err'); break; } guard_ban($ip, 'Blocked by ' . $me['name'], (int)post('hours', 6) > 0 ? (int)post('hours', 6) * 3600 : 0, 'manual'); flash('Address blocked.'); break;
    case 'allow':    $ip = post('ip', 60); if (!filter_var($ip, FILTER_VALIDATE_IP)) { flash('Enter a valid IP address.', 'err'); break; } $g->prepare("INSERT OR REPLACE INTO allow(ip,note,until,created) VALUES(?,?,0,?)")->execute([$ip, post('note', 80) ?: 'Trusted', time()]); $g->prepare("DELETE FROM bans WHERE ip=?")->execute([$ip]); flash('Address is now always trusted.'); break;
    case 'disallow': $g->prepare("DELETE FROM allow WHERE ip=?")->execute([post('ip', 60)]); flash('Removed from the trusted list.'); break;
    case 'settings':
        guard_set('enabled', isset($_POST['enabled']) ? '1' : '0'); guard_set('autoban', isset($_POST['autoban']) ? '1' : '0');
        guard_set('csp_mode', post('csp_mode', 10) === 'report' ? 'report' : 'enforce');
        $em = post('alert_email', 150); guard_set('alert_email', filter_var($em, FILTER_VALIDATE_EMAIL) ? $em : '');
        log_act('security', 0, 'Security settings changed'); flash('Security settings saved.'); break;
    }
    redirect('security.php');
}
$h = guard_health(); $now = time();
$blocked24 = (int)$g->query("SELECT COUNT(*) FROM events WHERE ts>" . ($now - 86400) . " AND (type LIKE 'waf-%' OR type IN ('probe','scanner','rate-limit','threat-list','bad-method','long-uri'))")->fetchColumn();
$bans = $g->query("SELECT * FROM bans WHERE until>$now ORDER BY created DESC LIMIT 100")->fetchAll();
$finds = $g->query("SELECT * FROM findings WHERE status='open' ORDER BY CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END, ts DESC")->fetchAll();
$events = $g->query("SELECT * FROM events WHERE type<>'no-ua' ORDER BY id DESC LIMIT 60")->fetchAll();
$allow = $g->query("SELECT * FROM allow ORDER BY created DESC LIMIT 50")->fetchAll();
$top = $g->query("SELECT ip,COUNT(*) n,SUM(score) s FROM events WHERE ts>" . ($now - 86400) . " AND score>0 GROUP BY ip ORDER BY s DESC LIMIT 6")->fetchAll();
$cve = json_decode(guard_get('cve_report', ''), true);
$recent = $g->query("SELECT * FROM findings WHERE status<>'open' ORDER BY last_ts DESC LIMIT 8")->fetchAll();
$sev = ['critical' => ['#b32d2e', 'Critical'], 'high' => ['#d63638', 'High'], 'medium' => ['#dba617', 'Medium'], 'low' => ['#72777c', 'Low']];
$state = ['ok' => ['#00a32a', 'Protected', 'All checks are passing.'], 'medium' => ['#dba617', 'Attention', 'Some items need review.'], 'high' => ['#d63638', 'At risk', 'High-severity items are open.'], 'critical' => ['#b32d2e', 'Under threat', 'Critical items need action now.'], 'stale' => ['#dba617', 'Not scheduled', 'The 5-minute job has not run recently.']][$h['level']];
$ago = fn($t) => !$t ? 'never' : ($now - $t < 90 ? 'just now' : ($now - $t < 5400 ? round(($now - $t) / 60) . ' min ago' : ($now - $t < 172800 ? round(($now - $t) / 3600) . ' h ago' : date('d M', $t))));
$phpbin = PHP_BINARY && !str_contains(PHP_BINARY, 'fpm') ? PHP_BINARY : '/usr/local/bin/php';
$cronLine = '*/5 * * * * ' . $phpbin . ' ' . dirname(__DIR__) . '/cron/guard.php >/dev/null 2>&1';
admin_head('Security', 'security'); ?>
<style>
.sg{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin-bottom:18px}.sg .k{background:var(--card,#fff);border:1px solid #dcdcde;border-radius:6px;padding:16px}.sg .k b{display:block;font-size:28px;line-height:1.1}.sg .k span{font-size:12.5px;color:#646970}
.stt{display:flex;gap:18px;align-items:center;flex-wrap:wrap}.stt .dot{width:54px;height:54px;border-radius:50%;display:grid;place-items:center;color:#fff;font-size:26px}
.sv{display:inline-block;color:#fff;border-radius:4px;padding:2px 8px;font-size:11.5px;font-weight:700}.mono{font-family:ui-monospace,Menlo,monospace;font-size:12.5px}.fd{border-left:4px solid var(--c);padding:12px 14px;margin:0 0 10px;background:#fafafa;border-radius:0 4px 4px 0}
.fd h4{margin:0 0 4px;font-size:15px}.fd p{margin:0 0 8px;font-size:13.5px;white-space:pre-line;color:#3c434a}.inl{display:inline}.two{display:grid;grid-template-columns:1fr 1fr;gap:18px}@media(max-width:900px){.two{grid-template-columns:1fr}}
</style>
<div class="card"><div class="stt"><div class="dot" style="background:<?= $state[0] ?>"><?= $h['level'] === 'ok' ? '✓' : '!' ?></div>
 <div style="flex:1;min-width:240px"><h2 style="margin:0"><?= e($state[1]) ?></h2><div class="muted"><?= e($state[2]) ?> Last scan <b><?= e($ago($h['last'])) ?></b> (<?= e(guard_get('last_run_via', '—')) ?>, <?= e(guard_get('last_run_ms', '0')) ?> ms). Guard v<?= GUARD_VERSION ?>.</div></div>
 <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="action" value="run"><button class="btn">Run checks now</button></form>
 <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="action" value="intel"><button class="btn">Refresh CVE data</button></form></div></div>
<div class="sg">
 <div class="k"><b><?= $blocked24 ?></b><span>attacks blocked, last 24 h</span></div>
 <div class="k"><b><?= count($bans) ?></b><span>addresses banned now</span></div>
 <div class="k"><b><?= count($finds) ?></b><span>open findings</span></div>
 <div class="k"><b><?= e(guard_get('files_tracked', '0')) ?></b><span>code files watched</span></div>
 <div class="k"><b><?= e(guard_get('tls_days', '—')) ?></b><span>days left on TLS certificate</span></div>
 <div class="k"><b><?= e($ago((int)guard_get('last_backup', '0'))) ?></b><span>last database backup</span></div>
</div>

<?php if ($h['age'] === null || $h['age'] > 900): ?>
<div class="card" style="border-left:4px solid #dba617"><h3>Make the 5-minute schedule exact</h3>
<p>The guard already runs itself whenever the site has visitors, but a real schedule is more reliable. In cPanel open <b>Cron Jobs</b>, choose <b>Once Per Five Minutes</b>, and paste this command:</p><p class="mono" style="background:#f0f0f1;padding:10px;border-radius:4px;word-break:break-all"><?= e($cronLine) ?></p>
<p class="muted">If cPanel says the php path is wrong, use the one shown in <b>Select PHP Version</b> (for example <span class="mono">/opt/cpanel/ea-php83/root/usr/bin/php</span>).</p></div>
<?php endif; ?>

<div class="card"><h3>Open findings</h3>
<?php if (!$finds): ?><p class="muted">Nothing needs your attention. 🎉</p><?php endif; ?>
<?php foreach ($finds as $f): $c = $sev[$f['severity']] ?? $sev['low']; ?>
 <div class="fd" style="--c:<?= $c[0] ?>"><h4><span class="sv" style="background:<?= $c[0] ?>"><?= $c[1] ?></span> <?= e($f['title']) ?></h4><p><?= e($f['detail']) ?></p>
 <small class="muted"><?= e($f['kind']) ?> · first seen <?= e($ago((int)$f['ts'])) ?></small>
 <form method="post" class="inl"><?= csrf_field() ?><input type="hidden" name="k" value="<?= e($f['fkey']) ?>">
 <?php if ($f['kind'] === 'integrity'): ?><button class="btn sm" name="action" value="approve" data-confirm="Approve ALL current code as trusted?">Approve changes (I deployed this)</button><?php endif; ?>
 <button class="btn sm" name="action" value="resolve">Mark resolved</button> <button class="btn sm" name="action" value="ignore">Ignore</button></form></div>
<?php endforeach; ?>
<?php if ($recent): ?><details style="margin-top:10px"><summary class="muted">Recently closed</summary><ul class="muted"><?php foreach ($recent as $f): ?><li><?= e($f['title']) ?> <small>(<?= e($f['status']) ?>, <?= e($ago((int)$f['last_ts'])) ?>)</small></li><?php endforeach; ?></ul></details><?php endif; ?></div>

<div class="two">
<div class="card"><h3>Banned addresses</h3>
<div class="tw"><table><thead><tr><th>IP</th><th>Reason</th><th>Until</th><th></th></tr></thead><tbody>
<?php foreach ($bans as $b): ?><tr><td class="mono"><?= e($b['ip']) ?></td><td><?= e($b['reason']) ?> <small class="muted">(<?= e($b['source']) ?>, <?= (int)$b['hits'] ?> blocked hits)</small></td><td><?= (int)$b['until'] > 2000000000 ? 'permanent' : e(date('d M H:i', (int)$b['until'])) ?></td>
<td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="unban"><input type="hidden" name="ip" value="<?= e($b['ip']) ?>"><button class="btn sm">Unban</button></form></td></tr>
<?php endforeach; if (!$bans): ?><tr><td colspan="4" class="muted">No active bans.</td></tr><?php endif; ?></tbody></table></div>
<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="ban"><input name="ip" placeholder="IP address" required style="max-width:170px"><select name="hours" style="max-width:130px"><option value="6">6 hours</option><option value="24">24 hours</option><option value="168">7 days</option><option value="0">Permanent</option></select><button class="btn">Block</button></form>
<?php if ($top): ?><p class="muted" style="margin-top:14px"><b>Noisiest addresses (24 h):</b> <?php foreach ($top as $t) echo '<span class="mono">' . e($t['ip']) . '</span> (' . (int)$t['n'] . ' events) · '; ?></p><?php endif; ?></div>

<div class="card"><h3>Trusted addresses</h3><p class="muted">Never rate-limited, filtered or banned. Staff addresses are added for 30 days when they sign in.</p>
<div class="tw"><table><tbody><?php foreach ($allow as $a): ?><tr><td class="mono"><?= e($a['ip']) ?></td><td><?= e($a['note']) ?></td><td><?= (int)$a['until'] ? 'until ' . e(date('d M', (int)$a['until'])) : 'always' ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="disallow"><input type="hidden" name="ip" value="<?= e($a['ip']) ?>"><button class="btn sm">Remove</button></form></td></tr><?php endforeach; if (!$allow): ?><tr><td class="muted">None yet.</td></tr><?php endif; ?></tbody></table></div>
<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="allow"><input name="ip" placeholder="IP address" required style="max-width:170px" value="<?= e(guard_ip()) ?>"><input name="note" placeholder="Note (office, home…)" style="max-width:190px"><button class="btn">Always trust</button></form></div>
</div>

<div class="card"><h3>Known vulnerabilities (CVE check)</h3>
<?php if (!$cve): ?><p class="muted">The first lookup runs within a day of the guard starting. It checks the PHP, SQLite and Apache versions this server reports against the US NVD and the CISA "known exploited" list.</p>
<?php else: ?><p class="muted">Checked <?= e($ago((int)$cve['at'])) ?> against NVD and CISA KEV (<?= e(guard_get('kev_count', '?')) ?> exploited CVEs tracked). Hosting companies usually patch without changing the version number, so treat a match as "ask the host to confirm".</p>
<div class="tw"><table><thead><tr><th>Software</th><th>CVEs on record</th><th>Critical</th><th>High</th><th>Exploited in the wild</th></tr></thead><tbody><?php foreach ($cve['items'] as $n => $r): ?><tr><td><b><?= e($n) ?></b></td><?php if (is_array($r)): ?><td><?= (int)$r['total'] ?></td><td><?= (int)$r['critical'] ?></td><td><?= (int)$r['high'] ?></td><td><?= $r['exploited'] ? '<b style="color:#b32d2e">' . e(implode(', ', array_slice($r['exploited'], 0, 5))) . '</b>' : 'none' ?></td><?php else: ?><td colspan="4" class="muted"><?= e($r) ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<p class="muted">Network threat list: <?= e(guard_get('drop_count', '0')) ?> criminal networks (Spamhaus DROP) are blocked automatically. <?php if (guard_get('drop_err')): ?>Last refresh problem: <?= e(guard_get('drop_err')) ?><?php endif; ?></p></div>

<div class="card"><h3>Live activity</h3><div class="tw"><table><thead><tr><th>When</th><th>IP</th><th>Event</th><th>Score</th><th>Detail</th></tr></thead><tbody>
<?php foreach ($events as $x): ?><tr><td><?= e(date('d M H:i:s', (int)$x['ts'])) ?></td><td class="mono"><?= e($x['ip']) ?></td><td><b><?= e($x['type']) ?></b></td><td><?= (int)$x['score'] ?></td><td class="muted"><?= e($x['detail']) ?> <span class="mono"><?= e(mb_substr((string)$x['path'], 0, 70)) ?></span></td></tr>
<?php endforeach; if (!$events): ?><tr><td colspan="5" class="muted">No events yet. When someone probes the site, it shows here.</td></tr><?php endif; ?></tbody></table></div></div>

<div class="card"><h3>Settings</h3>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="settings">
<p><label><input type="checkbox" style="width:auto;display:inline-block;margin-right:8px" name="enabled" <?= guard_get('enabled', '1') === '1' ? 'checked' : '' ?>> Guard active (firewall, rate limits, bans)</label></p>
<p><label><input type="checkbox" style="width:auto;display:inline-block;margin-right:8px" name="autoban" <?= guard_get('autoban', '1') === '1' ? 'checked' : '' ?>> Ban attackers automatically (1 h, then 24 h, 7 days, 30 days for repeat offenders)</label></p>
<p><label>Content-Security-Policy <select name="csp_mode" style="max-width:240px"><option value="enforce" <?= guard_get('csp_mode', 'enforce') === 'enforce' ? 'selected' : '' ?>>Enforce (recommended)</option><option value="report" <?= guard_get('csp_mode') === 'report' ? 'selected' : '' ?>>Report-only (if something on the site stops working)</option></select></label></p>
<p><label>Send alert e-mails to <input type="email" name="alert_email" value="<?= e(guard_get('alert_email')) ?>" placeholder="<?= e(NOTIFY_EMAIL) ?>" style="max-width:320px"></label></p>
<button class="btn btn-primary">Save settings</button>
<button class="btn" name="action" value="approve" formnovalidate data-confirm="Approve ALL current code as trusted?">Approve current code as baseline</button></form>
<p class="muted" style="margin-top:14px">Cron command: <span class="mono"><?= e($cronLine) ?></span></p></div>
<?php admin_foot();
