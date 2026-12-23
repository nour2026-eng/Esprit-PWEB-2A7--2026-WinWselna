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
// (command line, e.g. cron/send_reminders.php: there is no web request → '/')
date_default_timezone_set('Africa/Tunis');   // UTC+1 all year (XAMPP's default, Europe/Berlin, is one hour ahead in summer)
define('BASE_URL', PHP_SAPI === 'cli' ? '/' : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/');
define('APP_NAME', 'Win Wselna?');
define('SESSION_LIFETIME', 1800); // 30 minutes of inactivity

// --------------------------------------------------------------
// PRIVATE KEYS — Config/secrets.php (in .gitignore, never pushed): Gmail App password, Face++ key/secret.
// Copy Config/secrets.example.php to Config/secrets.php and fill it in. Missing values = feature disabled.
// --------------------------------------------------------------
if (is_file(__DIR__ . '/secrets.php')) {
    require_once __DIR__ . '/secrets.php';
}
defined('MAIL_USERNAME')     || define('MAIL_USERNAME', '');
defined('MAIL_PASSWORD')     || define('MAIL_PASSWORD', '');
defined('FACEPP_API_KEY')    || define('FACEPP_API_KEY', '');
defined('FACEPP_API_SECRET') || define('FACEPP_API_SECRET', '');
defined('GROQ_API_KEY')      || define('GROQ_API_KEY', '');                          // Win Projects AI texts (console.groq.com)
defined('GROQ_MODEL')        || define('GROQ_MODEL', 'openai/gpt-oss-120b');         // preferred Groq chat model (others are tried if it is retired)
defined('GROQ_CHAT_API_KEY') || define('GROQ_CHAT_API_KEY', '');                     // 3am Win chatbot: its own Groq key (own quota)
defined('GROQ_NEWS_API_KEY') || define('GROQ_NEWS_API_KEY', '');                     // Win News: bad-word check + translations ('' = GROQ_API_KEY)
defined('MYMEMORY_EMAIL')    || define('MYMEMORY_EMAIL', '');                        // Win News: second translation engine, bigger free quota with an email
defined('AI_SERVICE_URL')    || define('AI_SERVICE_URL', 'http://127.0.0.1:5005');   // local Python delay model (ai/start-ai.bat)

// --------------------------------------------------------------
// MAIL — password-reset codes sent through Gmail (SMTP smtp.gmail.com, TLS port 587)
// --------------------------------------------------------------
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_FROM_NAME', 'Win Wselna?');
define('MAIL_CA_FILE', 'C:/xampp/apache/bin/curl-ca-bundle.crt'); // certificates used to verify Gmail's TLS
define('RESET_CODE_LIFETIME', 15);         // minutes before a reset code expires
define('RESET_MAX_ATTEMPTS', 5);           // wrong codes allowed before the code is cancelled
define('RESET_VERIFIED_LIFETIME', 10);     // minutes to choose the new password once the code is correct

// --------------------------------------------------------------
// PROFILE PHOTO + FACE LOGIN (Face++ "Compare" API)
// --------------------------------------------------------------
define('UPLOAD_USERS_DIR', dirname(__DIR__) . '/uploads/users');   // outside View/: never served directly
define('UPLOAD_PROJECTS_DIR', dirname(__DIR__) . '/uploads/projects');   // public project photos (only images are served)
define('UPLOAD_ARTICLES_DIR', dirname(__DIR__) . '/uploads/articles');   // Win News: public article covers (only images are served)
define('UPLOAD_COMMUNITY_DIR', dirname(__DIR__) . '/uploads/community');   // community photos: sent by index.php only (approved posts)
define('PHOTO_MAX_BYTES', 2 * 1024 * 1024);                        // 2 MB (also the Face++ limit)
define('FACEPP_URL', 'https://api-us.faceplusplus.com/facepp/v3/');
define('FACE_THRESHOLD', '1e-4');          // Face++ threshold level: 1e-3 (lenient) · 1e-4 (balanced) · 1e-5 (strict)
define('FACE_MAX_ATTEMPTS', 5);            // face login tries per 10 minutes

// --------------------------------------------------------------
// WIN EVENT — QR tickets, mails (with the PDF ticket), SMS, reminders
// Every value can be overridden in Config/secrets.php (define it there first).
// --------------------------------------------------------------
// Absolute address of the site, written in the QR codes and the mails. '' = detected from the request.
// To scan the tickets with a PHONE, put the address of the PC here, e.g. 'http://192.168.1.20/winwselna/'.
defined('APP_URL')        || define('APP_URL', '');
// 'file' = every event mail is saved in storage/mails/*.eml (open it with Outlook / Thunderbird) — works offline
// 'smtp' = also really sent through Gmail with MAIL_USERNAME / MAIL_PASSWORD of secrets.php
defined('MAIL_TRANSPORT') || define('MAIL_TRANSPORT', 'file');
defined('MAIL_FROM')      || define('MAIL_FROM', MAIL_USERNAME !== '' ? MAIL_USERNAME : 'no-reply@winwselna.tn');
define('SMTP_HOST', MAIL_HOST);
define('SMTP_PORT', MAIL_PORT);
define('SMTP_USER', MAIL_USERNAME);
define('SMTP_PASS', str_replace(' ', '', MAIL_PASSWORD));
// SMS (short version of the same messages) to the phone typed in the registration form:
// 'file' = saved in storage/sms/*.txt (offline, free) · 'twilio' = also sent with Twilio · 'off' = no SMS
defined('SMS_TRANSPORT')  || define('SMS_TRANSPORT', 'file');
defined('SMS_FROM')       || define('SMS_FROM', 'WinWselna');     // Twilio: your Twilio number, e.g. '+15005550006'
defined('TWILIO_SID')     || define('TWILIO_SID', '');
defined('TWILIO_TOKEN')   || define('TWILIO_TOKEN', '');
// Citizen proposals: votes needed to reach the administrator (put 2 or 3 in secrets.php for a demo with few accounts)
defined('PROPOSAL_VOTES') || define('PROPOSAL_VOTES', 20);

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
                        PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+01:00'", // NOW() = the time of Tunis, as in PHP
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

/** An icon: a small illustrated object (View/img/ico/*.svg). The signs that take the colour of the text
 *  (arrows, close, menu) stay in the sprite View/img/icons.svg. ico('trash', 'ico ico-sm') */
function ico(string $name, string $class = 'ico'): string
{
    $name = preg_replace('/^i-|[^a-z-]/', '', $name);
    if (in_array($name, ['arrow', 'chevron', 'close', 'menu', 'up'], true)) {
        return '<svg class="' . e($class) . '"><use href="img/icons.svg#i-' . $name . '"/></svg>';
    }
    return '<img class="' . e($class) . '" src="img/ico/' . $name . '.svg" alt="">';
}

/** Build a link to a route of the front controller: url('news') → /winwselna/index.php?action=news */
function url(string $action = 'home', array $params = []): string
{
    $query = array_merge(['action' => $action], $params);
    return BASE_URL . 'index.php?' . http_build_query($query);
}

/** Absolute link (with http://host) for the QR codes and the mails (Win Event): absoluteUrl('admin_checkin', ['code' => …]) */
function absoluteUrl(string $action = 'home', array $params = []): string
{
    $query = 'index.php?' . http_build_query(array_merge(['action' => $action], $params));
    if (APP_URL !== '') {
        return rtrim(APP_URL, '/') . '/' . $query;
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (PHP_SAPI === 'cli' || !preg_match('/^[a-z0-9.\-]+(:\d{1,5})?$/i', $host)) {   // no request, or a forged Host header
        $host = 'localhost';
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . $host . url($action, $params);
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

/**
 * Round avatar: the profile photo when there is one (served by index.php?action=user_photo, owner or admin only),
 * otherwise the initials. $image = file name stored in users.image (the "v" parameter refreshes the browser cache).
 */
/** Public URL of a project photo (uploads/projects/), or the default picture of the site. */
function projectImage(?string $file, string $fallback = 'img/city.webp'): string
{
    return $file ? BASE_URL . 'uploads/projects/' . rawurlencode(basename($file)) : $fallback;
}

/** Win News: public URL of an article cover (uploads/articles/), or the default picture.
 *  An external link (http…) is never shown: the Content-Security-Policy only allows images of this site. */
function articleImage(?string $file, string $fallback = 'img/city.webp'): string
{
    return ($file && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $file)) ? BASE_URL . 'uploads/articles/' . rawurlencode(basename($file)) : $fallback;
}

function avatar(int $userId, ?string $image, string $initials, string $style = ''): string
{
    $st = $style !== '' ? ' style="' . e($style) . '"' : '';
    if ($image) {
        $src = url('user_photo', ['id' => $userId, 'v' => substr(md5($image), 0, 8)]);
        return '<span class="avatar has-img"' . $st . '><img src="' . e($src) . '" alt=""></span>';
    }
    return '<span class="avatar"' . $st . '>' . e($initials) . '</span>';
}
