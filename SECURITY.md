# Security assessment and Security Guard (22 Dec 2026)

## Scope
Static review of the full PHP codebase (auth, sessions, CSRF, SQL, output encoding, uploads, file serving, headers, secrets, deploy)
plus automated attack simulation against a test copy. The live site was only checked passively (page content); response headers and
hidden paths cannot be read from outside the host, so the guard re-tests those from the server itself every hour (Admin > System > Security).

## What was already good
Prepared statements everywhere; CSRF tokens on every POST form; output escaped with `e()`; uploads checked by extension *and* magic bytes,
renamed to random names, stored in a web-blocked folder and served only after an ownership check; `data/` and `lib/` blocked; passwords hashed
with `password_hash`; TOTP MFA; session id regenerated at login; password-reset and student-login throttling.

## Findings and fixes
| # | Finding | Risk | Fix |
|---|---------|------|-----|
| 1 | Admin login attempt counter lived in the *session*: deleting the cookie reset it, so passwords could be guessed without limit | High | Throttled by IP and by e-mail in the database, plus automatic IP ban |
| 2 | No Content-Security-Policy, HSTS, Permissions-Policy, COOP/CORP | Medium | Sent on every response (CSP can be switched to report-only in Security settings) |
| 3 | No session idle or absolute timeout; no strict session mode | Medium | 2 h idle / 12 h absolute; strict mode, 48-char ids, HttpOnly, SameSite, Secure |
| 4 | `config.php`, `README`, `*.py`, `*.yml`, `*.sqlite`, dot-files not explicitly denied by Apache | Medium | FilesMatch deny rules + `cron/` and `.git` blocked |
| 5 | No script-execution lock on `assets/img` | Medium | `assets/img/.htaccess` denies php/cgi; guard quarantines any script found there |
| 6 | No scanner/probe/injection filtering, no rate limiting | Medium | Web-application firewall, rate limits, auto-ban (below) |
| 7 | No tamper detection, no malware scan, no backups of the database | High | File-integrity monitor, signature scan, auto-quarantine, 6-hourly verified SQLite backups (28 kept) |
| 8 | No way to learn about PHP end-of-life or CVEs | Medium | Daily PHP/SQLite/Apache CVE lookup (NVD) cross-checked with CISA Known-Exploited list; PHP 8.2 support ends 31 Dec 2026 |

## Security Guard (lib/guard.php, cron/guard.php, admin/security.php)
Every request: ban list, threat-list (Spamhaus DROP), rate limit (240 GET / 40 POST per minute), firewall (SQL injection, XSS, traversal, file inclusion,
command injection, header injection, template injection, 40+ scanner tools, 60+ probe paths). Repeat offenders are banned 1 h, 24 h, 7 d, 30 d.
Every 5 minutes: integrity scan (new / changed / deleted code, scripts in data folders quarantined immediately), malware signatures, staff-account
change detection, configuration and exposure self-tests, TLS expiry, backups, alert e-mails for critical and high findings.
Runs from cPanel cron; also self-triggers from site traffic if cron is not set up.

### cPanel setup (once)
Cron Jobs > Once Per Five Minutes:  `php /home/qrtbhscacw/empretechnologies.com.ng/cron/guard.php >/dev/null 2>&1`
Deploys run `cron/guard.php --rebaseline` automatically (see `.cpanel.yml`) so new code is approved as the trusted baseline.

### Limits (be aware)
It is a rule-based guard inside the application. It does not replace host-level protection (Cloudflare or the host's WAF against large
DDoS floods, OS patching, server malware scanner). It cannot patch PHP/Apache itself: it detects and tells you. Enable MFA on every staff account,
cPanel, GitHub and the domain registrar.
