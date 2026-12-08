<?php
/**
 * Tiny dependency-free mailer: SMTP (STARTTLS / SSL + AUTH LOGIN), PHP mail(), or a log file.
 * Usage: send_mail('a@b.com', 'Subject', '<p>html</p>', 'plain text');  // returns bool
 */

declare(strict_types=1);

function mail_config(): array
{
    $cfg = require __DIR__ . '/config.php';
    return $cfg['mail'] ?? ['driver' => 'log'];
}

function send_mail(string $to, string $subject, string $html, string $text): bool
{
    $m = mail_config();
    $driver = $m['driver'] ?? 'log';

    $fromEmail = (string)($m['from_email'] ?? 'no-reply@localhost');
    $fromName  = (string)($m['from_name'] ?? '');

    if ($driver === 'log') {
        $entry = "==== " . date('Y-m-d H:i:s') . " ====\nTo: $to\nSubject: $subject\n\n$text\n\n";
        return @file_put_contents(__DIR__ . '/mail-outbox.log', $entry, FILE_APPEND | LOCK_EX) !== false;
    }

    $message = build_mime($to, $subject, $html, $text, $fromEmail, $fromName);

    if ($driver === 'mail') {
        // mail() adds the To/Subject headers itself, so strip them from our header block.
        [$headers, $body] = explode("\r\n\r\n", $message, 2);
        $headers = preg_replace('/^(To|Subject): .*\r\n/mi', '', $headers . "\r\n");
        return @mail($to, mime_header($subject), $body, rtrim($headers));
    }

    return smtp_send($m, $to, $fromEmail, $message);
}

function mime_header(string $s): string
{
    return preg_match('/^[\x20-\x7E]*$/', $s) ? $s : '=?UTF-8?B?' . base64_encode($s) . '?=';
}

function build_mime(string $to, string $subject, string $html, string $text, string $fromEmail, string $fromName): string
{
    $boundary = 'b' . bin2hex(random_bytes(12));
    $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
    $from = $fromName !== '' ? mime_header($fromName) . " <$fromEmail>" : $fromEmail;

    $h  = "Date: " . date('r') . "\r\n";
    $h .= "From: $from\r\n";
    $h .= "To: $to\r\n";
    $h .= "Subject: " . mime_header($subject) . "\r\n";
    $h .= "Message-ID: <" . bin2hex(random_bytes(10)) . "@$domain>\r\n";
    $h .= "MIME-Version: 1.0\r\n";
    $h .= "Content-Type: multipart/alternative; boundary=\"$boundary\"\r\n";

    $body  = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($text)) . "\r\n";
    $body .= "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($html)) . "\r\n";
    $body .= "--$boundary--\r\n";

    return $h . "\r\n" . $body;
}

/** Read one (possibly multi-line) SMTP reply; returns [code, fullText]. */
function smtp_read($fp): array
{
    $text = '';
    while (($line = fgets($fp, 515)) !== false) {
        $text .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') {
            break;
        }
    }
    return [(int)substr($text, 0, 3), $text];
}

function smtp_cmd($fp, string $cmd, array $okCodes): bool
{
    fwrite($fp, $cmd . "\r\n");
    [$code, $text] = smtp_read($fp);
    if (!in_array($code, $okCodes, true)) {
        $safe = preg_match('/^(EHLO|STARTTLS|MAIL FROM|RCPT TO|DATA|QUIT|AUTH LOGIN$)/', $cmd) ? $cmd : '[credentials]';
        error_log('SMTP unexpected reply to "' . $safe . '": ' . trim($text));
        return false;
    }
    return true;
}

function smtp_send(array $m, string $to, string $fromEmail, string $message): bool
{
    $host = (string)($m['host'] ?? '');
    $port = (int)($m['port'] ?? 587);
    $enc  = (string)($m['encryption'] ?? 'tls');
    if ($host === '') {
        error_log('SMTP host is not configured in api/config.php');
        return false;
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$fp) {
        error_log("SMTP connect failed: $errstr ($errno)");
        return false;
    }
    stream_set_timeout($fp, 15);

    try {
        [$code] = smtp_read($fp);
        if ($code !== 220) { return false; }

        $ehlo = $_SERVER['SERVER_NAME'] ?? 'localhost';
        if (!smtp_cmd($fp, "EHLO $ehlo", [250])) { return false; }

        if ($enc === 'tls') {
            if (!smtp_cmd($fp, 'STARTTLS', [220])) { return false; }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                error_log('SMTP STARTTLS handshake failed');
                return false;
            }
            if (!smtp_cmd($fp, "EHLO $ehlo", [250])) { return false; }
        }

        if (($m['username'] ?? '') !== '') {
            if (!smtp_cmd($fp, 'AUTH LOGIN', [334])) { return false; }
            if (!smtp_cmd($fp, base64_encode((string)$m['username']), [334])) { return false; }
            if (!smtp_cmd($fp, base64_encode((string)($m['password'] ?? '')), [235])) { return false; }
        }

        if (!smtp_cmd($fp, "MAIL FROM:<$fromEmail>", [250])) { return false; }
        if (!smtp_cmd($fp, "RCPT TO:<$to>", [250, 251])) { return false; }
        if (!smtp_cmd($fp, 'DATA', [354])) { return false; }

        // Dot-stuff lines that start with "." and normalise line endings.
        $message = preg_replace('/(?<!\r)\n/', "\r\n", $message);
        $message = preg_replace('/^\./m', '..', $message);
        fwrite($fp, $message . "\r\n.\r\n");
        [$code, $text] = smtp_read($fp);
        if ($code !== 250) {
            error_log('SMTP message rejected: ' . trim($text));
            return false;
        }
        smtp_cmd($fp, 'QUIT', [221]);
        return true;
    } finally {
        fclose($fp);
    }
}

/** Branded email body for a 6-digit code. Returns [html, text]. */
function code_email(string $heading, string $intro, string $code, int $minutes): array
{
    $shop = 'Master Bait\'s Tackle';
    $h = htmlspecialchars($heading, ENT_QUOTES);
    $i = htmlspecialchars($intro, ENT_QUOTES);
    $html = '<!DOCTYPE html><html><body style="margin:0;background:#F4F6F3;font-family:Arial,Helvetica,sans-serif;color:#12211F;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px;">'
        . '<table role="presentation" width="480" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:12px;overflow:hidden;">'
        . '<tr><td style="background:#1B4B4A;color:#ffffff;padding:20px 28px;font-size:18px;font-weight:bold;">' . $shop . '</td></tr>'
        . '<tr><td style="padding:28px;">'
        . '<h2 style="margin:0 0 12px;font-size:20px;">' . $h . '</h2>'
        . '<p style="margin:0 0 20px;line-height:1.6;font-size:14px;color:#5B6B66;">' . $i . '</p>'
        . '<div style="text-align:center;margin:24px 0;"><span style="display:inline-block;background:#F4F6F3;border:1px solid #D8DED9;border-radius:10px;padding:14px 28px;font-size:32px;letter-spacing:8px;font-weight:bold;color:#1B4B4A;">' . $code . '</span></div>'
        . '<p style="margin:0;line-height:1.6;font-size:13px;color:#5B6B66;">This code expires in ' . $minutes . ' minutes. If you didn\'t request it, you can safely ignore this email.</p>'
        . '</td></tr></table></td></tr></table></body></html>';
    $text = "$shop\n\n$heading\n\n$intro\n\nYour code: $code\n\nThis code expires in $minutes minutes. If you didn't request it, you can ignore this email.\n";
    return [$html, $text];
}
