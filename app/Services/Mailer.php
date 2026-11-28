<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;

/**
 * Email service. Emails are queued in the email_outbox table; when SMTP is
 * configured the queue is flushed by `php bin/mail.php` (cron) or inline.
 * When SMTP is not configured, messages remain queued (documented behavior).
 */
final class Mailer
{
    public static function queue(string $toEmail, string $subject, string $bodyHtml): int
    {
        return Database::insert('email_outbox', [
            'to_email' => $toEmail,
            'subject' => substr($subject, 0, 255),
            'body_html' => $bodyHtml,
            'created_at' => now_utc(),
        ]);
    }

    public static function enabled(): bool
    {
        return Env::bool('MAIL_ENABLED', false) && Env::get('MAIL_HOST') !== null;
    }

    /**
     * Send queued emails. Returns number sent.
     */
    public static function flushQueue(int $max = 25): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $queued = Database::select('SELECT * FROM email_outbox WHERE status = "queued" AND attempts < 5 ORDER BY created_at ASC LIMIT ' . $max);
        $sent = 0;
        foreach ($queued as $mail) {
            try {
                $ok = self::smtpSend($mail['to_email'], $mail['subject'], $mail['body_html']);
                Database::update('email_outbox', $ok ? ['status' => 'sent', 'sent_at' => now_utc()] : ['attempts' => (int)$mail['attempts'] + 1, 'last_error' => 'SMTP send failed'], 'id = ?', [$mail['id']]);
                if ($ok) {
                    $sent++;
                }
            } catch (\Throwable $e) {
                Database::update('email_outbox', ['attempts' => (int)$mail['attempts'] + 1, 'last_error' => substr($e->getMessage(), 0, 250)], 'id = ?', [$mail['id']]);
            }
        }
        return $sent;
    }

    private static function smtpSend(string $to, string $subject, string $html): bool
    {
        $host = Env::get('MAIL_HOST');
        $port = Env::int('MAIL_PORT', 587);
        $user = Env::get('MAIL_USERNAME');
        $pass = Env::get('MAIL_PASSWORD');
        $from = Env::get('MAIL_FROM_ADDRESS', 'no-reply@timepulse.local');
        $fromName = Env::get('MAIL_FROM_NAME', 'TIMEPULSE');

        if ($host === null || $host === '') {
            return false;
        }

        // Minimal SMTP client over TLS.
        $socket = ($port === 465)
            ? @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, 15)
            : @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 15);
        if ($socket === false) {
            return false;
        }
        stream_set_timeout($socket, 15);
        $read = static function () use ($socket): string {
            $data = '';
            while (($line = fgets($socket, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = static function (string $command) use ($socket, $read): string {
            fwrite($socket, $command . "\r\n");
            return $read();
        };

        try {
            $read();
            $cmd('EHLO timepulse.local');
            if ($port !== 465) {
                $resp = $cmd('STARTTLS');
                if (!str_starts_with($resp, '220')) {
                    return false;
                }
                stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                $cmd('EHLO timepulse.local');
            }
            if ($user !== null && $pass !== null) {
                $cmd('AUTH LOGIN');
                $cmd(base64_encode($user));
                $resp = $cmd(base64_encode($pass));
                if (!str_starts_with($resp, '235')) {
                    return false;
                }
            }
            $cmd('MAIL FROM:<' . $from . '>');
            $resp = $cmd('RCPT TO:<' . $to . '>');
            if (!str_starts_with($resp, '250')) {
                return false;
            }
            $cmd('DATA');
            $headers = "From: {$fromName} <{$from}>\r\nTo: <{$to}>\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nDate: " . date('r') . "\r\n\r\n";
            $resp = $cmd($headers . $html . "\r\n.");
            $cmd('QUIT');
            return str_starts_with($resp, '250');
        } finally {
            fclose($socket);
        }
    }
}
