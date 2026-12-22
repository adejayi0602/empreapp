<?php
/**
 * Identity gate: one real person, one registration.
 * Used for scholarship applicants and for partners (each checked against its own kind).
 *
 * Signals (stored only as salted one-way hashes, never as readable copies):
 *   e  e-mail, normalised (Gmail dots and +tags removed)            weight 100
 *   p  phone, last 10 digits                                         weight  60
 *   i  government ID number (optional, partners)                     weight 100
 *   n  two or more shared name words, in any order                   weight  50
 *   d  the browser/device that registered before (long-lived cookie) weight  40
 *   a  the same internet address within the last 14 days             weight  15
 * Total >= 90  -> block.   40..89 -> allow but flag for staff.   Below 40 -> clear.
 * A phone number alone (60) only flags, because parents share phones; phone + name, or name + device, blocks.
 * A shared café computer or family phone alone only flags; it blocks only when combined with a name match.
 */

const IDENTITY_BLOCK = 90;
const IDENTITY_FLAG  = 40;
const IDENTITY_W = ['e' => 100, 'p' => 60, 'i' => 100, 'n' => 50, 'd' => 40, 'a' => 15];

function identity_schema(PDO $pdo): void {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS identity_keys(id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL, ref_id INTEGER NOT NULL, ktype TEXT NOT NULL, khash TEXT NOT NULL, created_at TEXT);
    CREATE INDEX IF NOT EXISTS ix_idk ON identity_keys(kind, ktype, khash);
    CREATE INDEX IF NOT EXISTS ix_idk_ref ON identity_keys(kind, ref_id);
    CREATE TABLE IF NOT EXISTS identity_log(id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT, verdict TEXT, score INTEGER, matched_ref INTEGER, signals TEXT, name TEXT, email TEXT, ip TEXT, created_at TEXT, ref_id INTEGER);
    ");
}
function identity_pepper(): string {
    static $p = null; if ($p !== null) return $p;
    $f = dirname(DB_PATH) . '/identity.key';
    if (is_file($f)) { $p = trim((string)@file_get_contents($f)); if ($p !== '') return $p; }
    $p = bin2hex(random_bytes(32)); @file_put_contents($f, $p); @chmod($f, 0600);
    return $p;
}
function identity_hash(string $type, string $v): string { return hash_hmac('sha256', $type . '|' . $v, identity_pepper()); }

function identity_norm_email(string $e): string {
    $e = strtolower(trim($e)); if (!str_contains($e, '@')) return $e;
    [$l, $d] = explode('@', $e, 2); $l = preg_replace('/\+.*$/', '', $l);
    if ($d === 'googlemail.com') $d = 'gmail.com';
    if ($d === 'gmail.com') $l = str_replace('.', '', $l);
    return $l . '@' . $d;
}
function identity_norm_phone(string $p): string { $d = preg_replace('/\D+/', '', $p); return strlen($d) >= 7 ? substr($d, -10) : ''; }
function identity_name_tokens(string $n): array {
    $n = mb_strtolower(trim($n)); $n = (function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $n) : $n) ?: $n; $n = preg_replace('/[^a-z ]+/', ' ', $n);
    $skip = ['mr', 'mrs', 'ms', 'miss', 'dr', 'prof', 'engr', 'chief', 'pastor', 'rev', 'alhaji', 'alhaja', 'hon', 'sir', 'madam', 'ltd', 'limited', 'plc', 'the', 'and', 'of', 'foundation', 'fellowship', 'initiative'];
    $t = array_values(array_unique(array_filter(preg_split('/\s+/', $n), fn($w) => strlen($w) >= 3 && !in_array($w, $skip, true)))); sort($t); return $t;
}
function identity_id_norm(string $v): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $v)); }

function identity_device(): string {
    $c = (string)($_COOKIE['emp_dv'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $c)) {
        $c = bin2hex(random_bytes(16));
        if (PHP_SAPI !== 'cli' && !headers_sent()) setcookie('emp_dv', $c, ['expires' => time() + 63072000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        $_COOKIE['emp_dv'] = $c;
    }
    return $c;
}
/** All signal hashes for one person. $d: name, email, phone, id (optional). */
function identity_signals(array $d, bool $withContext = true): array {
    $s = [];
    if (!empty($d['email'])) $s[] = ['e', identity_hash('e', identity_norm_email($d['email']))];
    if (($p = identity_norm_phone((string)($d['phone'] ?? ''))) !== '') $s[] = ['p', identity_hash('p', $p)];
    if (!empty($d['id']) && strlen(identity_id_norm($d['id'])) >= 6) $s[] = ['i', identity_hash('i', identity_id_norm($d['id']))];
    $t = identity_name_tokens((string)($d['name'] ?? ''));
    for ($i = 0; $i < count($t); $i++) for ($j = $i + 1; $j < count($t); $j++) $s[] = ['n', identity_hash('n', $t[$i] . ' ' . $t[$j])];
    if ($withContext) { $s[] = ['d', identity_hash('d', identity_device())]; $s[] = ['a', identity_hash('a', client_ip())]; }
    return $s;
}
/** Check a would-be registration against everyone already registered of the same kind. */
function identity_check(string $kind, array $d, int $exceptRef = 0): array {
    $hits = [];   // ref_id => [types => true]
    foreach (identity_signals($d) as [$t, $h]) {
        $rows = q("SELECT DISTINCT ref_id FROM identity_keys WHERE kind=? AND ktype=? AND khash=? AND ref_id<>? AND (?<>'a' OR created_at>?)", [$kind, $t, $h, $exceptRef, $t, date('Y-m-d H:i:s', time() - 14 * 86400)]);
        foreach ($rows as $r) $hits[(int)$r['ref_id']][$t] = true;
    }
    $best = ['score' => 0, 'ref' => 0, 'signals' => []];
    foreach ($hits as $ref => $types) {
        $sc = 0; foreach ($types as $t => $_) $sc += IDENTITY_W[$t];
        if ($sc > $best['score']) $best = ['score' => $sc, 'ref' => $ref, 'signals' => array_keys($types)];
    }
    $v = $best['score'] >= IDENTITY_BLOCK ? 'block' : ($best['score'] >= IDENTITY_FLAG ? 'review' : 'clear');
    $log = (int)run("INSERT INTO identity_log(kind,verdict,score,matched_ref,signals,name,email,ip,created_at) VALUES(?,?,?,?,?,?,?,?,?)", [$kind, $v, $best['score'], $best['ref'] ?: null, implode('', $best['signals']), mb_substr((string)($d['name'] ?? ''), 0, 120), mb_substr((string)($d['email'] ?? ''), 0, 150), client_ip(), now()]);
    return ['verdict' => $v, 'score' => $best['score'], 'ref' => $best['ref'], 'signals' => $best['signals'], 'log' => $log];
}
/** Remember a person once their registration exists. */
function identity_record(string $kind, int $refId, array $d, int $logId = 0): void {
    $st = db()->prepare("INSERT INTO identity_keys(kind,ref_id,ktype,khash,created_at) VALUES(?,?,?,?,?)");
    $seen = [];
    foreach (identity_signals($d) as [$t, $h]) { if (isset($seen[$t . $h])) continue; $seen[$t . $h] = 1; $st->execute([$kind, $refId, $t, $h, now()]); }
    if ($logId) run("UPDATE identity_log SET ref_id=? WHERE id=?", [$refId, $logId]);
}
/** One-time backfill so people who applied before the gate existed are covered too. */
function identity_backfill(PDO $pdo): void {
    if ($pdo->query("SELECT 1 FROM settings WHERE k='identity_backfilled'")->fetch()) return;
    $pdo->exec("INSERT OR REPLACE INTO settings(k,v) VALUES('identity_backfilled','1')");
    try {
        $st = $pdo->prepare("INSERT INTO identity_keys(kind,ref_id,ktype,khash,created_at) VALUES('scholar',?,?,?,?)");
        foreach ($pdo->query("SELECT id,name,email,phone,applied_at FROM sch_applicants")->fetchAll() as $a)
            foreach (identity_signals(['name' => $a['name'], 'email' => $a['email'], 'phone' => $a['phone']], false) as [$t, $h]) $st->execute([(int)$a['id'], $t, $h, $a['applied_at'] ?: now()]);
    } catch (Throwable $e) { error_log('identity backfill: ' . $e->getMessage()); }
}
function identity_signal_text(array $sig): string {
    $m = ['e' => 'same e-mail (ignoring dots/+tags)', 'p' => 'same phone number', 'i' => 'same ID number', 'n' => 'same name', 'd' => 'same device', 'a' => 'same internet address'];
    return implode(', ', array_map(fn($x) => $m[$x] ?? $x, $sig));
}
