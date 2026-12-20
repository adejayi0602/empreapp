<?php
declare(strict_types=1);
/* =====================================================================
 * Shared helpers: site URLs, rate limiting, file uploads, CSV, icons and the branded HTML email.
 * Tables: throttle (rate-limit log), mail_log (every branded email the site sends).
 * Uploaded files live in data/uploads/ (blocked from the web by .htaccess and only ever served through PHP after a permission check).
 * ===================================================================== */

const UPLOAD_TYPES = [
    'pdf'  => ['application/pdf', "%PDF-"],
    'doc'  => ['application/msword', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', "PK\x03\x04"],
    'png'  => ['image/png', "\x89PNG"],
    'jpg'  => ['image/jpeg', "\xFF\xD8\xFF"],
    'jpeg' => ['image/jpeg', "\xFF\xD8\xFF"],
    // learning portal work files
    'csv'  => ['text/csv', ''],
    'txt'  => ['text/plain', ''],
    'xls'  => ['application/vnd.ms-excel', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', "PK\x03\x04"],
    'ppt'  => ['application/vnd.ms-powerpoint', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', "PK\x03\x04"],
    'zip'  => ['application/zip', "PK\x03\x04"],
];

function common_schema(PDO $pdo): void {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS throttle(k TEXT NOT NULL, ts INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS ix_throttle ON throttle(k, ts);
    CREATE TABLE IF NOT EXISTS mail_log(
        id INTEGER PRIMARY KEY, to_email TEXT, subject TEXT, template TEXT, status TEXT, body_html TEXT, body_text TEXT, sent_by TEXT, created_at TEXT);
    ");
    learn_add_cols($pdo, 'mail_log', ['error' => 'TEXT', 'provider_id' => 'TEXT', 'delivery' => 'TEXT', 'delivery_at' => 'TEXT']);
}

/* ------------------------------------------------------------------ site url / mail */
function site_url(string $path = ''): string {
    $path = clean_path($path) === './' ? '' : clean_path($path);
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$/', $host)) $host = trim(setting('company_web')) ?: 'localhost';
    $https = !empty($_SERVER['HTTPS']) || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    $dir = preg_replace('#/admin$#', '', $dir);
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/' . ltrim($path, '/');
}
/** Where replies to our emails go, and where support alerts are sent. */
function support_inbox(): string { $c = trim(function_exists('sch') ? sch('support_email') : ''); return filter_var($c, FILTER_VALIDATE_EMAIL) ? $c : NOTIFY_EMAIL; }

/* ------------------------------------------------------------------ rate limiting */
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? '0'); }
function throttled(string $key, int $max, int $windowSec): bool {
    db()->prepare("DELETE FROM throttle WHERE ts < ?")->execute([time() - 86400]);
    return (int)qv("SELECT COUNT(*) FROM throttle WHERE k=? AND ts>?", [$key, time() - $windowSec]) >= $max;
}
function throttle_hit(string $key): void { run("INSERT INTO throttle(k,ts) VALUES(?,?)", [$key, time()]); }

/* ------------------------------------------------------------------ uploads */
function upload_dir(): string {
    $d = dirname(DB_PATH) . '/uploads';
    if (!is_dir($d)) { @mkdir($d, 0750, true); }
    if (is_dir($d) && !is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    return $d;
}
function ini_bytes(string $k): int {
    $v = trim((string)ini_get($k)); if ($v === '') return 0;
    $n = (float)$v; $u = strtolower(substr($v, -1));
    return (int)($u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n)));
}
/** Largest file we accept: 5 MB, or the server's own limit if that is lower. */
function upload_limit(): int {
    $l = 5 * 1048576;
    foreach (['upload_max_filesize', 'post_max_size'] as $k) { $b = ini_bytes($k); if ($b > 0) $l = min($l, $b); }
    return $l;
}
function upload_limit_label(): string { return number_format(upload_limit() / 1048576, upload_limit() % 1048576 ? 1 : 0) . ' MB'; }
/** Validate and store one uploaded file. Returns [storedName|null, originalName|null, error|null]. */
function store_upload(?array $f, array $allowed): array {
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [null, null, 'nofile'];
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) return [null, null, 'The file is too large (maximum ' . upload_limit_label() . ').'];
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return [null, null, 'The file could not be uploaded. Please try again.'];
    if ($f['size'] > upload_limit()) return [null, null, 'The file is too large (maximum ' . upload_limit_label() . ').'];
    $orig = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', '', basename((string)$f['name']));
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true) || !isset(UPLOAD_TYPES[$ext])) return [null, null, 'Unsupported file type. Allowed: ' . strtoupper(implode(', ', array_unique($allowed))) . '.'];
    $h = (string)file_get_contents($f['tmp_name'], false, null, 0, 8);
    if (strncmp($h, UPLOAD_TYPES[$ext][1], strlen(UPLOAD_TYPES[$ext][1])) !== 0) return [null, null, 'That file does not look like a valid ' . strtoupper($ext) . ' document.'];
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], upload_dir() . '/' . $name)) return [null, null, 'The file could not be saved on the server.'];
    @chmod(upload_dir() . '/' . $name, 0640);
    return [$name, mb_substr($orig, 0, 120), null];
}
function delete_upload(?string $stored): void {
    if ($stored && preg_match('/^[a-f0-9]{32}\.[a-z]{3,4}$/', $stored)) @unlink(upload_dir() . '/' . $stored);
}
/** Stream a stored file to the browser as a download (callers must check permission first). */
function send_stored_file(string $stored, string $downloadName, bool $inline = false): never {
    $p = upload_dir() . '/' . $stored;
    if (!preg_match('/^[a-f0-9]{32}\.[a-z]{3,4}$/', $stored) || !is_file($p)) { http_response_code(404); exit('File not found.'); }
    $ext = strtolower(pathinfo($stored, PATHINFO_EXTENSION));
    header('Content-Type: ' . (UPLOAD_TYPES[$ext][0] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($p));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^A-Za-z0-9._ -]+/', '_', $downloadName) . '"');
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store');
    readfile($p); exit;
}

/* ------------------------------------------------------------------ CSV */
function csv_cell($v): string {
    $s = (string)$v;
    return ($s !== '' && strpos("=+-@\t\r", $s[0]) !== false) ? "'" . $s : $s;   // stop spreadsheet formula injection
}
function csv_download(string $filename, array $header, array $rows): never {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: private, no-store');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, $header);
    foreach ($rows as $r) fputcsv($o, array_map('csv_cell', $r));
    fclose($o); exit;
}

/* ------------------------------------------------------------------ branded email */
function mail_tone_colors(string $tone): array {
    return match ($tone) { 'good' => ['#E3F4E8', '#1E6B3A'], 'warn' => ['#FFE9D0', '#B85A00'], 'bad' => ['#F2E4E2', '#8A3A30'], default => ['#E3EEFB', '#1D5FA8'] };
}
/** Branded, table-based HTML email (works in Gmail, Outlook and phones). */
function brand_mail_html(string $headline, string $text, string $btnLabel, string $btnUrl, string $tone, string $pill, string $ref = '', string $why = 'You are receiving this because you have an account or application with Empre Technologies.'): string {
    [$pbg, $pfg] = mail_tone_colors($tone);
    $paras = '';
    foreach (preg_split('/\R{2,}/', trim($text)) as $p) $paras .= '<p style="margin:0 0 16px;font-size:15.5px;line-height:1.65;color:#4B4747">' . nl2br(e($p), false) . '</p>';
    $logo = e(site_url('assets/img/logo-full.png'));
    $btn = $btnLabel !== '' ? '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:26px 0 8px"><tr><td style="background:#F77F00;border-radius:10px"><a href="' . e($btnUrl) . '" style="display:inline-block;padding:14px 28px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none">' . e($btnLabel) . ' &rarr;</a></td></tr></table>' : '';
    $refRow = $ref !== '' ? '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:22px"><tr><td style="background:#FFF6EC;border-radius:10px;padding:12px 16px;font-size:13px;color:#7a7473">Reference: <b style="color:#1A1717">' . e($ref) . '</b></td></tr></table>' : '';
    return '<!doctype html><html><body style="margin:0;padding:0;background:#F6F3F0"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F6F3F0"><tr><td align="center" style="padding:28px 12px">'
        . '<table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden;font-family:Arial,Helvetica,sans-serif">'
        . '<tr><td style="height:6px;background:#F77F00;font-size:0;line-height:0">&nbsp;</td></tr>'
        . '<tr><td style="padding:26px 34px 6px"><img src="' . $logo . '" alt="Empre Technologies" height="46" style="height:46px;display:block;border:0"></td></tr>'
        . '<tr><td style="padding:14px 34px 4px"><span style="display:inline-block;background:' . $pbg . ';color:' . $pfg . ';font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;padding:5px 12px;border-radius:999px">' . e($pill) . '</span>'
        . '<h1 style="margin:14px 0 14px;font-size:26px;line-height:1.25;color:#1A1717">' . e($headline) . '</h1></td></tr>'
        . '<tr><td style="padding:0 34px 30px">' . $paras . $btn . $refRow . '</td></tr>'
        . '<tr><td style="background:#373434;padding:20px 34px;font-size:12.5px;line-height:1.6;color:#cfc9c4"><b style="color:#ffffff">Empre Technologies Limited</b><br>Technology that empowers businesses to grow.<br>'
        . '<a href="' . e(site_url('')) . '" style="color:#F77F00;text-decoration:none">empretechnologies.com.ng</a> &nbsp;·&nbsp; ' . e(support_inbox()) . '</td></tr>'
        . '</table><p style="font-family:Arial,sans-serif;font-size:11.5px;color:#9a9391;margin:14px 0 0">' . e($why) . '</p></td></tr></table></body></html>';
}
function brand_send_html(string $to, string $subject, string $html, string $text): bool { return mail_send($to, $subject, $html, $text, support_inbox()); }
function log_mail(string $to, string $subject, string $tpl, string $status, string $html, string $text): int {
    return run("INSERT INTO mail_log(to_email,subject,template,status,body_html,body_text,sent_by,created_at,error,provider_id) VALUES(?,?,?,?,?,?,?,?,?,?)",
        [$to, $subject, $tpl, $status, $html, $text, $_SESSION['admin']['name'] ?? 'System', now(), $status === 'failed' ? (string)($GLOBALS['mail_error'] ?? '') : null, ($GLOBALS['mail_id'] ?? '') ?: null]);
}

/** Inline icon from the site sprite (head.php). */
function svg_icon(string $n): string { return '<svg class="ic" aria-hidden="true" viewBox="0 0 24 24"><use href="#i-' . e($n) . '"/></svg>'; }
/** "2 days ago" / date */
function ago(string $ts): string {
    $d = time() - strtotime($ts);
    if ($d < 3600) return max(1, (int)($d / 60)) . ' min ago';
    if ($d < 86400) return (int)($d / 3600) . ' h ago';
    if ($d < 86400 * 8) return (int)($d / 86400) . ' day' . ((int)($d / 86400) === 1 ? '' : 's') . ' ago';
    return dt($ts);
}

/* ---------- clean web addresses: no ".php" in any link the visitor sees ---------- */
/** Turn 'training.php?x=1' into 'training?x=1' and 'index.php' into './'. Links to other sites, mailto:, tel: and files are left alone. */
function clean_path(string $v): string {
    if ($v === '') return $v;
    if (preg_match('~^(?:[a-z][a-z0-9+.-]*:)?//([^/?#]*)~i', $v, $m)) {   // absolute link: only touch our own host
        $own = (string)($_SERVER['HTTP_HOST'] ?? '');
        if ($own === '' || strcasecmp($m[1], $own) !== 0) return $v;
    } elseif (preg_match('~^[a-z][a-z0-9+.-]*:~i', $v)) return $v;     // mailto:, tel:, javascript: ...
    $cut = strcspn($v, '?#'); $path = substr($v, 0, $cut); $rest = substr($v, $cut);
    if ($path === '') return $v;                                         // '?page=2' or '#top': stays on the current page
    $path = preg_replace('~(^|/)index\.php$~', '$1', $path);
    if ($path === '') $path = './';
    $path = preg_replace('~\.php$~', '', $path);
    return $path . $rest;
}
/** Output filter for HTML pages: cleans every href/action so new pages never need to think about it. */
function clean_html(string $html): string {
    foreach (headers_list() as $h) if (stripos($h, 'content-type:') === 0 && stripos($h, 'text/html') === false) return $html;   // JSON, CSV, PDF, images ...
    if (strpos($html, '.php') === false) return $html;
    return preg_replace_callback('~(<[^>]*?\b(?:href|action|formaction)\s*=\s*)(["\'])(.*?)\2~is', fn($m) => $m[1] . $m[2] . clean_path($m[3]) . $m[2], $html) ?? $html;
}
