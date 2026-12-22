<?php
/**
 * Sending email. If SMTP is set up (Admin > Email settings) mail goes through that mailbox, which is far more reliable than PHP mail().
 * Without SMTP settings it falls back to PHP mail(). The reason for any failure is kept in $GLOBALS['mail_error'] and shown in the Email log.
 */
function smtp_conf(): array {
    return ['host' => trim(setting('smtp_host')), 'port' => (int)(setting('smtp_port') ?: 587), 'secure' => setting('smtp_secure') ?: 'tls',
            'user' => trim(setting('smtp_user')), 'pass' => setting('smtp_pass'), 'from' => trim(setting('smtp_from')) ?: FROM_EMAIL];
}
function smtp_on(): bool { return !resend_on() && smtp_conf()['host'] !== ''; }
function resend_on(): bool { return trim(setting('resend_key')) !== ''; }
/** Which route mail takes: 'resend' (HTTPS API, works even where hosts block SMTP ports), 'smtp' or 'phpmail'. */
function mail_route(): string { return resend_on() ? 'resend' : (smtp_on() ? 'smtp' : 'phpmail'); }
/** Address the mail is sent from (must be on the verified domain for Resend, or be the mailbox for SMTP). */
function mail_from_addr(): string { return resend_on() ? (trim(setting('resend_from')) ?: FROM_EMAIL) : (smtp_on() ? smtp_conf()['from'] : FROM_EMAIL); }

/** Call the Resend HTTPS API. Returns [httpCode, decodedJson|null, error]. */
function resend_call(string $method, string $path, ?array $payload = null): array {
    static $last = 0.0; $wait = 0.55 - (microtime(true) - $last); if ($wait > 0) usleep((int)($wait * 1e6));   // Resend allows about 2 requests a second
    $key = trim(setting('resend_key'));
    for ($try = 0; $try < 3; $try++) {
        $ch = curl_init((getenv('RESEND_API_BASE') ?: 'https://api.resend.com') . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json', 'User-Agent: empre-site/1.0']]);
        if ($payload !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE); $cerr = curl_error($ch); curl_close($ch);
        $last = microtime(true);
        if ($raw === false) return [0, null, "Could not reach api.resend.com ($cerr). Check that the hosting allows outgoing HTTPS."];
        if ($code === 429 && $try < 2) { usleep(1100000); continue; }
        $j = json_decode(substr((string)$raw, $hs), true);
        return [$code, is_array($j) ? $j : null, ''];
    }
    return [429, null, 'Resend is rate limiting us. Try again in a moment.'];
}
/** Plain-English reason for a failed Resend call. */
function resend_reason(int $code, ?array $j): string {
    $m = trim((string)($j['message'] ?? ''));
    if ($code === 401 || $code === 403) return 'Resend rejected the API key or the sender (' . ($m ?: "HTTP $code") . '). Check the key, and that the "send from" address is on a domain marked Verified in Resend.';
    if ($code === 422 || $code === 400) return 'Resend refused the message: ' . ($m ?: "HTTP $code");
    return 'Resend error' . ($m ? ': ' . $m : " (HTTP $code)");
}
/** Ask Resend what happened to an email. Returns its last event ('delivered', 'bounced', ...) or '' with the reason in mail_error. */
function resend_event(string $id): string {
    [$code, $j, $err] = resend_call('GET', '/emails/' . rawurlencode($id));
    if ($err) { $GLOBALS['mail_error'] = $err; return ''; }
    if ($code !== 200) { $GLOBALS['mail_error'] = ($code === 401 || $code === 403) ? 'This API key cannot read email status. Create a key with Full access in Resend.' : resend_reason($code, $j); return ''; }
    return (string)($j['last_event'] ?? '');
}

/** Send one email by the active route. $html may be null for plain text. Failure reason in $GLOBALS['mail_error'], Resend's id in $GLOBALS['mail_id']. */
function mail_send(string $to, string $subject, ?string $html, string $text, ?string $replyTo = null): bool {
    $GLOBALS['mail_error'] = ''; $GLOBALS['mail_id'] = '';
    if (getenv('EMPRE_TEST_MAIL') === '1') { $GLOBALS['mail_id'] = 'test-' . bin2hex(random_bytes(4)); return true; }   // automated tests only: never set on the live server
    if (resend_on()) {
        $p = ['from' => 'Empre Technologies <' . mail_from_addr() . '>', 'to' => [$to], 'subject' => line($subject), 'text' => $text];
        if ($html !== null) $p['html'] = $html;
        if ($replyTo) $p['reply_to'] = line($replyTo);
        [$code, $j, $err] = resend_call('POST', '/emails', $p);
        if ($err) { $GLOBALS['mail_error'] = $err; return false; }
        if ($code === 200 && !empty($j['id'])) { $GLOBALS['mail_id'] = (string)$j['id']; return true; }
        $GLOBALS['mail_error'] = resend_reason($code, $j); return false;
    }
    $h = ['From' => 'Empre Technologies <' . mail_from_addr() . '>', 'MIME-Version' => '1.0'];
    if ($replyTo) $h['Reply-To'] = line($replyTo);
    if ($html !== null) {
        $b = 'empre_' . bin2hex(random_bytes(8)); $h['Content-Type'] = 'multipart/alternative; boundary="' . $b . '"';
        $body = "--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
              . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b--";
    } else { $h['Content-Type'] = 'text/plain; charset=UTF-8'; $body = $text; }
    return mail_deliver($to, '=?UTF-8?B?' . base64_encode(line($subject)) . '?=', $body, $h);
}

/** Talk SMTP. Returns '' on success, otherwise a plain-English reason. */
function smtp_deliver(array $c, string $to, string $rawMessage): string {
    $errno = 0; $errstr = '';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);
    $remote = ($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'];
    $f = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$f) return "Could not connect to {$c['host']}:{$c['port']} ($errstr). Many shared hosts block outgoing SMTP ports. If so, use the Resend option instead, which uses the normal web port.";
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
