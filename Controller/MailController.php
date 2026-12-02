<?php
/**
 * Controller/MailController.php
 * Sends HTML emails through Gmail (SMTP smtp.gmail.com:587 + STARTTLS + App password), without any external library.
 *
 *  - TLS certificate of Gmail is verified (MAIL_CA_FILE)
 *  - the email contains an HTML version and a plain-text version (optional inline images through $inline)
 *  - credentials come from Config/database.php (MAIL_USERNAME / MAIL_PASSWORD)
 */
class MailController
{
    private $socket = null;
    private string $lastError = '';

    public static function isConfigured(): bool
    {
        return MAIL_USERNAME !== '' && MAIL_PASSWORD !== '';
    }

    public function getLastError(): string
    {
        return $this->lastError;
    }

    /**
     * @param array $inline  [cid => absolute file path] images embedded in the HTML (<img src="cid:logo">)
     */
    public function send(string $to, string $toName, string $subject, string $html, string $text, array $inline = []): bool
    {
        if (!self::isConfigured()) {
            $this->lastError = 'Mail is not configured (Config/database.php).';
            return false;
        }
        try {
            $this->connect();
            $this->command('MAIL FROM:<' . MAIL_USERNAME . '>', 250);
            $this->command('RCPT TO:<' . $to . '>', [250, 251]);
            $this->command('DATA', 354);
            $message = $this->buildMessage($to, $toName, $subject, $html, $text, $inline);
            // dot-stuffing: a line starting with "." must be doubled (RFC 5321)
            $message = preg_replace('/^\./m', '..', $message);
            $this->command($message . "\r\n.", 250);
            $this->command('QUIT', 221);
            return true;
        } catch (RuntimeException $e) {
            $this->lastError = $e->getMessage();
            return false;
        } finally {
            if ($this->socket) {
                fclose($this->socket);
                $this->socket = null;
            }
        }
    }

    // ------------------------------------------------------------
    // SMTP dialogue
    // ------------------------------------------------------------
    private function connect(): void
    {
        $context = stream_context_create(['ssl' => [
            'verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => MAIL_HOST,
            'cafile' => MAIL_CA_FILE, 'allow_self_signed' => false,
        ]]);
        $this->socket = @stream_socket_client('tcp://' . MAIL_HOST . ':' . MAIL_PORT, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if (!$this->socket) {
            throw new RuntimeException("Cannot reach the mail server ($errstr).");
        }
        stream_set_timeout($this->socket, 20);
        $this->expect(220);
        $this->command('EHLO localhost', 250);
        $this->command('STARTTLS', 220);
        if (!stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
            throw new RuntimeException('TLS negotiation with the mail server failed.');
        }
        $this->command('EHLO localhost', 250);
        $this->command('AUTH LOGIN', 334);
        $this->command(base64_encode(MAIL_USERNAME), 334);
        $this->command(base64_encode(str_replace(' ', '', MAIL_PASSWORD)), 235, 'Gmail refused the login: check MAIL_USERNAME and the App password.');
    }

    private function command(string $line, $expected, string $errorMessage = ''): string
    {
        fwrite($this->socket, $line . "\r\n");
        return $this->expect($expected, $errorMessage);
    }

    /** Reads a (multi-line) SMTP reply and checks its code. */
    private function expect($expected, string $errorMessage = ''): string
    {
        $reply = '';
        while (($l = fgets($this->socket, 515)) !== false) {
            $reply .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, (array) $expected, true)) {
            throw new RuntimeException($errorMessage !== '' ? $errorMessage : 'Mail server error: ' . trim($reply));
        }
        return $reply;
    }

    // ------------------------------------------------------------
    // MIME message
    // ------------------------------------------------------------
    private function encodeHeader(string $value): string
    {
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }

    private function buildMessage(string $to, string $toName, string $subject, string $html, string $text, array $inline): string
    {
        $related = 'rel_' . bin2hex(random_bytes(8));
        $alt = 'alt_' . bin2hex(random_bytes(8));
        $domain = substr(strrchr(MAIL_USERNAME, '@'), 1) ?: 'localhost';

        $h = [
            'Date: ' . date('r'),
            'From: ' . $this->encodeHeader(MAIL_FROM_NAME) . ' <' . MAIL_USERNAME . '>',
            'To: ' . $this->encodeHeader($toName) . ' <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/related; boundary="' . $related . '"',
        ];
        $m = implode("\r\n", $h) . "\r\n\r\n";
        $m .= "--$related\r\nContent-Type: multipart/alternative; boundary=\"$alt\"\r\n\r\n";
        $m .= "--$alt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) . "\r\n";
        $m .= "--$alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "\r\n";
        $m .= "--$alt--\r\n";
        foreach ($inline as $cid => $path) {
            if (!is_file($path)) {
                continue;
            }
            $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif']
                    [strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
            $m .= "--$related\r\nContent-Type: $mime; name=\"" . basename($path) . "\"\r\nContent-Transfer-Encoding: base64\r\n"
                . "Content-ID: <$cid>\r\nContent-Disposition: inline; filename=\"" . basename($path) . "\"\r\n\r\n"
                . chunk_split(base64_encode((string) file_get_contents($path))) . "\r\n";
        }
        $m .= "--$related--";
        return $m;
    }
}
