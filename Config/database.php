<?php
/**
 * Config/database.php — the only configuration file of the application:
 *  1. application constants (URL, session lifetime)
 *  2. secure PDO connection (Singleton: one connection shared by the whole application)
 *  3. small display helpers used by the views (escaping, links, flash messages)
 */

// ==============================================================
// 1. APPLICATION CONSTANTS
// ==============================================================
// Base URL of the application, e.g. "/winwselna/" — detected from the front controller location.
define('BASE_URL', PHP_SAPI === 'cli' ? '/' : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/');
define('APP_NAME', 'Win Wselna?');
define('SESSION_LIFETIME', 1800); // 30 minutes of inactivity

// --- Win Event: QR codes, mails, reminders ---
// Absolute address of the site, written in the QR codes and the mails. '' = detected from the request
// (http://localhost:8000/ when run from the command line). To scan the tickets with a PHONE, start the
// server with "php -S 0.0.0.0:8000" and put the address of the PC here, e.g. 'http://192.168.1.20:8000/'.
define('APP_URL', '');
// 'file' = every mail is saved in storage/mails/*.eml (open it with Outlook / Thunderbird) — works offline
// 'smtp' = really sent through the SMTP server below (saved in storage/mails too).
//          Gmail: smtp.gmail.com, port 587, your address and an "app password" (Google account → Security).
define('MAIL_TRANSPORT', 'file');
define('MAIL_FROM', 'no-reply@winwselna.tn');
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', '');
define('SMTP_PASS', '');
// SMS (same messages, short version) to the phone typed in the registration form:
// 'file'   = every SMS is saved in storage/sms/*.txt — works offline, free
// 'twilio' = really sent with Twilio (free trial on twilio.com: Account SID, Auth Token, a Twilio number;
//            the trial only sends to the numbers you verified in the Twilio console). Saved in storage/sms too.
// 'off'    = no SMS at all
define('SMS_TRANSPORT', 'file');
define('SMS_FROM', 'WinWselna');      // Twilio: your Twilio number, e.g. '+15005550006'
define('TWILIO_SID', '');
define('TWILIO_TOKEN', '');

// ==============================================================
// 2. DATABASE CONNECTION (PDO Singleton)
// ==============================================================
class Database
{
    private static ?PDO $pdo = null;

    // --- Adjust these to match your local MySQL / phpMyAdmin setup ---
    private const HOST = 'localhost';
    private const NAME = 'winwselna';
    private const USER = 'root';
    private const PASS = '';

    public static function getConnexion(): PDO
    {
        if (self::$pdo === null) {
            try {
                self::$pdo = new PDO(
                    'mysql:host=' . self::HOST . ';dbname=' . self::NAME . ';charset=utf8mb4',
                    self::USER,
                    self::PASS,
                    [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // SQL errors raise exceptions
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false,                  // native prepared statements (anti SQL injection)
                    ]
                );
            } catch (PDOException $e) {
                http_response_code(500);
                die('Database connection error. Check Config/database.php and that the "winwselna" database is imported.');
            }
        }
        return self::$pdo;
    }
}

// ==============================================================
// 3. DISPLAY HELPERS (used by the views)
// ==============================================================
/** Escape any value before printing it in HTML (anti-XSS). */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Build a link to a route of the front controller: url('news') → /winwselna/index.php?action=news */
function url(string $action = 'home', array $params = []): string
{
    $query = array_merge(['action' => $action], $params);
    return BASE_URL . 'index.php?' . http_build_query($query);
}

/** Absolute link (with http://host) for the QR codes and the mails: absoluteUrl('admin_checkin', ['code' => …]) */
function absoluteUrl(string $action = 'home', array $params = []): string
{
    $query = 'index.php?' . http_build_query(array_merge(['action' => $action], $params));
    if (APP_URL !== '') {
        return rtrim(APP_URL, '/') . '/' . $query;
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (PHP_SAPI === 'cli' || !preg_match('/^[a-z0-9.\-]+(:\d{1,5})?$/i', $host)) {   // no request, or a forged Host header
        $host = 'localhost:8000';
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . $host . url($action, $params);
}

/** Returns 'active' when $page is the page being displayed (navbar / sidebar links). */
function navActive(string $page, ?string $currentPage): string
{
    return $page === $currentPage ? 'active' : '';
}

/** Store a one-time message in the session (2 arguments), or read and clear it (no argument). */
function flash(?string $type = null, ?string $message = null): ?array
{
    if ($type !== null) {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}
