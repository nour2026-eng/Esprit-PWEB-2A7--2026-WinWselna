<?php
/**
 * Controller/event/SmsSender.php — sends the Win Event SMS (confirmation, waiting list, place freed, reminder, event canceled).
 *
 * The number is the one typed in the registration form (or the phone of the account), a Tunisian number
 * (8 digits, optional +216) normalised to the international format +216XXXXXXXX.
 * Depending on SMS_TRANSPORT (Config/database.php):
 *   'file'   → saved in storage/sms/*.txt (works without Internet and without paying a gateway)
 *   'twilio' → also really sent with the Twilio REST API (a free trial account sends to verified numbers)
 * A SMS that cannot be sent never breaks the page: the error is written in the PHP error log.
 */
require_once __DIR__ . '/../../Config/database.php';

class SmsSender
{
    public const OUTBOX = __DIR__ . '/../../storage/sms';
    /** a SMS is cut after 3 segments (3 × 153 GSM characters) */
    public const MAX_LENGTH = 459;

    /** '22 111 111', '+21622111111', '0021622111111' → '+21622111111'; null when it is not a valid Tunisian mobile/landline. */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/[^\d+]/', '', (string) $phone);
        $digits = preg_replace('/^(00216|\+216)/', '', $digits);
        return preg_match('/^[2-9]\d{7}$/', $digits) ? '+216' . $digits : null;
    }

    public static function send(?string $phone, string $text): bool
    {
        $to = self::normalize($phone);
        if ($to === null || SMS_TRANSPORT === 'off') {
            return false;
        }
        $text = self::clean($text);
        $saved = self::save($to, $text);
        if (SMS_TRANSPORT !== 'twilio') {
            return $saved;
        }
        try {
            self::twilio($to, $text);
            return true;
        } catch (Throwable $e) {
            error_log('[SmsSender] ' . $to . ': ' . $e->getMessage());
            return false;
        }
    }

    // ==============================================================
    /** GSM-friendly text: accents removed (é → e, one SMS = 160 characters instead of 70), one line, max length. */
    private static function clean(string $text): string
    {
        $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : false;
        $text = $ascii !== false ? $ascii : preg_replace('/[^\x20-\x7E]/', '', $text);
        $text = trim(preg_replace('/\s+/', ' ', $text));
        return strlen($text) > self::MAX_LENGTH ? substr($text, 0, self::MAX_LENGTH - 3) . '...' : $text;
    }

    /** Copy in storage/sms (the "outbox" of the demo). */
    private static function save(string $to, string $text): bool
    {
        if (!is_dir(self::OUTBOX) && !@mkdir(self::OUTBOX, 0775, true)) {
            return false;
        }
        $segments = strlen($text) <= 160 ? 1 : (int) ceil(strlen($text) / 153);
        $file = self::OUTBOX . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '-' . ltrim($to, '+') . '.txt';
        $content = "Date: " . date('r') . "\r\nFrom: " . SMS_FROM . "\r\nTo: $to\r\nSegments: $segments\r\n\r\n$text\r\n";
        return file_put_contents($file, $content) !== false;
    }

    /** POST https://api.twilio.com/2010-04-01/Accounts/{SID}/Messages.json (HTTP Basic auth SID:token). */
    private static function twilio(string $to, string $text): void
    {
        // Auth: an API key (SK... + secret) or the Account SID + Auth Token. The URL always needs the Account SID (AC...).
        $useKey = TWILIO_API_KEY !== '' && TWILIO_API_SECRET !== '';
        $user = $useKey ? TWILIO_API_KEY : TWILIO_SID;
        $pass = $useKey ? TWILIO_API_SECRET : TWILIO_TOKEN;
        if (strncmp(TWILIO_SID, 'AC', 2) !== 0 || $pass === '') {
            throw new RuntimeException('Twilio not configured: TWILIO_SID (AC...) + TWILIO_TOKEN or TWILIO_API_KEY/TWILIO_API_SECRET in Config/secrets.php');
        }
        if (SMS_FROM === '' || SMS_FROM[0] !== '+') {
            throw new RuntimeException('SMS_FROM must be your Twilio phone number, e.g. +1XXXXXXXXXX (Config/secrets.php)');
        }
        $ssl = is_file(MAIL_CA_FILE) ? ['cafile' => MAIL_CA_FILE, 'verify_peer' => true, 'verify_peer_name' => true] : [];
        $context = stream_context_create(['ssl' => $ssl, 'http' => [
            'method'        => 'POST',
            'header'        => "Authorization: Basic " . base64_encode($user . ':' . $pass) . "\r\n"
                             . "Content-Type: application/x-www-form-urlencoded\r\n",
            'content'       => http_build_query(['To' => $to, 'From' => SMS_FROM, 'Body' => $text]),
            'timeout'       => 10,
            'ignore_errors' => true,                       // read the JSON error instead of a PHP warning
        ]]);
        $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode(TWILIO_SID) . '/Messages.json';
        $reply = @file_get_contents($url, false, $context);
        if ($reply === false) {
            throw new RuntimeException('Twilio unreachable (Internet / openssl extension?)');
        }
        $status = (int) (preg_match('#^HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $m) ? $m[1] : 0);
        if ($status < 200 || $status >= 300) {
            $json = json_decode($reply, true);
            throw new RuntimeException('Twilio HTTP ' . $status . ': ' . ($json['message'] ?? substr($reply, 0, 200)));
        }
    }
}
