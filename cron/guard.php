<?php
/**
 * Empre Security Guard - scheduled job.
 * cPanel > Cron Jobs, every 5 minutes:
 *   php /home/YOURUSER/empretechnologies.com.ng/cron/guard.php >/dev/null 2>&1
 * After a deploy:  php cron/guard.php --rebaseline   (approves the new code as the trusted baseline)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/guard.php';
@set_time_limit(120);
if (in_array('--rebaseline', $argv ?? [], true)) { guard_approve_all(); echo "Baseline approved: " . guard_get('files_tracked') . " files.\n"; exit(0); }
if (in_array('--audit', $argv ?? [], true)) { guard_audit(true); }
if (!guard_lock_cli()) { echo "Another run is in progress.\n"; exit(0); }
function guard_lock_cli(): bool { $f = dirname(DB_PATH) . '/guard.lock'; if (is_file($f) && time() - (int)@filemtime($f) < 120) return false; return (bool)@file_put_contents($f, (string)time()); }
$r = guard_run('cron');
echo date('c') . ' ' . json_encode($r['steps']) . "\n";
