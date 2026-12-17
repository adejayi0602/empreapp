<?php
/**
 * Sending email. If SMTP is set up (Admin > Email settings) mail goes through that mailbox, which is far more reliable than PHP mail().
 * Without SMTP settings it falls back to PHP mail(). The reason for any failure is kept in $GLOBALS['mail_error'] and shown in the Email log.
 */
function smtp_conf(): array {
    return ['host' => trim(setting('smtp_host')), 'port' => (int)(setting('smtp_port') ?: 587), 'secure' => setting('smtp_secure') ?: 'tls',
            'user' => trim(setting('smtp_user')), 'pass' => setting('smtp_pass'), 'from' => trim(setting('smtp_from')) ?: FROM_EMAIL];
}
function smtp_on(): bool { return smtp_conf()['host'] !== ''; }
/** Address the mail is sent from (the SMTP mailbox when SMTP is on, because most hosts reject any other sender). */
function mail_from_addr(): string { return smtp_on() ? smtp_conf()['from'] : FROM_EMAIL; }

/** Talk SMTP. Returns '' on success, otherwise a plain-English reason. */
function smtp_deliver(array $c, string $to, string $rawMessage): string {
    $errno = 0; $errstr = '';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);
    $remote = ($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'];
    $f = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$f) return "Could not connect to {$c['host']}:{$c['port']} ($errstr). Check the host and port, and that the hosting allows outgoing SMTP.";
    stream_set_timeout($f, 20);
    $log = '';
    $read = function () use ($f, &$log) { $r = ''; while (($l = fgets($f, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] !== '-') break; } $log .= $r; return $r; };
    $cmd = function (string $s, array $ok) use ($f, $read, &$log): string {
        fwrite($f, $s . "\r\n"); $r = $read(); $code = (int)substr($r, 0, 3);
        return in_array($code, $ok, true) ? '' : trim($r);
    };
    $fail = function (string $why) use ($f) { @fwrite($f, "QUIT\r\n"); @fclose($f); return $why; };
    $r = $read(); if ((int)substr($r, 0, 3) !== 220) return $fail('The mail server did not greet us: ' . trim($r));
    $host = rtrim((string)parse_url(site_url(''), PHP_URL_HOST), '.') ?: 'localhost';
    if ($e = $cmd("EHLO $host", [250])) return $fail("EHLO refused: $e");
    if ($c['secure'] === 'tls') {
        if ($e = $cmd('STARTTLS', [220])) return $fail("The server does not offer encryption (STARTTLS): $e");
        if (!@stream_socket_enable_crypto($f, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return $fail('Could not start an encrypted connection. Try port 465 with "SSL", or check the certificate for the host name.');
        if ($e = $cmd("EHLO $host", [250])) return $fail("EHLO refused after TLS: $e");
    }
    if ($c['user'] !== '') {
        if ($e = $cmd('AUTH LOGIN', [334])) return $fail("The server does not accept sign-in: $e");
        if ($e = $cmd(base64_encode($c['user']), [334])) return $fail("Username rejected: $e");
        if ($e = $cmd(base64_encode($c['pass']), [235])) return $fail('Sign-in failed. The username or password is wrong: ' . $e);
    }
    if ($e = $cmd('MAIL FROM:<' . $c['from'] . '>', [250])) return $fail("Sender address refused ({$c['from']}): $e");
    if ($e = $cmd("RCPT TO:<$to>", [250, 251])) return $fail("Recipient refused: $e");
    if ($e = $cmd('DATA', [354])) return $fail("The server will not take the message: $e");
    $body = preg_replace('/(?m)^\./', '..', str_replace(["\r\n", "\r"], "\n", $rawMessage)); $body = str_replace("\n", "\r\n", $body);
    fwrite($f, $body . "\r\n.\r\n"); $r = $read();
    if ((int)substr($r, 0, 3) !== 250) return $fail('The server rejected the message: ' . trim($r));
    @fwrite($f, "QUIT\r\n"); @fclose($f);
    return '';
}

/** Send one message. $headers is an array of name => value, $subject is already encoded. Returns success; reason in $GLOBALS['mail_error']. */
function mail_deliver(string $to, string $subject, string $body, array $headers): bool {
    $GLOBALS['mail_error'] = '';
    if (smtp_on()) {
        $c = smtp_conf(); $domain = rtrim((string)parse_url(site_url(''), PHP_URL_HOST), '.') ?: 'localhost';
        $headers['From'] = ($headers['From-Name'] ?? 'Empre Technologies') . ' <' . $c['from'] . '>'; unset($headers['From-Name']);
        $h = 'Date: ' . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(10)) . "@$domain>\r\nTo: $to\r\nSubject: $subject\r\n";
        foreach ($headers as $k => $v) $h .= "$k: $v\r\n";
        $err = smtp_deliver($c, $to, rtrim($h) . "\r\n\r\n" . $body);
        $GLOBALS['mail_error'] = $err; return $err === '';
    }
    unset($headers['From-Name']); $headers['From'] = preg_replace('/<[^>]*>/', '<' . FROM_EMAIL . '>', $headers['From'] ?? 'Empre Technologies <' . FROM_EMAIL . '>');
    // -f puts our own domain on the envelope sender; if the host refuses the flag, send without it
    $ok = @mail($to, $subject, $body, $headers, '-f' . FROM_EMAIL) || @mail($to, $subject, $body, $headers);
    if (!$ok) $GLOBALS['mail_error'] = 'PHP mail() is switched off or refused on this hosting. Set up SMTP in Admin > Email settings.';
    return $ok;
}
