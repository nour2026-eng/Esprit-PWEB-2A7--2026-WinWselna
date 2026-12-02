<?php
/**
 * Controller/PasswordResetController.php
 * "Forgot password" in 3 steps (3 pages):
 *   1. requestCode(): the email must belong to an account → a random 6-digit code is emailed (Gmail),
 *      only its HASH is stored in `password_resets`.code_hash, valid RESET_CODE_LIFETIME minutes
 *   2. verifyCode(): the code typed is compared with password_verify() → if correct, the code is deleted and the
 *      session remembers that this account was verified (RESET_VERIFIED_LIFETIME minutes to choose the password)
 *   3. setNewPassword(): only reachable after step 2 → new password twice → updated (bcrypt)
 *
 * Security: CSRF on every form · code hashed (password_hash) · expiry checked by MySQL (NOW()) ·
 * RESET_MAX_ATTEMPTS wrong codes cancel it · a new code at most once per minute · banned accounts are refused ·
 * the account being reset is kept in the SESSION (never in the URL).
 */
require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/MailController.php';

class PasswordResetController extends AuthController
{
    /** "eyas.sallem@gmail.com" → "ey*********@gmail.com" (shown on the code page) */
    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($name, 0, 2) . str_repeat('*', max(3, mb_strlen($name) - 2)) . '@' . $domain;
    }

    // ==============================================================
    // STEP 1 — send a code
    // ==============================================================
    public function requestCode(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $email = mb_strtolower(trim((string) ($post['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            return ['email' => 'Please enter a valid email address.'];
        }
        $user = $this->findByEmail($email);
        if (!$user) {
            return ['email' => 'No account is linked to this email address.'];
        }
        if ($user->isBanned()) {
            return ['banned' => self::BANNED_MESSAGE];
        }
        return $this->sendCode($user);
    }

    /** Sends a new code to the account kept in the session (link "Send a new code"). */
    public function resendCode(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $user = $this->findById((int) ($_SESSION['reset_user_id'] ?? 0));
        if (!$user || $user->isBanned()) {
            return ['form' => 'Please start again and enter your email.'];
        }
        return $this->sendCode($user);
    }

    private function sendCode(UserModel $user): array
    {
        if (!MailController::isConfigured()) {
            return ['form' => 'Sending emails is not configured yet on this server. Please contact the administrator.'];
        }
        // anti-spam: one code per minute and per account
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = :u AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)');
        $stmt->execute(['u' => $user->getId()]);
        if ((int) $stmt->fetchColumn() > 0) {
            $_SESSION['reset_user_id'] = $user->getId();
            return ['form' => 'A code was sent less than a minute ago. Please check your inbox (and spam folder) or wait a moment.'];
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);   // cryptographically secure
        $stmt = $this->db->prepare(
            'INSERT INTO password_resets (user_id, code_hash, attempts, expires_at, created_at)
             VALUES (:u, :h, 0, DATE_ADD(NOW(), INTERVAL ' . (int) RESET_CODE_LIFETIME . ' MINUTE), NOW())
             ON DUPLICATE KEY UPDATE code_hash = VALUES(code_hash), attempts = 0, expires_at = VALUES(expires_at), created_at = NOW()'
        );
        $stmt->execute(['u' => $user->getId(), 'h' => password_hash($code, PASSWORD_DEFAULT)]);

        [$html, $text] = self::renderEmail($user->getFullName(), $code);
        $mailer = new MailController();
        $sent = $mailer->send($user->getEmail(), $user->getFullName(), 'Your Win Wselna? password reset code: ' . $code, $html, $text);
        if (!$sent) {
            $this->db->prepare('DELETE FROM password_resets WHERE user_id = :u')->execute(['u' => $user->getId()]);
            error_log('[Win Wselna] reset mail failed: ' . $mailer->getLastError());
            return ['form' => 'The email could not be sent right now. Please try again in a few minutes.'];
        }
        $_SESSION['reset_user_id'] = $user->getId();
        $_SESSION['reset_email'] = self::maskEmail($user->getEmail());
        unset($_SESSION['reset_verified_until']);         // a new code must be verified again
        return [];
    }

    /** Builds the HTML (site design) and plain-text versions of the email. */
    public static function renderEmail(string $fullName, string $code): array
    {
        $firstName = explode(' ', trim($fullName))[0] ?: $fullName;
        $minutes = RESET_CODE_LIFETIME;
        ob_start();
        require dirname(__DIR__) . '/View/emails/reset-code.php';
        $html = (string) ob_get_clean();
        $text = "Hello $firstName,\n\nYour Win Wselna? password reset code is: $code\n\n"
              . "It expires in $minutes minutes. Enter it on the reset page, then choose a new password.\n"
              . "If you did not ask for a new password, ignore this email: your password will not change.\n\n"
              . "— The Win Wselna? team · contact@winwselna.tn";
        return [$html, $text];
    }

    // ==============================================================
    // STEP 2 — check the code (own page)
    // ==============================================================
    public function verifyCode(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $userId = (int) ($_SESSION['reset_user_id'] ?? 0);
        $code = trim((string) ($post['code'] ?? ''));
        if (!preg_match('/^\d{6}$/', $code)) {
            return ['code' => 'The code has 6 digits.'];
        }

        // the code is stored hashed in password_resets.code_hash → compared with password_verify()
        $stmt = $this->db->prepare('SELECT code_hash, attempts, expires_at > NOW() AS valid FROM password_resets WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['code' => 'No active code: please ask for a new one.'];
        }
        if (!(int) $row['valid']) {
            $this->deleteCode($userId);
            return ['code' => 'This code has expired: please ask for a new one.'];
        }
        if (!password_verify($code, $row['code_hash'])) {
            $attempts = (int) $row['attempts'] + 1;
            if ($attempts >= RESET_MAX_ATTEMPTS) {
                $this->deleteCode($userId);
                return ['code' => 'Too many wrong codes: this code is cancelled, please ask for a new one.'];
            }
            $this->db->prepare('UPDATE password_resets SET attempts = :a WHERE user_id = :u')->execute(['a' => $attempts, 'u' => $userId]);
            $left = RESET_MAX_ATTEMPTS - $attempts;
            return ['code' => "Incorrect code. $left attempt" . ($left > 1 ? 's' : '') . ' left.'];
        }

        // correct: the code is used up, and only now the "new password" page opens
        $this->deleteCode($userId);
        session_regenerate_id(true);
        $_SESSION['reset_verified_until'] = time() + RESET_VERIFIED_LIFETIME * 60;
        return [];
    }

    /** True when the code of the account in the session has been verified and the delay is not over. */
    public static function isVerified(): bool
    {
        return !empty($_SESSION['reset_user_id']) && ($_SESSION['reset_verified_until'] ?? 0) >= time();
    }

    // ==============================================================
    // STEP 3 — new password twice (own page, only after a correct code)
    // ==============================================================
    public function setNewPassword(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        if (!self::isVerified()) {
            self::clearSession();
            return ['expired' => 'Your code verification has expired: please start again.'];
        }
        $new = (string) ($post['new_password'] ?? '');
        if (!self::strongPassword($new)) {
            return ['new_password' => 'New password: at least 8 characters, with at least one letter and one digit.'];
        }
        if ($new !== (string) ($post['new_password_confirm'] ?? '')) {
            return ['new_password_confirm' => 'Passwords do not match.'];
        }
        $userId = (int) $_SESSION['reset_user_id'];
        $user = $this->findById($userId);
        if (!$user || $user->isBanned()) {
            self::clearSession();
            return ['expired' => 'This account can no longer be reset.'];
        }
        $this->db->prepare('UPDATE users SET password = :p WHERE id = :u')
                 ->execute(['p' => password_hash($new, PASSWORD_DEFAULT), 'u' => $userId]);
        self::clearSession();
        return [];
    }

    public static function clearSession(): void
    {
        unset($_SESSION['reset_user_id'], $_SESSION['reset_email'], $_SESSION['reset_verified_until']);
    }

    private function deleteCode(int $userId): void
    {
        $this->db->prepare('DELETE FROM password_resets WHERE user_id = :u')->execute(['u' => $userId]);
    }
}
