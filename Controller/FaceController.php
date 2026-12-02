<?php
/**
 * Controller/FaceController.php
 * Profile photo (users.image) + face login with the Face++ API (faceplusplus.com).
 *
 *  - savePhoto()   : upload checked on the server (size, real image type, dimensions, exactly ONE face if Face++ is set),
 *                    stored in uploads/users/ (blocked by .htaccess) under a random name, old file deleted
 *  - deletePhoto() : removes the photo (face login is then impossible for this account)
 *  - faceLogin()   : email + photo taken by the camera → Face++ "compare" with the profile photo →
 *                    confidence ≥ threshold FACE_THRESHOLD → same session as a normal login
 *
 * Keys FACEPP_API_KEY / FACEPP_API_SECRET live in Config/secrets.php (never pushed).
 */
require_once __DIR__ . '/AuthController.php';

class FaceController extends AuthController
{
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    public static function isConfigured(): bool
    {
        return FACEPP_API_KEY !== '' && FACEPP_API_SECRET !== '';
    }

    // ==============================================================
    // CHECKS SHARED BY THE UPLOAD AND THE CAMERA PHOTO
    // ==============================================================
    /** Returns [error message or '', extension] after checking that $bytes really is a usable image. */
    private function checkImage(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > PHOTO_MAX_BYTES) {
            return ['The photo must be smaller than 2 MB.', ''];
        }
        $info = @getimagesizefromstring($bytes);            // reads the real content, not the file name
        if (!$info || !isset(self::TYPES[$info[2]])) {
            return ['Only JPG, PNG or WEBP photos are accepted.', ''];
        }
        if ($info[0] < 200 || $info[1] < 200 || $info[0] > 4096 || $info[1] > 4096) {
            return ['The photo must be between 200 and 4096 pixels wide and high.', ''];
        }
        return ['', self::TYPES[$info[2]]];
    }

    // ==============================================================
    // FACE++ CALLS (HTTPS, certificate verified)
    // ==============================================================
    private function facepp(string $endpoint, array $fields): array
    {
        $ch = curl_init(FACEPP_URL . $endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['api_key' => FACEPP_API_KEY, 'api_secret' => FACEPP_API_SECRET] + $fields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CAINFO => MAIL_CA_FILE,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            error_log('[Win Wselna] Face++ unreachable: ' . $err);
            return ['error_message' => 'UNREACHABLE'];
        }
        $json = json_decode((string) $body, true);
        return is_array($json) ? $json : ['error_message' => 'BAD_RESPONSE'];
    }

    /** Number of faces found on the photo, or null if Face++ could not answer. */
    private function countFaces(string $bytes): ?int
    {
        $r = $this->facepp('detect', ['image_base64' => base64_encode($bytes)]);
        if (isset($r['error_message'])) {
            error_log('[Win Wselna] Face++ detect: ' . $r['error_message']);
            return null;
        }
        return count($r['faces'] ?? []);
    }

    // ==============================================================
    // PROFILE PHOTO — upload / delete (every role, own account)
    // ==============================================================
    public function savePhoto(UserModel $user, array $post, array $files): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['photo' => 'Invalid security token. Please try again.'];
        }
        $f = $files['photo'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['photo' => 'Choose a photo first.'];
        }
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE || ($f['size'] ?? 0) > PHOTO_MAX_BYTES) {
            return ['photo' => 'The photo must be smaller than 2 MB.'];
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return ['photo' => 'The upload failed, please try again.'];
        }
        $bytes = (string) file_get_contents($f['tmp_name']);
        [$error, $ext] = $this->checkImage($bytes);
        if ($error !== '') {
            return ['photo' => $error];
        }
        // with Face++ configured: the photo must show exactly one face (otherwise face login could never work)
        if (self::isConfigured()) {
            $faces = $this->countFaces($bytes);
            if ($faces === 0) {
                return ['photo' => 'No face was found on this photo. Use a clear photo of your face, facing the camera.'];
            }
            if ($faces !== null && $faces > 1) {
                return ['photo' => 'Several faces were found. Use a photo where only you appear.'];
            }
        }

        if (!is_dir(UPLOAD_USERS_DIR) && !mkdir(UPLOAD_USERS_DIR, 0755, true)) {
            return ['photo' => 'The photo could not be saved.'];
        }
        // random name chosen by the server: the original file name is never used
        $name = 'u' . $user->getId() . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
        if (file_put_contents(UPLOAD_USERS_DIR . '/' . $name, $bytes) === false) {
            return ['photo' => 'The photo could not be saved.'];
        }
        $this->db->prepare('UPDATE users SET image = :i WHERE id = :id')->execute(['i' => $name, 'id' => $user->getId()]);
        $this->removeFile($user->getImage());
        if ((int) ($_SESSION['user_id'] ?? 0) === $user->getId()) {
            $_SESSION['image'] = $name;
        }
        return [];
    }

    public function deletePhoto(UserModel $user, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['photo' => 'Invalid security token. Please try again.'];
        }
        $this->db->prepare('UPDATE users SET image = NULL WHERE id = :id')->execute(['id' => $user->getId()]);
        $this->removeFile($user->getImage());
        unset($_SESSION['image']);
        return [];
    }

    private function removeFile(?string $name): void
    {
        // basename(): never follow a path stored in the database outside the uploads folder
        if ($name && is_file(UPLOAD_USERS_DIR . '/' . basename($name))) {
            @unlink(UPLOAD_USERS_DIR . '/' . basename($name));
        }
    }

    /** Sends the photo file of $id if the visitor is that user or an administrator (index.php?action=user_photo). */
    public function streamPhoto(int $id): void
    {
        $user = $this->findById($id);
        $allowed = $user && ((int) ($_SESSION['user_id'] ?? 0) === $id || self::currentRole() === 'ADMIN');
        $path = $user && $user->hasImage() ? UPLOAD_USERS_DIR . '/' . basename((string) $user->getImage()) : '';
        if (!$allowed || $path === '' || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=86400');
        header('Content-Disposition: inline; filename="photo.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
        readfile($path);
        exit;
    }

    // ==============================================================
    // FACE LOGIN
    // ==============================================================
    public function faceLogin(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        if (!self::isConfigured()) {
            return ['form' => 'Face login is not configured on this server yet. Please log in with your password.'];
        }
        // brute-force protection: FACE_MAX_ATTEMPTS tries per 10 minutes in this session
        $now = time();
        $_SESSION['face_tries'] = array_values(array_filter($_SESSION['face_tries'] ?? [], fn($t) => $t > $now - 600));
        if (count($_SESSION['face_tries']) >= FACE_MAX_ATTEMPTS) {
            return ['form' => 'Too many attempts. Please wait 10 minutes or log in with your password.'];
        }

        $email = mb_strtolower(trim((string) ($post['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['email' => 'Please enter a valid email address.'];
        }
        // camera photo: "data:image/jpeg;base64,...." sent by the page
        $data = (string) ($post['image'] ?? '');
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $data, $m)) {
            return ['form' => 'Take a photo with the camera first.'];
        }
        $camera = (string) base64_decode($m[2], true);
        [$error] = $this->checkImage($camera);
        if ($error !== '') {
            return ['form' => 'The camera photo is not valid. Please take it again.'];
        }

        $user = $this->findByEmail($email);
        if (!$user) {
            return ['email' => 'No account is linked to this email address.'];
        }
        if ($user->isBanned()) {
            return ['banned' => self::BANNED_MESSAGE];
        }
        $path = $user->hasImage() ? UPLOAD_USERS_DIR . '/' . basename((string) $user->getImage()) : '';
        if ($path === '' || !is_file($path)) {
            return ['form' => 'This account has no profile photo yet: log in with your password, then add a photo in your profile.'];
        }

        $_SESSION['face_tries'][] = $now;
        $r = $this->facepp('compare', [
            'image_base64_1' => base64_encode((string) file_get_contents($path)),
            'image_base64_2' => base64_encode($camera),
        ]);
        if (isset($r['error_message'])) {
            error_log('[Win Wselna] Face++ compare: ' . $r['error_message']);
            if (str_contains($r['error_message'], 'AUTHENTICATION') || str_contains($r['error_message'], 'AUTHORIZATION')) {
                return ['form' => 'Face login is badly configured (Face++ key refused). Please log in with your password.'];
            }
            return ['form' => 'The face service is not available right now. Please try again or log in with your password.'];
        }
        if (empty($r['faces2'])) {
            return ['form' => 'No face was detected by the camera. Face the camera in good light and try again.'];
        }
        $confidence = (float) ($r['confidence'] ?? 0);
        $threshold = (float) ($r['thresholds'][FACE_THRESHOLD] ?? 100);
        if ($confidence < $threshold) {
            $left = FACE_MAX_ATTEMPTS - count($_SESSION['face_tries']);
            return ['form' => "Your face does not match the profile photo of this account. $left attempt" . ($left > 1 ? 's' : '') . ' left.'];
        }

        unset($_SESSION['face_tries']);
        $this->openSession($user);                        // same session as a password login
        return [];
    }
}
