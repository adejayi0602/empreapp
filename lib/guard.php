<?php
/**
 * Empre Security Guard
 * --------------------
 * 1) guard_request()  runs on every web request, before anything else:
 *      security headers, IP ban list, rate limiting, a web-application firewall
 *      (SQL injection, XSS, path traversal, file inclusion, command injection,
 *      scanner and probe detection) and automatic banning of repeat offenders.
 * 2) guard_run()      runs every 5 minutes (cPanel cron, with a built-in fallback that
 *      fires from normal traffic): file-integrity monitoring and malware scan with
 *      automatic quarantine, admin-account change detection, configuration and
 *      exposure self-tests, TLS expiry, PHP end-of-life, CVE and known-exploited
 *      lookups, IP threat-list refresh, database backup and alert e-mails.
 *
 * It keeps its own small SQLite file (data/guard.sqlite) so it stays fast and keeps
 * working even if the main database has a problem. It never takes the site down:
 * every entry point fails open.
 */
declare(strict_types=1);

const GUARD_VERSION = '1.0';
const GUARD_BAN_STEPS = [3600, 86400, 604800, 2592000];   // 1h, 24h, 7d, 30d for repeat offenders
const GUARD_BAN_SCORE = 20;                               // score inside one hour that triggers a ban
const GUARD_RATE_GET  = 240;                              // requests per minute per IP
const GUARD_RATE_POST = 40;

/* ------------------------------------------------------------------ storage */
function guard_db(): PDO {
    static $g = null;
    if ($g) return $g;
    $dir = defined('DB_PATH') ? dirname(DB_PATH) : dirname(__DIR__) . '/data';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $g = new PDO('sqlite:' . $dir . '/guard.sqlite');
    $g->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $g->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $g->exec('PRAGMA busy_timeout=3000; PRAGMA journal_mode=WAL; PRAGMA synchronous=NORMAL;');
    $g->exec("
    CREATE TABLE IF NOT EXISTS events(id INTEGER PRIMARY KEY, ts INTEGER, ip TEXT, type TEXT, score INTEGER DEFAULT 0, severity TEXT DEFAULT 'info', path TEXT, detail TEXT);
    CREATE INDEX IF NOT EXISTS ev_ip ON events(ip, ts);
    CREATE INDEX IF NOT EXISTS ev_ts ON events(ts);
    CREATE TABLE IF NOT EXISTS bans(ip TEXT PRIMARY KEY, until INTEGER, reason TEXT, created INTEGER, level INTEGER DEFAULT 0, hits INTEGER DEFAULT 0, source TEXT DEFAULT 'auto');
    CREATE TABLE IF NOT EXISTS allow(ip TEXT PRIMARY KEY, note TEXT, until INTEGER DEFAULT 0, created INTEGER);
    CREATE TABLE IF NOT EXISTS rate(ip TEXT, b INTEGER, n INTEGER DEFAULT 0, p INTEGER DEFAULT 0, PRIMARY KEY(ip,b));
    CREATE TABLE IF NOT EXISTS files(path TEXT PRIMARY KEY, hash TEXT, size INTEGER, mtime INTEGER, approved INTEGER DEFAULT 1);
    CREATE TABLE IF NOT EXISTS findings(fkey TEXT PRIMARY KEY, ts INTEGER, last_ts INTEGER, kind TEXT, severity TEXT, title TEXT, detail TEXT, status TEXT DEFAULT 'open', alerted INTEGER DEFAULT 0);
    CREATE TABLE IF NOT EXISTS kv(k TEXT PRIMARY KEY, v TEXT);
    CREATE TABLE IF NOT EXISTS netlist(cidr TEXT PRIMARY KEY, lo INTEGER, hi INTEGER, src TEXT);
    ");
    return $g;
}
function guard_get(string $k, string $d = ''): string { try { $v = guard_db()->query("SELECT v FROM kv WHERE k=" . guard_db()->quote($k))->fetchColumn(); return $v === false ? $d : (string)$v; } catch (Throwable $e) { return $d; } }
function guard_set(string $k, string $v): void { guard_db()->prepare("INSERT INTO kv(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v")->execute([$k, $v]); }
function guard_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? '0'); }

/* ------------------------------------------------------------------ events and bans */
function guard_event(string $type, int $score, string $detail = '', string $severity = 'low', ?string $ip = null): void {
    if (str_starts_with((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'EmpreSecurityGuard')) return;
    try {
        $ip = $ip ?? guard_ip(); $g = guard_db();
        $path = mb_substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 300);
        $g->prepare("INSERT INTO events(ts,ip,type,score,severity,path,detail) VALUES(?,?,?,?,?,?,?)")->execute([time(), $ip, $type, $score, $severity, $path, mb_substr($detail, 0, 400)]);
        if ($score > 0 && guard_get('autoban', '1') === '1') {
            $sum = (int)$g->query("SELECT COALESCE(SUM(score),0) FROM events WHERE ip=" . $g->quote($ip) . " AND ts>" . (time() - 3600))->fetchColumn();
            if ($sum >= GUARD_BAN_SCORE && !guard_allowed($ip)) guard_ban($ip, "Score $sum in 1 hour (latest: $type)");
        }
    } catch (Throwable $e) { /* never break the site */ }
}
/** Public hook: call from login forms etc. */
function guard_note(string $type, int $score = 3, string $detail = ''): void { guard_event($type, $score, $detail, 'low'); }

function guard_allowed(string $ip): bool {
    if (str_starts_with((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'EmpreSecurityGuard') && ($ip === ($_SERVER['SERVER_ADDR'] ?? '') || in_array($ip, ['127.0.0.1', '::1'], true))) return true;   // the guard's own self-test
    try {
        $g = guard_db();
        $r = $g->query("SELECT until FROM allow WHERE ip=" . $g->quote($ip))->fetch();
        return $r && ((int)$r['until'] === 0 || (int)$r['until'] > time());
    } catch (Throwable $e) { return false; }
}
function guard_trust_ip(?string $ip = null, string $note = 'Signed-in staff', int $days = 30): void {
    try { $ip = $ip ?? guard_ip(); guard_db()->prepare("INSERT INTO allow(ip,note,until,created) VALUES(?,?,?,?) ON CONFLICT(ip) DO UPDATE SET until=CASE WHEN allow.until=0 THEN 0 ELSE excluded.until END")->execute([$ip, $note, time() + $days * 86400, time()]); guard_db()->prepare("DELETE FROM bans WHERE ip=?")->execute([$ip]); } catch (Throwable $e) {}
}
function guard_ban(string $ip, string $reason, ?int $secs = null, string $source = 'auto'): void {
    try {
        if ($ip === '' || $ip === '0' || in_array($ip, ['127.0.0.1', '::1'], true)) return;
        $g = guard_db();
        $prev = $g->query("SELECT level FROM bans WHERE ip=" . $g->quote($ip))->fetchColumn();
        $level = $prev === false ? 0 : min(count(GUARD_BAN_STEPS) - 1, (int)$prev + 1);
        $secs = $secs ?? GUARD_BAN_STEPS[$level];
        $g->prepare("INSERT INTO bans(ip,until,reason,created,level,source) VALUES(?,?,?,?,?,?) ON CONFLICT(ip) DO UPDATE SET until=excluded.until,reason=excluded.reason,created=excluded.created,level=excluded.level,source=excluded.source")
          ->execute([$ip, $secs <= 0 ? 2147483647 : time() + $secs, mb_substr($reason, 0, 200), time(), $level, $source]);
        $g->prepare("INSERT INTO events(ts,ip,type,score,severity,path,detail) VALUES(?,?,?,?,?,?,?)")->execute([time(), $ip, 'ban', 0, 'high', '', "Banned for " . ($secs <= 0 ? 'ever' : round($secs / 3600, 1) . 'h') . ': ' . $reason]);
    } catch (Throwable $e) {}
}
function guard_block_page(string $why, int $code = 403): never {
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('Retry-After: 900');
    $ref = strtoupper(substr(hash('sha256', guard_ip() . date('Ymd')), 0, 8));
    exit('<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Request blocked</title><body style="font-family:system-ui,sans-serif;background:#121010;color:#eee;display:grid;place-items:center;min-height:100vh;margin:0"><div style="max-width:460px;padding:28px;text-align:center"><div style="font-size:42px">🛡️</div><h1 style="font-size:22px;margin:.3em 0">Request blocked</h1><p style="color:#bbb;line-height:1.6">Our security system stopped this request (' . htmlspecialchars($why) . '). If you are a genuine visitor, please wait a few minutes and try again, or email us and quote reference <b>' . $ref . '</b>.</p></div></body>');
}

/* ------------------------------------------------------------------ headers */
function guard_headers(): void {
    if (headers_sent()) return;
    @header_remove('X-Powered-By'); @header_remove('Server');
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $csp = "default-src 'self'; script-src 'self' 'unsafe-inline' https://conversaai.com.ng https://www.googletagmanager.com https://www.google-analytics.com; "
         . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://conversaai.com.ng; font-src 'self' data: https://fonts.gstatic.com; "
         . "img-src 'self' data: blob: https:; media-src 'self' https:; connect-src 'self' https://conversaai.com.ng wss://conversaai.com.ng https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com; "
         . "frame-src https://conversaai.com.ng https://www.googletagmanager.com; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'" . ($https ? '; upgrade-insecure-requests' : '');
    header((guard_get('csp_mode', 'enforce') === 'report' ? 'Content-Security-Policy-Report-Only: ' : 'Content-Security-Policy: ') . $csp);
    header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin-allow-popups'); header('Cross-Origin-Resource-Policy: same-site');
    if ($https) header('Strict-Transport-Security: max-age=31536000');
    if (str_contains((string)($_SERVER['REQUEST_URI'] ?? ''), '/admin') || str_contains((string)($_SERVER['REQUEST_URI'] ?? ''), 'student-')) header('Cache-Control: no-store');
}

/* ------------------------------------------------------------------ web application firewall */
function guard_rules(): array {
    // [name, regex, score]   high-confidence signatures only, to keep false positives near zero
    return [
        ['path-traversal',   '~(\.\./|\.\.\\\\|%2e%2e(%2f|/|%5c)|%252e%252e|\.\.%2f|%c0%ae)~i', 10],
        ['sql-injection',    '~(union(\s|/\*.*?\*/|\+|%20)+(all(\s|\+|%20)+)?select\b|\bselect\b.{1,80}\bfrom\b.{1,80}(information_schema|sqlite_master|pg_catalog|mysql\.user)|(\'|"|\)|\b)\s*(or|and)\s+\(?\s*\d+\s*\)?\s*=\s*\(?\s*\d+|\bsleep\s*\(\s*\d+\s*\)|\bbenchmark\s*\(|\bwaitfor\s+delay\b|;\s*(drop|alter|truncate)\s+table\b|\bload_file\s*\(|\binto\s+(out|dump)file\b|\bpg_sleep\s*\()~is', 10],
        ['xss',              '~(<\s*script\b|<\s*/\s*script|javascript\s*:|\bon(error|load|mouseover|focus|click|toggle|begin)\s*=|<\s*(iframe|svg|object|embed|meta|link|body)[^>]*\s(src|href|onload|http-equiv)\s*=|document\.cookie|String\.fromCharCode\s*\()~i', 10],
        ['file-inclusion',   '~((php|data|expect|phar|zip|glob|input|file|gopher|dict|ftp)://|/etc/(passwd|shadow|hosts)|/proc/self|\bwin\.ini\b|boot\.ini)~i', 10],
        ['code-execution',   '~(\$\{jndi:|\b(eval|base64_decode|system|passthru|shell_exec|proc_open|popen)\s*\(\s*[\'"$]|\|\s*(sh|bash|nc|curl|wget)\s)~i', 10],
        ['header-injection', '~(%0d|%0a|\r|\n)\s*(set-cookie|location|content-type|bcc|cc|to)\s*:~i', 10],
        ['ssti',             '~(\{\{.{0,40}(config|self|request|_?_?class_?_?).{0,40}\}\}|\$\{\s*\d+\s*[*+]\s*\d+\s*\}|<%=?.{0,30}%>)~i', 8],
    ];
}
/** Paths that do not exist on this site and are only ever requested by scanners and attackers. */
function guard_probe_re(): string {
    return '~(/\.(env|git|svn|hg|htpasswd|htaccess|aws|ssh|docker|npmrc|bash_history|DS_Store|idea)(/|$|\.)|/wp-(login|admin|content|includes|json)|/xmlrpc\.php|/wp-config|phpmyadmin|/pma/|/adminer|/phpinfo|/vendor/(phpunit|composer)|/cgi-bin/|/actuator|/server-status|/server-info|/boaform|/HNAP1|/solr/|/jenkins|/manager/html|/console/|/\.well-known/(?!acme|security|assetlinks|apple|change)|/(shell|c99|r57|b374k|wso|alfa|webshell|cmd|backdoor|eval-stdin)\.php|\.(phtml|phar|pht|asp|aspx|jsp|cgi|pl|sh|bak|old|orig|swp|sql|tar|gz|tgz|zip|7z|rar|log|ini|conf|yml|yaml|lock|dist)(\?|$)|/(config|composer|package|docker-compose)\.(json|ya?ml|lock)$|/(\.|%2e)(git|env))~i';
}
function guard_bad_ua(string $ua): ?string {
    if (preg_match('~(sqlmap|nikto|nmap|masscan|acunetix|nessus|openvas|dirbuster|gobuster|wfuzz|feroxbuster|zgrab|nuclei|hydra|havij|ffuf|w3af|arachni|burpcollaborator|jaeles|metasploit|netsparker|appscan|skipfish|whatweb|wpscan|commix|xsstrike)~i', $ua, $m)) return strtolower($m[1]);
    return null;
}
/** Flatten request values so the rules see everything an attacker can control. */
function guard_flat($v, int $depth = 0): array {
    if ($depth > 4) return [];
    if (!is_array($v)) return [(string)$v];
    $o = []; foreach ($v as $k => $x) { $o[] = (string)$k; foreach (guard_flat($x, $depth + 1) as $y) $o[] = $y; } return $o;
}
function guard_inspect(): void {
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/'); $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? ''); $path = (string)parse_url($uri, PHP_URL_PATH);
    $hit = null; $score = 0;
    if (in_array($method, ['TRACE', 'TRACK', 'CONNECT', 'DEBUG'], true)) { guard_event('bad-method', 6, $method, 'medium'); guard_block_page('method not allowed', 405); }
    if (strlen($uri) > 4096) { guard_event('long-uri', 6, strlen($uri) . ' bytes', 'medium'); guard_block_page('request too long', 414); }
    if (($b = guard_bad_ua($ua))) { guard_event('scanner', 20, "Scanner tool: $b", 'high'); guard_block_page('automated scanner'); }
    if (preg_match(guard_probe_re(), rawurldecode($path)) && !preg_match('~^/(robots\.txt|sitemap\.xml|llms\.txt)$~', $path)) {
        guard_event('probe', 10, 'Probe of non-existent sensitive path', 'high'); guard_block_page('suspicious request');
    }
    if ($ua === '') { guard_event('no-ua', 2, 'Empty user agent', 'low'); }
    $isAdminArea = (bool)preg_match('~^/admin(/|$)~', $path);
    // everything an attacker can control: the URL, query, form values and cookies.
    // Staff forms may legitimately hold snippets (tracking codes), so only the strictest rules apply to their POST bodies.
    $targets = [[rawurldecode(rawurldecode($uri)), 'url']];
    foreach (guard_flat($_GET) as $x) $targets[] = [$x, 'get'];
    if ($method === 'POST') foreach (guard_flat($_POST) as $x) if (strlen($x) < 20000) $targets[] = [$x, $isAdminArea ? 'adminpost' : 'post'];
    foreach (guard_flat($_COOKIE) as $x) $targets[] = [$x, 'cookie'];
    foreach ($targets as [$val, $src]) {
        if (strlen($val) < 3) continue;
        foreach (guard_rules() as [$name, $re, $sc]) {
            if ($src === 'adminpost' && !in_array($name, ['path-traversal', 'file-inclusion'], true)) continue;
            if (@preg_match($re, $val)) { $hit = $name; $score = $sc; $sample = mb_substr($val, 0, 120); break 2; }
        }
    }
    if ($hit) { guard_event('waf-' . $hit, $score, 'Matched: ' . ($sample ?? ''), 'high'); guard_block_page('suspicious input'); }
}
function guard_ratelimit(): void {
    $g = guard_db(); $ip = guard_ip(); $b = intdiv(time(), 60); $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 1 : 0;
    $g->prepare("INSERT INTO rate(ip,b,n,p) VALUES(?,?,1,?) ON CONFLICT(ip,b) DO UPDATE SET n=n+1,p=p+?")->execute([$ip, $b, $post, $post]);
    $r = $g->query("SELECT n,p FROM rate WHERE ip=" . $g->quote($ip) . " AND b=$b")->fetch();
    if ($r && ((int)$r['n'] > GUARD_RATE_GET || (int)$r['p'] > GUARD_RATE_POST)) {
        guard_event('rate-limit', 12, "{$r['n']} requests/min ({$r['p']} POST)", 'medium');
        guard_block_page('too many requests', 429);
    }
}
function guard_in_netlist(string $ip): ?string {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return null;
    $n = ip2long($ip); if ($n === false) return null;
    $g = guard_db(); $r = $g->query("SELECT cidr,src FROM netlist WHERE lo<=$n AND hi>=$n LIMIT 1")->fetch();
    return $r ? $r['src'] . ' ' . $r['cidr'] : null;
}

/** Entry point, called first thing on every web request. Fails open. */
function guard_request(): void {
    if (PHP_SAPI === 'cli') return;
    try { guard_headers(); } catch (Throwable $e) {}
    try {
        $ip = guard_ip(); $g = guard_db();
        // remember our own address (used by self-tests) and trigger the built-in scheduler
        if (guard_get('site_host') === '' && !empty($_SERVER['HTTP_HOST'])) { guard_set('site_host', preg_replace('~[^a-z0-9.\-:]~i', '', (string)$_SERVER['HTTP_HOST'])); guard_set('site_https', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? '1' : '0'); }
        if (guard_get('enabled', '1') !== '1') return;
        if (!guard_allowed($ip)) {
            $b = $g->query("SELECT * FROM bans WHERE ip=" . $g->quote($ip))->fetch();
            if ($b && (int)$b['until'] > time()) { $g->exec("UPDATE bans SET hits=hits+1 WHERE ip=" . $g->quote($ip)); guard_block_page('your address is temporarily blocked'); }
            if (($nl = guard_in_netlist($ip))) { guard_event('threat-list', 20, "Listed in $nl", 'high'); guard_block_page('address on a threat list'); }
            guard_ratelimit();
            guard_inspect();
        }
    } catch (Throwable $e) { /* fail open */ }
    register_shutdown_function('guard_pseudo_cron');
}
/** If the real cron has not run for 6 minutes, run the job after the page has been sent. */
function guard_pseudo_cron(): void {
    try {
        if (guard_get('enabled', '1') !== '1') return;
        if (time() - (int)guard_get('last_run', '0') < 360) return;
        if (!guard_lock()) return;
        $detached = false;
        if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); $detached = true; }
        elseif (function_exists('litespeed_finish_request')) { @litespeed_finish_request(); $detached = true; }
        @ignore_user_abort(true); @set_time_limit(90);
        guard_run('traffic', $detached);   // if the page cannot be sent first, skip the slow internet lookups so no visitor waits
    } catch (Throwable $e) {}
}
function guard_lock(): bool {
    $f = (defined('DB_PATH') ? dirname(DB_PATH) : dirname(__DIR__) . '/data') . '/guard.lock';
    if (is_file($f) && time() - (int)@filemtime($f) < 240) return false;
    return (bool)@file_put_contents($f, (string)time());
}

/* ------------------------------------------------------------------ findings and alerts */
function guard_finding(string $key, string $severity, string $title, string $detail, string $kind = 'config'): void {
    $g = guard_db(); $now = time();
    $ex = $g->query("SELECT status FROM findings WHERE fkey=" . $g->quote($key))->fetch();
    if ($ex) { $g->prepare("UPDATE findings SET last_ts=?,detail=?,severity=?,title=?" . ($ex['status'] === 'resolved' ? ",status='open',alerted=0" : '') . " WHERE fkey=? AND status<>'ignored'")->execute([$now, $detail, $severity, $title, $key]); }
    else $g->prepare("INSERT INTO findings(fkey,ts,last_ts,kind,severity,title,detail) VALUES(?,?,?,?,?,?,?)")->execute([$key, $now, $now, $kind, $severity, $title, $detail]);
}
function guard_resolve(string $key): void { guard_db()->prepare("UPDATE findings SET status='resolved',last_ts=? WHERE fkey=? AND status='open'")->execute([time(), $key]); }
function guard_resolve_prefix(string $prefix, array $keep = []): void {
    foreach (guard_db()->query("SELECT fkey FROM findings WHERE status='open' AND fkey LIKE " . guard_db()->quote($prefix . '%'))->fetchAll(PDO::FETCH_COLUMN) as $k) if (!in_array($k, $keep, true)) guard_resolve($k);
}
function guard_alerts(): void {
    $g = guard_db();
    $rows = $g->query("SELECT * FROM findings WHERE status='open' AND alerted=0 AND severity IN ('critical','high') ORDER BY ts")->fetchAll();
    $bans = $g->query("SELECT COUNT(*) FROM bans WHERE created>" . (time() - 300))->fetchColumn();
    $last = (int)guard_get('last_alert', '0');
    if (!$rows || time() - $last < 600) return;
    $to = trim(guard_get('alert_email', '')) ?: (defined('NOTIFY_EMAIL') ? NOTIFY_EMAIL : '');
    if ($to === '' || !function_exists('send_mail')) return;
    $body = "Empre Security Guard has raised " . count($rows) . " new alert(s):\n\n";
    foreach ($rows as $r) $body .= '[' . strtoupper($r['severity']) . '] ' . $r['title'] . "\n" . $r['detail'] . "\n\n";
    if ($bans) $body .= "Automatic bans in the last 5 minutes: $bans\n\n";
    $body .= "Review and act on these under Admin > System > Security.\n";
    if (@send_mail($to, '[Empre Security] ' . count($rows) . ' new alert(s): ' . $rows[0]['title'], $body)) {
        guard_set('last_alert', (string)time());
        foreach ($rows as $r) $g->prepare("UPDATE findings SET alerted=1 WHERE fkey=?")->execute([$r['fkey']]);
    }
}

/* ------------------------------------------------------------------ file integrity and malware */
function guard_root(): string { return dirname(__DIR__); }
function guard_signatures(): array {
    return [
        'obfuscated eval'          => '~\beval\s*\(\s*(base64_decode|gzinflate|gzuncompress|str_rot13|rawurldecode|hex2bin)\s*\(~i',
        'eval of request data'     => '~\b(eval|assert|create_function)\s*\(\s*[^;]{0,40}\$_(GET|POST|REQUEST|COOKIE|SERVER)~i',
        'shell exec of request'    => '~\b(system|exec|shell_exec|passthru|popen|proc_open)\s*\(\s*[^;]{0,60}\$_(GET|POST|REQUEST|COOKIE)~i',
        'callback from request'    => '~\b(array_map|call_user_func(_array)?|usort|uasort|array_filter|register_shutdown_function)\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)~i',
        'preg /e modifier'         => '~preg_replace\s*\(\s*([\'"])([/#\~|!@%])(?:(?!\1)[^\n]){1,80}?\2[a-z]*e[a-z]*\1\s*,~i',
        'include of request path'  => '~\b(include|require)(_once)?\s*\(?\s*\$_(GET|POST|REQUEST|COOKIE)~i',
        'known webshell'           => '~(c99shell|r57shell|b374k|wso\s*shell|FilesMan|WSOshell|Weevely|php-backdoor|IndoXploit|alfa\s*team|p0wny|China\s*Chopper|\bphpspy\b)~i',
        'remote code download'     => '~(file_put_contents|fwrite|fputs)\s*\([^;]{0,120}(file_get_contents|curl_exec)\s*\(\s*[\'"]https?://~i',
        'variable-function exec'   => '~\$\w+\s*=\s*[\'"](system|exec|shell_exec|passthru|assert|eval)[\'"]\s*;\s*\$\w+\s*\(~i',
        'long base64 blob'         => '~[\'"][A-Za-z0-9+/]{1500,}={0,2}[\'"]~',
        'hidden htaccess handler'  => '~(AddHandler|SetHandler|AddType)\s+[^\n]*(php|cgi)[^\n]*\.(jpg|png|gif|txt|ico|svg)~i',
        'auto_prepend injection'   => '~(auto_prepend_file|auto_append_file)\s*[= ]~i',
    ];
}
function guard_scan_content(string $path, string $body): array {
    $hits = [];
    foreach (guard_signatures() as $name => $re) if (@preg_match($re, $body)) $hits[] = $name;
    return $hits;
}
/** What to watch. [dir relative to root, recursive, extensions, zone] zone: code = expected to change only on deploy; danger = must never hold scripts */
function guard_watch(): array {
    return [
        ['', false, ['php', 'htaccess', 'user.ini', 'phtml', 'phar'], 'code'],
        ['admin', true, ['php', 'htaccess'], 'code'], ['inc', true, ['php', 'htaccess'], 'code'], ['lib', true, ['php', 'htaccess'], 'code'], ['cron', true, ['php', 'htaccess'], 'code'],
        ['assets/js', true, ['js'], 'code'], ['assets/css', true, ['css'], 'code'],
        ['assets/img', true, ['php', 'phtml', 'phar', 'pht', 'php5', 'php7', 'htaccess', 'js', 'html', 'cgi', 'pl', 'sh'], 'danger'],
        ['data', true, ['php', 'phtml', 'phar', 'pht', 'php5', 'php7', 'js', 'html', 'cgi', 'pl', 'sh', 'asp', 'aspx', 'jsp'], 'danger'],
    ];
}
function guard_walk(): array {
    $root = guard_root(); $out = [];
    foreach (guard_watch() as [$dir, $rec, $exts, $zone]) {
        $base = $root . ($dir === '' ? '' : '/' . $dir); if (!is_dir($base)) continue;
        $it = $rec ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) : new DirectoryIterator($base);
        foreach ($it as $f) {
            if (!$f->isFile()) continue; $name = $f->getFilename(); $rel = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($root))), '/');
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION)); if ($name[0] === '.') $ext = ltrim(strtolower($name), '.');
            if (!in_array($ext, $exts, true)) continue;
            if ($zone === 'danger' && ($rel === 'data/index.html' || $rel === 'data/.htaccess' || str_starts_with($rel, 'data/quarantine/'))) continue;
            $out[$rel] = [$f->getSize(), $f->getMTime(), $zone, $f->getPathname()];
        }
    }
    return $out;
}
function guard_quarantine(string $abs, string $rel, string $why): bool {
    $q = (defined('DB_PATH') ? dirname(DB_PATH) : guard_root() . '/data') . '/quarantine'; if (!is_dir($q)) @mkdir($q, 0750, true);
    $dest = $q . '/' . date('Ymd-His') . '_' . preg_replace('~[^A-Za-z0-9._-]+~', '_', $rel) . '.quarantined';
    if (@rename($abs, $dest) || (@copy($abs, $dest) && @unlink($abs))) { @chmod($dest, 0600); guard_event('quarantine', 0, "$rel — $why", 'critical', 'system'); return true; }
    return false;
}
function guard_integrity(bool $rebaseline = false): array {
    $g = guard_db(); $now = time(); $files = guard_walk(); $stats = ['new' => 0, 'changed' => 0, 'gone' => 0, 'quarantined' => 0, 'malware' => 0];
    $first = guard_get('baseline_at') === '';
    $known = []; foreach ($g->query("SELECT * FROM files")->fetchAll() as $r) $known[$r['path']] = $r;
    $ins = $g->prepare("INSERT INTO files(path,hash,size,mtime,approved) VALUES(?,?,?,?,1) ON CONFLICT(path) DO UPDATE SET hash=excluded.hash,size=excluded.size,mtime=excluded.mtime,approved=1");
    $open = [];
    $g->beginTransaction();
    foreach ($files as $rel => [$size, $mtime, $zone, $abs]) {
        $k = $known[$rel] ?? null;
        if ($k && (int)$k['size'] === $size && (int)$k['mtime'] === $mtime && (int)$k['approved'] === 1) continue;   // unchanged since last look
        $body = @file_get_contents($abs); if ($body === false) continue; $hash = hash('sha256', $body);
        if ($k && $k['hash'] === $hash) { $ins->execute([$rel, $hash, $size, $mtime]); continue; }                 // touched, not changed
        $sig = ($rel === 'lib/guard.php') ? [] : guard_scan_content($rel, $body);   // its own signature list names the very things it hunts
        if ($zone === 'danger' && strtolower($name = basename($rel)) === '.htaccess' && !$sig) { $ins->execute([$rel, $hash, $size, $mtime]); continue; }   // a plain .htaccess (like our own deny-scripts rule) is fine; one with handler tricks is not
        if ($zone === 'danger') {      // scripts have no business in these folders: remove first, report second
            if (guard_quarantine($abs, $rel, 'script file in a data folder')) { $stats['quarantined']++; guard_finding('quar:' . $rel, 'critical', 'Script file quarantined: ' . $rel, 'A script file appeared in a folder that must only hold images, uploads or data. It was moved to data/quarantine. ' . ($sig ? 'It matched: ' . implode(', ', $sig) . '. ' : '') . 'Check how it got there (a vulnerable upload, a stolen FTP/cPanel login?).', 'malware'); }
            continue;
        }
        if ($rebaseline || $first) { $ins->execute([$rel, $hash, $size, $mtime]); if ($sig && !$first) { $stats['malware']++; guard_finding('mal:' . $rel, 'critical', 'Suspicious code in ' . $rel, 'Matched: ' . implode(', ', $sig), 'malware'); } continue; }
        if (!$k) {                     // a brand-new code file
            $stats['new']++;
            if ($sig) { $stats['malware']++; if (guard_quarantine($abs, $rel, 'new file with malware signature: ' . implode(', ', $sig))) { $stats['quarantined']++; guard_finding('mal:' . $rel, 'critical', 'Malware quarantined: ' . $rel, 'A new file matching known attack code (' . implode(', ', $sig) . ') was removed automatically.', 'malware'); continue; } }
            guard_finding('new:' . $rel, $sig ? 'critical' : 'high', 'New code file: ' . $rel, 'This file was not in the approved baseline. If you just deployed, approve the changes; if not, treat it as a break-in.' . ($sig ? ' It matched: ' . implode(', ', $sig) : ''), 'integrity');
            $g->prepare("INSERT OR REPLACE INTO files(path,hash,size,mtime,approved) VALUES(?,?,?,?,0)")->execute([$rel, $hash, $size, $mtime]);
        } else {                        // an approved file changed
            $stats['changed']++;
            if ($sig) $stats['malware']++;
            guard_finding('chg:' . $rel, $sig ? 'critical' : 'high', ($sig ? 'Code injected into ' : 'Code file modified: ') . $rel, ($sig ? 'It now matches: ' . implode(', ', $sig) . '. ' : '') . 'The file differs from the approved copy. Approve if you deployed it; otherwise restore it from Git and change your cPanel/FTP/GitHub passwords.', 'integrity');
            $g->prepare("UPDATE files SET approved=0,hash=?,size=?,mtime=? WHERE path=?")->execute([$hash, $size, $mtime, $rel]);
        }
    }
    foreach ($known as $rel => $k) if (!isset($files[$rel]) && (int)$k['approved'] === 1 && !str_starts_with($rel, 'data/')) {
        if ($rebaseline) { $g->prepare("DELETE FROM files WHERE path=?")->execute([$rel]); continue; }
        $stats['gone']++; guard_finding('gone:' . $rel, 'medium', 'Code file removed: ' . $rel, 'An approved file is no longer on the server.', 'integrity');
        $g->prepare("DELETE FROM files WHERE path=?")->execute([$rel]);
    }
    $g->commit();
    if ($first) guard_set('baseline_at', (string)$now);
    if ($rebaseline) { $g->exec("UPDATE findings SET status='resolved' WHERE kind='integrity' AND status='open'"); guard_set('baseline_at', (string)$now); }
    guard_set('files_tracked', (string)count($files));
    return $stats;
}
function guard_approve_all(): void { guard_integrity(true); }

/* ------------------------------------------------------------------ staff accounts */
function guard_admins(): void {
    if (!function_exists('q')) return;
    $rows = q("SELECT id,email,role,status,active FROM admins ORDER BY id");
    $snap = []; foreach ($rows as $r) $snap[$r['id']] = $r['email'] . '|' . $r['role'] . '|' . $r['status'] . '|' . $r['active'];
    $prev = json_decode(guard_get('admins_snap', ''), true);
    if (is_array($prev)) {
        foreach ($snap as $id => $s) {
            if (!isset($prev[$id])) guard_finding('adm:new:' . $id . ':' . substr(md5($s), 0, 6), (str_contains($s, 'super_admin') ? 'critical' : 'high'), 'New staff account: ' . explode('|', $s)[0], 'Role: ' . explode('|', $s)[1] . '. If you did not create this account, remove it and change all admin passwords now.', 'account');
            elseif ($prev[$id] !== $s) { [$e0, $r0] = explode('|', $prev[$id]); [$e1, $r1] = explode('|', $s); if ($r0 !== $r1 || $e0 !== $e1) guard_finding('adm:chg:' . $id . ':' . substr(md5($s), 0, 6), ($r1 === 'super_admin' ? 'critical' : 'medium'), 'Staff account changed: ' . $e1, "Role $r0 → $r1" . ($e0 !== $e1 ? ", e-mail $e0 → $e1" : '') . '. Confirm this was you.', 'account'); }
        }
    }
    guard_set('admins_snap', json_encode($snap));
}

/* ------------------------------------------------------------------ configuration audit and self-tests */
function guard_http(string $url, int $timeout = 8, bool $headers = false): array {
    $res = ['code' => 0, 'body' => '', 'headers' => [], 'err' => ''];
    if (function_exists('curl_init')) {
        $c = curl_init($url);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => false, CURLOPT_USERAGENT => 'EmpreSecurityGuard/' . GUARD_VERSION . ' (self-test)', CURLOPT_SSL_VERIFYPEER => true]);
        $raw = curl_exec($c);
        if ($raw === false) { $res['err'] = curl_error($c); curl_close($c); return $res; }
        $res['code'] = (int)curl_getinfo($c, CURLINFO_HTTP_CODE); $hs = (int)curl_getinfo($c, CURLINFO_HEADER_SIZE); curl_close($c);
        $res['body'] = substr((string)$raw, $hs, 200000);
        foreach (explode("\r\n", substr((string)$raw, 0, $hs)) as $l) if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $res['headers'][strtolower(trim($k))] = trim($v); }
        return $res;
    }
    $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 0, 'user_agent' => 'EmpreSecurityGuard/' . GUARD_VERSION]]);
    $b = @file_get_contents($url, false, $ctx);
    if ($b === false && empty($http_response_header)) { $res['err'] = 'request failed'; return $res; }
    $res['body'] = substr((string)$b, 0, 200000);
    foreach ($http_response_header ?? [] as $i => $l) { if ($i === 0 && preg_match('~\s(\d{3})\s~', $l, $m)) $res['code'] = (int)$m[1]; elseif (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $res['headers'][strtolower(trim($k))] = trim($v); } }
    return $res;
}
function guard_base(): string {
    $h = guard_get('site_host'); if ($h === '') return '';
    return (guard_get('site_https', '0') === '1' ? 'https://' : 'http://') . $h;
}
function guard_audit(bool $deep = false): void {
    // PHP support status
    $v = PHP_VERSION; $mm = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    $eol = ['7.4' => '2022-11-28', '8.0' => '2023-11-26', '8.1' => '2025-12-31', '8.2' => '2026-12-31', '8.3' => '2027-12-31', '8.4' => '2028-12-31', '8.5' => '2029-12-31'];
    $d = $eol[$mm] ?? (version_compare($mm, '8.5', '>') ? '2099-01-01' : '2000-01-01'); $days = (int)floor((strtotime($d) - time()) / 86400);
    if ($days < 0) guard_finding('cfg:php-eol', 'critical', "PHP $mm is no longer supported", "PHP $v stopped receiving security fixes on $d. Switch to PHP 8.3 or 8.4 in cPanel > Select PHP Version (test the site afterwards).", 'config');
    elseif ($days < 60) guard_finding('cfg:php-eol', 'high', "PHP $mm security support ends in $days days", "PHP $v stops receiving security fixes on $d. Plan the move to PHP 8.3 or 8.4 in cPanel > Select PHP Version.", 'config');
    else guard_resolve('cfg:php-eol');
    // runtime settings
    $bad = [];
    if (filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN)) $bad[] = 'display_errors is ON (error messages can leak paths and queries)';
    if (filter_var(ini_get('allow_url_include'), FILTER_VALIDATE_BOOLEAN)) $bad[] = 'allow_url_include is ON';
    if ($bad) guard_finding('cfg:php-ini', 'medium', 'Unsafe PHP settings', implode('; ', $bad) . '. Change them in cPanel > MultiPHP INI Editor.', 'config'); else guard_resolve('cfg:php-ini');
    // file permissions: tighten automatically, and only complain about what is truly dangerous
    $dataDir = defined('DB_PATH') ? dirname(DB_PATH) : guard_root() . '/data'; $perm = [];
    foreach ([[$dataDir, 0750], [defined('DB_PATH') ? DB_PATH : '', 0640], [guard_root() . '/config.php', 0640], [$dataDir . '/guard.sqlite', 0640]] as [$f, $mode]) {
        if ($f === '' || !file_exists($f)) continue;
        $cur = fileperms($f) & 0777;
        if ($cur & 0002) { if (!@chmod($f, $mode)) $perm[] = basename($f) . ' is world-writable (' . sprintf('%04o', $cur) . ') and could not be fixed automatically'; }
        elseif (($cur & 0007) && !is_dir($f)) @chmod($f, $mode);   // quietly make secrets private
    }
    if ($perm) guard_finding('cfg:perms', 'high', 'File permissions too open', implode('; ', $perm) . '. Set folders to 750/755 and files to 640/644 in cPanel File Manager.', 'config'); else guard_resolve('cfg:perms');
    foreach (['data/.htaccess'] as $must) if (!is_file(guard_root() . '/' . $must)) $perm2[] = $must;
    if (!empty($perm2)) guard_finding('cfg:htaccess-data', 'critical', 'data/.htaccess is missing', 'The database folder is no longer protected from the web. Restore data/.htaccess immediately.', 'config'); else guard_resolve('cfg:htaccess-data');
    // exposure self-test over HTTP (hourly)
    $base = guard_base();
    if ($base !== '' && (time() - (int)guard_get('last_probe', '0') > 3300 || $deep)) {
        guard_set('last_probe', (string)time()); $fails = [];
        $db = defined('DB_PATH') ? basename(DB_PATH) : 'x.sqlite';
        foreach (['/data/' . $db => 'database file', '/data/guard.sqlite' => 'guard database', '/data/uploads/' => 'uploads folder', '/lib/bootstrap.php' => 'library code', '/cron/guard.php' => 'security cron script', '/.git/config' => 'git repository', '/.env' => 'environment file', '/README.md' => 'README', '/build.py' => 'build script', '/.cpanel.yml' => 'deploy file'] as $p => $label) {
            $r = guard_http($base . $p, 6);
            if ($r['code'] === 200 && trim($r['body']) !== '' && !str_contains($r['body'], 'Request blocked')) $fails[] = "$label ($p) is publicly readable";
        }
        $r = guard_http($base . '/config.php', 6); if ($r['code'] === 200 && preg_match('~(DB_PATH|resend|smtp_pass)~i', $r['body'])) $fails[] = 'config.php is being displayed as text (PHP is not executing it)';
        if ($fails) guard_finding('exp:files', 'critical', 'Sensitive files are exposed to the internet', implode("\n", $fails) . "\nFix: confirm .htaccess is deployed and Apache AllowOverride is enabled; move the file out of the web root.", 'exposure'); else guard_resolve('exp:files');
        $home = guard_http($base . '/', 8);
        if ($home['code'] > 0) {
            $h = $home['headers']; $miss = [];
            foreach (['x-content-type-options' => 'X-Content-Type-Options', 'content-security-policy' => 'Content-Security-Policy', 'x-frame-options' => 'X-Frame-Options', 'referrer-policy' => 'Referrer-Policy'] as $k => $n) if (!isset($h[$k]) && !($k === 'content-security-policy' && isset($h['content-security-policy-report-only']))) $miss[] = $n;
            if (guard_get('site_https') === '1' && !isset($h['strict-transport-security'])) $miss[] = 'Strict-Transport-Security';
            if ($miss) guard_finding('exp:headers', 'medium', 'Security headers missing on the live site', implode(', ', $miss) . ' not returned.', 'exposure'); else guard_resolve('exp:headers');
            $leak = []; if (isset($h['x-powered-by'])) $leak[] = 'X-Powered-By: ' . $h['x-powered-by']; if (isset($h['server']) && preg_match('~/\d~', $h['server'])) $leak[] = 'Server: ' . $h['server'];
            if ($leak) guard_finding('exp:banner', 'low', 'Server reveals software versions', implode('; ', $leak) . '. Ask the host to set ServerTokens Prod / expose_php Off.', 'exposure'); else guard_resolve('exp:banner');
            if (!empty($h['server'])) guard_set('server_banner', $h['server']);
        }
        if (guard_get('site_https') === '1') {
            $ht = guard_http('http://' . guard_get('site_host') . '/', 6);
            if ($ht['code'] > 0 && !($ht['code'] >= 300 && $ht['code'] < 400 && str_starts_with((string)($ht['headers']['location'] ?? ''), 'https://'))) guard_finding('exp:https', 'high', 'HTTP does not redirect to HTTPS', 'Visitors on http:// are not forced onto the encrypted site. Enable "Force HTTPS Redirect" in cPanel > Domains.', 'exposure'); else guard_resolve('exp:https');
        }
    }
    // TLS certificate expiry (daily)
    if (guard_get('site_https') === '1' && (time() - (int)guard_get('last_tls', '0') > 86000 || $deep)) {
        guard_set('last_tls', (string)time()); $host = preg_replace('~:\d+$~', '', guard_get('site_host'));
        $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'SNI_enabled' => true, 'peer_name' => $host]]);
        $s = @stream_socket_client("ssl://$host:443", $en, $es, 6, STREAM_CLIENT_CONNECT, $ctx);
        if ($s) { $cert = stream_context_get_params($s)['options']['ssl']['peer_certificate'] ?? null; $info = $cert ? openssl_x509_parse($cert) : null;
            if ($info) { $left = (int)floor(($info['validTo_time_t'] - time()) / 86400); guard_set('tls_days', (string)$left);
                if ($left < 0) guard_finding('tls:expiry', 'critical', 'TLS certificate has EXPIRED', "Browsers now warn visitors. Renew in cPanel > SSL/TLS Status (AutoSSL).", 'config');
                elseif ($left < 14) guard_finding('tls:expiry', 'high', "TLS certificate expires in $left days", 'Check that AutoSSL is running in cPanel > SSL/TLS Status.', 'config'); else guard_resolve('tls:expiry'); } }
    }
}

/* ------------------------------------------------------------------ threat intelligence: CVEs, exploited vulnerabilities, bad networks */
function guard_intel(): void {
    $g = guard_db();
    // 1) Spamhaus DROP list (networks run by criminals), refreshed daily
    if (time() - (int)guard_get('last_drop', '0') > 86000) {
        guard_set('last_drop', (string)time());
        $r = guard_http('https://www.spamhaus.org/drop/drop.txt', 12);
        if ($r['code'] === 200 && preg_match_all('~^(\d+\.\d+\.\d+\.\d+)/(\d+)~m', $r['body'], $m, PREG_SET_ORDER) && count($m) > 50) {
            $g->beginTransaction(); $g->exec("DELETE FROM netlist WHERE src='Spamhaus DROP'"); $st = $g->prepare("INSERT OR REPLACE INTO netlist(cidr,lo,hi,src) VALUES(?,?,?,?)");
            foreach ($m as $x) { $lo = ip2long($x[1]); $bits = (int)$x[2]; if ($lo === false || $bits < 8 || $bits > 32) continue; $mask = $bits === 0 ? 0 : (~((1 << (32 - $bits)) - 1)) & 0xFFFFFFFF; $lo = $lo & $mask; $hi = $lo | (~$mask & 0xFFFFFFFF); $st->execute([$x[1] . '/' . $x[2], $lo, $hi, 'Spamhaus DROP']); }
            $g->commit(); guard_set('drop_count', (string)count($m));
        } else guard_set('drop_err', date('c') . ' ' . ($r['err'] ?: 'HTTP ' . $r['code']));
    }
    // 2) CISA Known Exploited Vulnerabilities + NVD lookups for the software we actually run, daily
    if (time() - (int)guard_get('last_cve', '0') < 86000) return;
    guard_set('last_cve', (string)time());
    $kev = []; $r = guard_http('https://www.cisa.gov/sites/default/files/feeds/known_exploited_vulnerabilities.json', 25);
    if ($r['code'] === 200 && ($j = json_decode($r['body'], true)) && !empty($j['vulnerabilities'])) { foreach ($j['vulnerabilities'] as $v) $kev[$v['cveID']] = $v; guard_set('kev_count', (string)count($kev)); }
    $targets = ['PHP ' . PHP_VERSION => 'cpe:2.3:a:php:php:' . PHP_VERSION . ':*:*:*:*:*:*:*'];
    try { $sv = (string)db()->query('select sqlite_version()')->fetchColumn(); if ($sv) $targets['SQLite ' . $sv] = 'cpe:2.3:a:sqlite:sqlite:' . $sv . ':*:*:*:*:*:*:*'; } catch (Throwable $e) {}
    if (preg_match('~Apache/(\d+\.\d+\.\d+)~', guard_get('server_banner'), $m)) $targets['Apache ' . $m[1]] = 'cpe:2.3:a:apache:http_server:' . $m[1] . ':*:*:*:*:*:*:*';
    $report = []; $keepKeys = [];
    foreach ($targets as $label => $cpe) {
        $r = guard_http('https://services.nvd.nist.gov/rest/json/cves/2.0?noRejected&cpeName=' . rawurlencode($cpe) . '&resultsPerPage=200', 30);
        if ($r['code'] !== 200 || !($j = json_decode($r['body'], true))) { $report[$label] = 'lookup failed (' . ($r['err'] ?: 'HTTP ' . $r['code']) . ')'; continue; }
        $crit = $high = 0; $exploited = []; $top = [];
        foreach ($j['vulnerabilities'] ?? [] as $x) {
            $c = $x['cve']; $id = $c['id']; $score = 0.0;
            foreach (['cvssMetricV31', 'cvssMetricV40', 'cvssMetricV30', 'cvssMetricV2'] as $mk) if (!empty($c['metrics'][$mk][0]['cvssData']['baseScore'])) { $score = (float)$c['metrics'][$mk][0]['cvssData']['baseScore']; break; }
            if ($score >= 9) $crit++; elseif ($score >= 7) $high++;
            if (isset($kev[$id])) $exploited[] = $id;
            if ($score >= 7) $top[$id] = $score;
        }
        arsort($top); $report[$label] = ['total' => count($j['vulnerabilities'] ?? []), 'critical' => $crit, 'high' => $high, 'exploited' => $exploited, 'top' => array_slice($top, 0, 5, true)];
        $k = 'cve:' . preg_replace('~\W+~', '-', strtolower($label)); $keepKeys[] = $k;
        if ($exploited) guard_finding($k, 'critical', "$label has actively exploited vulnerabilities", 'CISA lists these as exploited in the wild: ' . implode(', ', array_slice($exploited, 0, 8)) . '. Many hosts patch without changing the version number, so ask your host to confirm, and update PHP/Apache to the latest release.', 'cve');
        elseif ($crit + $high > 0) guard_finding($k, $crit ? 'high' : 'medium', "$label: $crit critical and $high high CVEs on record", 'Highest: ' . implode(', ', array_map(fn($i, $s) => "$i ($s)", array_keys($top), $top)) . '. A newer patch release closes most of these; shared hosts often backport fixes, so confirm with your host.', 'cve');
        else guard_resolve($k);
        if ($label !== array_key_last($targets)) sleep(7);   // stay inside NVD's public rate limit
    }
    guard_set('cve_report', json_encode(['at' => time(), 'items' => $report]));
}

/* ------------------------------------------------------------------ backups and housekeeping */
function guard_backup(): void {
    if (!function_exists('db') || !defined('DB_PATH')) return;
    if (time() - (int)guard_get('last_backup', '0') < 21000) return;   // every ~6h
    $dir = dirname(DB_PATH) . '/backups'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $f = $dir . '/empre-' . date('Ymd-Hi') . '.sqlite';
    try { db()->exec("VACUUM INTO " . db()->quote($f)); @chmod($f, 0640); guard_set('last_backup', (string)time()); guard_set('last_backup_file', basename($f)); guard_resolve('bak:failed'); }
    catch (Throwable $e) { guard_finding('bak:failed', 'medium', 'Database backup failed', mb_substr($e->getMessage(), 0, 200), 'config'); return; }
    $all = glob($dir . '/empre-*.sqlite') ?: []; sort($all); foreach (array_slice($all, 0, max(0, count($all) - 28)) as $old) @unlink($old);
    if (time() - (int)guard_get('last_integrity', '0') > 86000) {
        guard_set('last_integrity', (string)time());
        try { $ok = (string)db()->query('PRAGMA integrity_check')->fetchColumn(); if ($ok !== 'ok') guard_finding('db:corrupt', 'critical', 'Database integrity check failed', mb_substr($ok, 0, 300) . '. Restore the latest file in data/backups.', 'config'); else guard_resolve('db:corrupt'); } catch (Throwable $e) {}
    }
}
function guard_housekeeping(): void {
    $g = guard_db(); $now = time();
    $g->exec("DELETE FROM events WHERE ts<" . ($now - 30 * 86400)); $g->exec("DELETE FROM rate WHERE b<" . intdiv($now - 3600, 60));
    $g->exec("DELETE FROM bans WHERE until<" . ($now - 7 * 86400) . " AND level=0"); $g->exec("DELETE FROM allow WHERE until>0 AND until<$now");
    $g->exec("DELETE FROM findings WHERE status='resolved' AND last_ts<" . ($now - 30 * 86400));
    $q = (defined('DB_PATH') ? dirname(DB_PATH) : guard_root() . '/data') . '/quarantine'; foreach (glob($q . '/*.quarantined') ?: [] as $f) if ($now - (int)@filemtime($f) > 90 * 86400) @unlink($f);
}

/* ------------------------------------------------------------------ the 5-minute job */
function guard_run(string $via = 'cron', bool $slow = true): array {
    $t0 = microtime(true); $out = ['via' => $via, 'steps' => []];
    $step = function (string $name, callable $fn) use (&$out) { try { $r = $fn(); $out['steps'][$name] = $r ?? 'ok'; } catch (Throwable $e) { $out['steps'][$name] = 'ERROR ' . $e->getMessage(); try { guard_finding('guard:err:' . $name, 'medium', "Guard step failed: $name", mb_substr($e->getMessage(), 0, 250), 'guard'); } catch (Throwable $x) {} } };
    $step('integrity', fn() => guard_integrity());
    $step('accounts', fn() => guard_admins());
    $step('audit', fn() => guard_audit());
    if ($slow) $step('intel', fn() => guard_intel());
    if ($slow) $step('backup', fn() => guard_backup());
    $step('housekeeping', fn() => guard_housekeeping());
    $step('alerts', fn() => guard_alerts());
    guard_set('last_run', (string)time()); guard_set('last_run_via', $via); guard_set('last_run_ms', (string)round((microtime(true) - $t0) * 1000));
    guard_set('runs', (string)((int)guard_get('runs', '0') + 1));
    return $out;
}
function guard_health(): array {
    $last = (int)guard_get('last_run', '0'); $age = $last ? time() - $last : null;
    $open = guard_db()->query("SELECT severity,COUNT(*) n FROM findings WHERE status='open' GROUP BY severity")->fetchAll(PDO::FETCH_KEY_PAIR);
    $level = ($open['critical'] ?? 0) ? 'critical' : (($open['high'] ?? 0) ? 'high' : (($open['medium'] ?? 0) ? 'medium' : 'ok'));
    if ($age === null || $age > 900) $level = $level === 'ok' ? 'stale' : $level;
    return ['last' => $last, 'age' => $age, 'open' => $open, 'level' => $level];
}
