<?php
/**
 * Controller/event/Mailer.php — sends the Win Event mails (confirmation, waiting list, place freed, reminder, event canceled).
 *
 * A real MIME message is built (HTML + text version + PDF attachment such as the ticket), then, depending on
 * MAIL_TRANSPORT (Config/database.php):
 *   'file' → saved in storage/mails/*.eml (works without Internet: double-click to open it in Outlook / Thunderbird)
 *   'smtp' → also really sent with a small SMTP client (STARTTLS + AUTH LOGIN, e.g. Gmail with an app password)
 * A mail that cannot be sent never breaks the page: the error is written in the PHP error log.
 */
require_once __DIR__ . '/../../Config/database.php';

class Mailer
{
    public const OUTBOX = __DIR__ . '/../../storage/mails';

    /**
     * @param array $attachments list of ['name' => 'ticket.pdf', 'type' => 'application/pdf', 'data' => bytes]
     */
    public static function send(string $to, string $toName, string $subject, string $html, array $attachments = []): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $message = self::build($to, $toName, $subject, $html, $attachments);
        $saved = self::save($to, $message);
        if (MAIL_TRANSPORT !== 'smtp') {
            return $saved;
        }
        if (SMTP_USER === '' || SMTP_PASS === '') {
            error_log('[Mailer] ' . $to . ': MAIL_USERNAME / MAIL_PASSWORD are empty in Config/secrets.php (mail kept in storage/mails)');
            return false;
        }
        try {
            self::smtp($to, $message);
            return true;
        } catch (Throwable $e) {
            error_log('[Mailer] ' . $to . ': ' . $e->getMessage());
            return false;
        }
    }

    /** Branded HTML layout of every mail (inline styles: mail clients ignore <style> sheets). */
    public static function layout(string $title, string $bodyHtml, ?string $buttonText = null, ?string $buttonUrl = null): string
    {
        $button = $buttonText && $buttonUrl
            ? '<p style="margin:26px 0 6px"><a href="' . htmlspecialchars($buttonUrl, ENT_QUOTES) . '" style="background:#E4572E;color:#fff;text-decoration:none;padding:12px 22px;border-radius:10px;font-weight:bold;display:inline-block">' . htmlspecialchars($buttonText) . '</a></p>'
            : '';
        return '<!DOCTYPE html><html><body style="margin:0;background:#F4F1EA;font-family:Arial,Helvetica,sans-serif;color:#1B2B3A">'
            . '<div style="max-width:560px;margin:0 auto;padding:24px">'
            . '<div style="background:#0B2545;color:#fff;padding:18px 24px;border-radius:14px 14px 0 0;font-size:18px;font-weight:bold">' . APP_NAME . ' · Win Event</div>'
            . '<div style="background:#fff;padding:26px 24px;border-radius:0 0 14px 14px;line-height:1.55">'
            . '<h2 style="margin:0 0 12px;font-size:20px;color:#0B2545">' . htmlspecialchars($title) . '</h2>' . $bodyHtml . $button
            . '</div><p style="font-size:12px;color:#8A97A8;text-align:center;margin-top:16px">You receive this mail because you have a citizen account on '
            . APP_NAME . '.</p></div></body></html>';
    }

    // ==============================================================
    private static function encodeHeader(string $text): string
    {
        return preg_match('/[^\x20-\x7E]/', $text) ? '=?UTF-8?B?' . base64_encode($text) . '?=' : $text;
    }

    private static function build(string $to, string $toName, string $subject, string $html, array $attachments): string
    {
        $mixed = 'mix_' . bin2hex(random_bytes(8));
        $alt = 'alt_' . bin2hex(random_bytes(8));
        $text = trim(html_entity_decode(strip_tags(preg_replace(['/<br\s*\/?>/i', '/<\/(p|h2|li|div|tr)>/i', '/<\/td>(?=\s*<td)/i'], ["\n", "\n", ': '], $html)), ENT_QUOTES, 'UTF-8'));
        $text = preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text));
        $domain = substr(strrchr(MAIL_FROM, '@'), 1) ?: 'localhost';

        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::encodeHeader(APP_NAME) . ' <' . MAIL_FROM . '>',
            'To: ' . self::encodeHeader(str_replace(['"', "\r", "\n"], '', $toName)) . ' <' . $to . '>',
            'Subject: ' . self::encodeHeader(str_replace(["\r", "\n"], ' ', $subject)),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="' . $mixed . '"',
        ];
        // A2 — the calendar file is also an "alternative" of the message: Gmail and Outlook then add, move or remove the event
        $calendar = '';
        foreach ($attachments as $a) {
            if (str_starts_with($a['type'], 'text/calendar')) {
                $calendar .= "--$alt\r\nContent-Type: {$a['type']}\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($a['data']));
            }
        }
        $body = "--$mixed\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n"
              . "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($text))
              . "--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
              . chunk_split(base64_encode($html))
              . $calendar . "--$alt--\r\n";
        foreach ($attachments as $a) {
            $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $a['name']);
            $body .= "--$mixed\r\nContent-Type: {$a['type']}; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n"
                   . "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n" . chunk_split(base64_encode($a['data']));
        }
        $body .= "--$mixed--\r\n";
        return implode("\r\n", $headers) . "\r\n\r\n" . $body;
    }

    /** Copy in storage/mails (the "outbox" of the demo). */
    private static function save(string $to, string $message): bool
    {
        if (!is_dir(self::OUTBOX) && !@mkdir(self::OUTBOX, 0775, true)) {
            return false;
        }
        $file = self::OUTBOX . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '-' . preg_replace('/[^a-z0-9]+/i', '_', $to) . '.eml';
        return file_put_contents($file, $message) !== false;
    }

    /** Minimal SMTP client: EHLO → STARTTLS → AUTH LOGIN → MAIL FROM → RCPT TO → DATA → QUIT. */
    private static function smtp(string $to, string $message): void
    {
        $secure = (int) SMTP_PORT === 465;
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => SMTP_HOST, 'allow_self_signed' => false];
        if (is_file(MAIL_CA_FILE)) {
            $ssl['cafile'] = MAIL_CA_FILE;                 // XAMPP on Windows has no default CA store
        }
        $context = stream_context_create(['ssl' => $ssl]);
        $socket = @stream_socket_client(($secure ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, 15,
            STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            throw new RuntimeException("SMTP connection failed: $errstr");
        }
        stream_set_timeout($socket, 15);
        $read = function () use ($socket): string {
            $data = '';
            while (($line = fgets($socket, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = function (string $command, array $expect) use ($socket, $read): string {
            if ($command !== '') {
                fwrite($socket, $command . "\r\n");
            }
            $reply = $read();
            if (!in_array((int) substr($reply, 0, 3), $expect, true)) {
                throw new RuntimeException('SMTP error after "' . strtok($command, ' ') . '": ' . trim($reply));
            }
            return $reply;
        };
        try {
            $cmd('', [220]);
            $cmd('EHLO winwselna.local', [250]);
            if (!$secure) {
                $cmd('STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('TLS negotiation failed');
                }
                $cmd('EHLO winwselna.local', [250]);
            }
            if (SMTP_USER !== '') {
                $cmd('AUTH LOGIN', [334]);
                $cmd(base64_encode(SMTP_USER), [334]);
                $cmd(base64_encode(SMTP_PASS), [235]);
            }
            $cmd('MAIL FROM:<' . (SMTP_USER !== '' ? SMTP_USER : MAIL_FROM) . '>', [250]);
            $cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $cmd('DATA', [354]);
            $cmd(preg_replace('/^\./m', '..', $message) . "\r\n.", [250]);       // dot-stuffing
            $cmd('QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }
}
