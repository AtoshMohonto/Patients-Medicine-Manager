<?php
declare(strict_types=1);

/** "Forgot password" works once a sender is set, and on live hosting also the site's own address. */
function mailReady(): bool
{
    return MAIL_FROM !== '' && (APP_SITE_URL !== '' || !isProduction());
}

/** Sends a plain text email. Returns false (and logs why) if it could not be handed over. */
function sendAppMail(string $to, string $subject, string $body): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var(MAIL_FROM, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = [
        'From: ' . (preg_match('/^[A-Za-z0-9 ]+$/', appShortName()) ? appShortName() : '=?UTF-8?B?' . base64_encode(appShortName()) . '?=') . ' <' . MAIL_FROM . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    $content = rtrim(chunk_split(base64_encode($body)));
    try {
        if (SMTP_PASS === '') {
            if (!mail($to, $encodedSubject, $content, implode("\r\n", $headers), '-f' . MAIL_FROM)) {
                throw new RuntimeException('mail() refused the message');
            }
            return true;
        }
        $domain = substr((string) strrchr(MAIL_FROM, '@'), 1);
        array_push($headers, 'To: <' . $to . '>', 'Subject: ' . $encodedSubject, 'Date: ' . date('r'), 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>');
        smtpSend($to, $domain, implode("\r\n", $headers) . "\r\n\r\n" . $content);
        return true;
    } catch (Throwable $e) {
        error_log('[MedManager Mail] ' . $e->getMessage());
        return false;
    }
}

function smtpSend(string $to, string $domain, string $message): void
{
    $local = in_array(SMTP_HOST, ['127.0.0.1', 'localhost'], true);
    $socket = @stream_socket_client((SMTP_PORT === 465 ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . SMTP_PORT, $errno, $error, 10);
    if (!$socket) {
        throw new RuntimeException('Could not reach ' . SMTP_HOST . ':' . SMTP_PORT . " {$error}");
    }
    stream_set_timeout($socket, 15);
    $command = static function (?string $line, int $expected, string $name = '') use ($socket): void {
        if ($line !== null) {
            fwrite($socket, $line . "\r\n");
        }
        do {
            $reply = (string) fgets($socket, 1024);
        } while (isset($reply[3]) && $reply[3] === '-');
        if ((int) $reply !== $expected) {
            // Never put the line itself in the log: it can hold the mailbox password
            throw new RuntimeException('SMTP ' . ($name ?: strtok((string) $line, ' ')) . ': ' . (trim($reply) ?: 'no answer'));
        }
    };
    try {
        $command(null, 220, 'connect');
        $command('EHLO ' . $domain, 250);
        if (SMTP_PORT !== 465 && !$local) {
            $command('STARTTLS', 220);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP encryption failed');
            }
            $command('EHLO ' . $domain, 250);
        }
        $command('AUTH LOGIN', 334);
        $command(base64_encode(MAIL_FROM), 334, 'user name');
        $command(base64_encode(SMTP_PASS), 235, 'password');
        $command('MAIL FROM:<' . MAIL_FROM . '>', 250);
        $command('RCPT TO:<' . $to . '>', 250, 'RCPT');
        $command('DATA', 354);
        $command($message . "\r\n.", 250, 'message');
        fwrite($socket, "QUIT\r\n");
    } finally {
        fclose($socket);
    }
}

/** Ends the page for the visitor, so slow work after it is not noticed. */
function finishResponse(): void
{
    ignore_user_abort(true);
    session_write_close();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    }
}
