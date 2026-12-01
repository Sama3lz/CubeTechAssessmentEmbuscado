<?php
/**
 * Tiny dependency-free mailer.
 *
 * MAIL_DRIVER=log   -> writes each email to storage/mail/ (default, good for local dev)
 * MAIL_DRIVER=smtp  -> sends through any SMTP server, e.g. Mailtrap's sandbox inbox
 *
 * Credentials come from .env only - never from source code.
 */
declare(strict_types=1);

function send_mail(string $to, string $subject, string $html, string $text): bool
{
    $driver = strtolower((string) env('MAIL_DRIVER', 'log'));
    $fromAddr = (string) env('MAIL_FROM_ADDRESS', 'tickets@cubetech.local');
    $fromName = (string) env('MAIL_FROM_NAME', APP_NAME);

    $boundary = 'b' . bin2hex(random_bytes(12));
    $headers = [
        'Date: ' . date('r'),
        'From: ' . mb_encode_mimeheader($fromName, 'UTF-8') . ' <' . $fromAddr . '>',
        'To: <' . $to . '>',
        'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8'),
        'MIME-Version: 1.0',
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@cubetech.local>',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];
    $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text))
        . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . "--$boundary--\r\n";
    $raw = implode("\r\n", $headers) . "\r\n\r\n" . $body;

    try {
        if ($driver === 'smtp') {
            smtp_deliver($fromAddr, $to, $raw);
            return true;
        }
        $dir = APP_ROOT . '/storage/mail';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml';
        file_put_contents($file, $raw);
        return true;
    } catch (Throwable $e) {
        log_error('mail to ' . $to . ' failed: ' . $e->getMessage());
        return false;
    }
}

function smtp_deliver(string $from, string $to, string $rawMessage): void
{
    $host = (string) env('MAIL_HOST', '');
    $port = (int) env('MAIL_PORT', '587');
    $enc = strtolower((string) env('MAIL_ENCRYPTION', 'tls')); // tls (STARTTLS) | ssl | none
    $user = (string) env('MAIL_USERNAME', '');
    $pass = (string) env('MAIL_PASSWORD', '');
    if ($host === '') {
        throw new RuntimeException('MAIL_HOST is not set.');
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$fp) {
        throw new RuntimeException("SMTP connect failed: $errstr ($errno)");
    }
    stream_set_timeout($fp, 15);

    $read = static function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 515)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $out;
    };
    $expect = static function (string $resp, array $codes): void {
        if (!in_array(substr($resp, 0, 3), $codes, true)) {
            throw new RuntimeException('SMTP error: ' . trim($resp));
        }
    };
    $send = static function (string $cmd) use ($fp): void {
        fwrite($fp, $cmd . "\r\n");
    };

    try {
        $expect($read(), ['220']);
        $send('EHLO cubetech.local');
        $expect($read(), ['250']);

        if ($enc === 'tls') {
            $send('STARTTLS');
            $expect($read(), ['220']);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('STARTTLS failed.');
            }
            $send('EHLO cubetech.local');
            $expect($read(), ['250']);
        }
        if ($user !== '') {
            $send('AUTH LOGIN');
            $expect($read(), ['334']);
            $send(base64_encode($user));
            $expect($read(), ['334']);
            $send(base64_encode($pass));
            $expect($read(), ['235']);
        }
        $send('MAIL FROM:<' . $from . '>');
        $expect($read(), ['250']);
        $send('RCPT TO:<' . $to . '>');
        $expect($read(), ['250', '251']);
        $send('DATA');
        $expect($read(), ['354']);
        // Dot-stuff lines that start with "." and end with CRLF.CRLF.
        $data = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $rawMessage));
        $data = str_replace("\n", "\r\n", (string) $data);
        fwrite($fp, rtrim($data, "\r\n") . "\r\n.\r\n");
        $expect($read(), ['250']);
        $send('QUIT');
    } finally {
        fclose($fp);
    }
}

/* ---------- The two emails ---------- */

function email_shell(string $heading, string $inner): string
{
    return '<!DOCTYPE html><html><body style="margin:0;background:#f3f4f9;font-family:Arial,Helvetica,sans-serif;color:#1e1b4b">'
        . '<div style="max-width:520px;margin:0 auto;padding:24px 16px">'
        . '<div style="background:#4338ca;color:#fff;padding:18px 22px;border-radius:12px 12px 0 0;font-size:18px;font-weight:bold">' . h(APP_NAME) . '</div>'
        . '<div style="background:#fff;padding:24px 22px;border-radius:0 0 12px 12px;border:1px solid #e5e7f2;border-top:0">'
        . '<h1 style="margin:0 0 12px;font-size:22px">' . h($heading) . '</h1>' . $inner
        . '</div><p style="font-size:12px;color:#6b7280;text-align:center">Times are shown in Cebu time (Asia/Manila, UTC+8).</p></div></body></html>';
}

function ticket_email_link(array $reg): string
{
    return abs_url('ticket.php?code=' . rawurlencode($reg['ticket_code']) . '&sig=' . ticket_sig($reg['ticket_code']));
}

function ticket_details_html(array $reg): string
{
    $row = static fn(string $k, string $v): string =>
        '<tr><td style="padding:4px 12px 4px 0;color:#6b7280">' . h($k) . '</td><td style="padding:4px 0"><strong>' . h($v) . '</strong></td></tr>';
    return '<table style="font-size:15px;border-collapse:collapse;margin:12px 0">'
        . $row('Event', $reg['event_title'])
        . $row('Date', fmt_date($reg['starts_at']))
        . $row('Time', fmt_time_range($reg['starts_at'], $reg['ends_at']))
        . $row('Venue', $reg['venue'])
        . $row('Name', $reg['full_name'])
        . '</table>';
}

function send_ticket_email(int $regId): bool
{
    $reg = q_one(
        'SELECT r.*, e.title AS event_title, e.venue, e.starts_at, e.ends_at
         FROM registrations r JOIN events e ON e.id = r.event_id WHERE r.id = ?',
        [$regId]
    );
    if (!$reg) {
        return false;
    }
    $link = ticket_email_link($reg);

    if ($reg['status'] === 'waitlisted') {
        $subject = 'You are on the waitlist: ' . $reg['event_title'];
        $inner = '<p>Thanks, ' . h($reg['full_name']) . '. The event is full, so you were added to the waitlist. '
            . 'You will get another email if a spot opens for you.</p>'
            . ticket_details_html($reg)
            . '<p>Your reference code: <strong style="font-family:monospace">' . h($reg['ticket_code']) . '</strong> (not a valid ticket until you are confirmed)</p>'
            . '<p><a href="' . h($link) . '" style="color:#4338ca">Check your waitlist position</a></p>';
        $text = "You are on the waitlist for {$reg['event_title']}.\nReference: {$reg['ticket_code']}\nCheck position: $link\n";
        return send_mail($reg['email'], $subject, email_shell('You are on the waitlist', $inner), $text);
    }

    $subject = 'Your ticket: ' . $reg['event_title'];
    $inner = '<p>You are registered, ' . h($reg['full_name']) . '! Show the QR code on your ticket page at the door.</p>'
        . ticket_details_html($reg)
        . '<p style="margin:16px 0 4px">Ticket code</p>'
        . '<p style="font-family:monospace;font-size:22px;font-weight:bold;letter-spacing:1px;margin:0 0 16px">' . h($reg['ticket_code']) . '</p>'
        . '<p><a href="' . h($link) . '" style="display:inline-block;background:#4338ca;color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold">Open my QR ticket</a></p>'
        . '<p style="font-size:13px;color:#6b7280">Or look it up later with your ticket code and email on the "Find my ticket" page.</p>';
    $text = "You are registered for {$reg['event_title']}.\n{$reg['venue']} - " . fmt_date($reg['starts_at']) . ' ' . fmt_time_range($reg['starts_at'], $reg['ends_at'])
        . "\nTicket code: {$reg['ticket_code']}\nOpen your QR ticket: $link\n";
    return send_mail($reg['email'], $subject, email_shell('You are registered', $inner), $text);
}

function send_promotion_email(int $regId): bool
{
    $reg = q_one(
        'SELECT r.*, e.title AS event_title, e.venue, e.starts_at, e.ends_at
         FROM registrations r JOIN events e ON e.id = r.event_id WHERE r.id = ?',
        [$regId]
    );
    if (!$reg) {
        return false;
    }
    $link = ticket_email_link($reg);
    $inner = '<p>Good news, ' . h($reg['full_name']) . '! A spot opened up and you are now <strong>confirmed</strong>.</p>'
        . ticket_details_html($reg)
        . '<p style="margin:16px 0 4px">Ticket code</p>'
        . '<p style="font-family:monospace;font-size:22px;font-weight:bold;letter-spacing:1px;margin:0 0 16px">' . h($reg['ticket_code']) . '</p>'
        . '<p><a href="' . h($link) . '" style="display:inline-block;background:#4338ca;color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold">Open my QR ticket</a></p>';
    $text = "A spot opened up - you are confirmed for {$reg['event_title']}.\nTicket code: {$reg['ticket_code']}\nOpen your QR ticket: $link\n";
    return send_mail($reg['email'], 'You got a spot: ' . $reg['event_title'], email_shell('You are in!', $inner), $text);
}
