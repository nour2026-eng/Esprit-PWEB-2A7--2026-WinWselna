<?php
/**
 * Controller/ReclamationController.php — Win Safe, entity 1 (reclamations): CRUD + search/filters/sort,
 * photo upload, statistics. All SQL = prepared statements; ORDER BY comes from a whitelist.
 *
 * Business rules:
 *  - only a CLIENT submits a reclamation (from the website); it always starts as SENT
 *  - a client sees ONLY his own reclamations; the photo is served to its owner, agents and admins only
 *  - a client edits / cancels his reclamation only while it is SENT and nobody answered it yet
 *  - no duplicate: the same client cannot send the same type at the same location while one is still open
 *  - a client cannot have more than MAX_OPEN reclamations open (SENT or ONGOING) at the same time
 *  - status DONE requires at least one response · status SENT is impossible once a response exists
 *  - deleting a reclamation deletes its responses (FK CASCADE) and its photo file
 *  - photo: JPG / PNG / WEBP, 2 MB max, real image content, random name in uploads/reclamations/ (not public)
 */
require_once __DIR__ . '/AuthController.php';
require_once dirname(__DIR__) . '/Model/ReclamationModel.php';

class ReclamationController extends AuthController
{
    public const PHOTO_DIR = __DIR__ . '/../uploads/reclamations';   // denied by .htaccess, served by index.php
    public const MAX_OPEN = 5;
    public const DESC_MIN = 20;
    public const DESC_MAX = 1000;

    /** Sort options: key in the URL => [label, ORDER BY] (whitelist: never SQL coming from the URL) */
    public const SORTS = [
        'newest'    => ['Newest first',            'r.created_at DESC, r.id DESC'],
        'oldest'    => ['Oldest first',            'r.created_at ASC, r.id ASC'],
        'priority'  => ['Priority (SOS, open first)', "FIELD(r.status, 'SENT', 'ONGOING', 'DONE'), FIELD(r.type, 'SOS', 'INCIDENT', 'DAMAGE'), r.created_at ASC"],
        'updated'   => ['Last update',             'r.updated_at DESC, r.id DESC'],
        'responses' => ['Most answered',           'responses_count DESC, r.created_at DESC'],
        'location'  => ['Location A → Z',          'r.location ASC'],
    ];

    private const SELECT = 'SELECT r.*, u.full_name AS client_name, u.email AS client_email, p.title AS project_title,
        (SELECT COUNT(*) FROM responses s WHERE s.reclamation_id = r.id) AS responses_count,
        (SELECT MAX(s.created_at) FROM responses s WHERE s.reclamation_id = r.id) AS last_response_at
        FROM reclamations r
        JOIN users u ON u.id = r.user_id
        LEFT JOIN projects p ON p.id = r.project_id';

    // ==============================================================
    // READ
    // ==============================================================
    public static function readFilters(array $get): array
    {
        $f = [
            'q'       => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'type'    => (string) ($get['type'] ?? ''),
            'status'  => (string) ($get['status'] ?? ''),
            'project' => (string) ($get['project'] ?? ''),
            'sort'    => (string) ($get['sort'] ?? 'newest'),
        ];
        if (!isset(ReclamationModel::TYPES[$f['type']])) $f['type'] = '';
        if (!isset(ReclamationModel::STATUSES[$f['status']])) $f['status'] = '';
        if ($f['project'] !== 'none' && !ctype_digit($f['project'])) $f['project'] = '';
        if (!isset(self::SORTS[$f['sort']])) $f['sort'] = 'newest';
        return $f;
    }

    /**
     * Search + filters + sort. $userId = only this client's reclamations (website), null = all (staff).
     * @return ReclamationModel[]
     */
    public function getReclamations(array $f, ?int $userId = null, int $limit = 0): array
    {
        $sql = self::SELECT . ' WHERE 1=1';
        $params = [];
        if ($userId !== null) {
            $sql .= ' AND r.user_id = :uid';
            $params['uid'] = $userId;
        }
        if ($f['q'] !== '') {
            $sql .= ' AND (r.location LIKE :q1 OR r.description LIKE :q2 OR u.full_name LIKE :q3 OR p.title LIKE :q4 OR r.id = :qid)';
            $params['q1'] = $params['q2'] = $params['q3'] = $params['q4'] = '%' . $f['q'] . '%';
            $params['qid'] = ctype_digit(ltrim($f['q'], '#')) ? (int) ltrim($f['q'], '#') : 0;
        }
        if ($f['type'] !== '') {
            $sql .= ' AND r.type = :ty';
            $params['ty'] = $f['type'];
        }
        if ($f['status'] !== '') {
            $sql .= ' AND r.status = :st';
            $params['st'] = $f['status'];
        } elseif (!empty($f['open'])) {             // agent queue: what still has to be processed
            $sql .= " AND r.status <> 'DONE'";
        }
        if ($f['project'] === 'none') {
            $sql .= ' AND r.project_id IS NULL';
        } elseif ($f['project'] !== '') {
            $sql .= ' AND r.project_id = :pid';
            $params['pid'] = (int) $f['project'];
        }
        $sql .= ' ORDER BY ' . self::SORTS[$f['sort']][1] . ($limit > 0 ? ' LIMIT ' . (int) $limit : '');
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map(fn($r) => ReclamationModel::fromArray($r), $stmt->fetchAll());
    }

    public function getById(int $id): ?ReclamationModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE r.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? ReclamationModel::fromArray($row) : null;
    }

    /** Projects for the optional "concerns a project" select. */
    public function getProjectsForSelect(): array
    {
        return $this->db->query('SELECT id, title, governorate FROM projects ORDER BY title')->fetchAll();
    }

    /** Active client accounts (the admin can record a reclamation received by phone on behalf of a citizen). */
    public function getClientsForSelect(): array
    {
        return $this->db->query("SELECT id, full_name, email FROM users WHERE role = 'CLIENT' AND is_banned = 0 ORDER BY full_name")->fetchAll();
    }

    // ==============================================================
    // STATISTICS (back office page + public counters)
    // ==============================================================
    public function stats(): array
    {
        $one = fn(string $sql) => (int) $this->db->query($sql)->fetchColumn();
        $byStatus = array_fill_keys(array_keys(ReclamationModel::STATUSES), 0);
        foreach ($this->db->query('SELECT status, COUNT(*) n FROM reclamations GROUP BY status') as $r) {
            $byStatus[$r['status']] = (int) $r['n'];
        }
        $byType = array_fill_keys(array_keys(ReclamationModel::TYPES), 0);
        foreach ($this->db->query('SELECT type, COUNT(*) n FROM reclamations GROUP BY type') as $r) {
            $byType[$r['type']] = (int) $r['n'];
        }
        // reclamations per month, last 6 months (empty months included)
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $months[date('Y-m', strtotime("first day of -$i month"))] = 0;
        }
        foreach ($this->db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') m, COUNT(*) n FROM reclamations
                                   WHERE created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH) GROUP BY m") as $r) {
            if (isset($months[$r['m']])) $months[$r['m']] = (int) $r['n'];
        }
        $total = array_sum($byStatus);
        // average time before the FIRST response (hours)
        $avg = $this->db->query('SELECT AVG(TIMESTAMPDIFF(MINUTE, r.created_at, f.first_at)) FROM reclamations r
                                 JOIN (SELECT reclamation_id, MIN(created_at) first_at FROM responses GROUP BY reclamation_id) f ON f.reclamation_id = r.id')->fetchColumn();
        return [
            'total'      => $total,
            'byStatus'   => $byStatus,
            'byType'     => $byType,
            'perMonth'   => $months,
            'answered'   => $one('SELECT COUNT(DISTINCT reclamation_id) FROM responses'),
            'responses'  => $one('SELECT COUNT(*) FROM responses'),
            'urgent'     => $one("SELECT COUNT(*) FROM reclamations WHERE type = 'SOS' AND status <> 'DONE'"),
            'resolvedPct'=> $total ? (int) round($byStatus['DONE'] * 100 / $total) : 0,
            'avgMinutes' => $avg !== null && $avg !== false ? (int) round((float) $avg) : null,
            'topProjects'=> $this->db->query('SELECT p.title, COUNT(*) n FROM reclamations r JOIN projects p ON p.id = r.project_id
                                              GROUP BY p.id, p.title ORDER BY n DESC LIMIT 5')->fetchAll(),
        ];
    }

    /** "45 min", "3.5 h", "2.1 days" or "—" (average delay before the first response). */
    public static function formatDelay(?int $minutes): string
    {
        if ($minutes === null) return '—';
        if ($minutes < 60) return $minutes . ' min';
        if ($minutes < 2880) return round($minutes / 60, 1) . ' h';
        return round($minutes / 1440, 1) . ' days';
    }

    // ==============================================================
    // VALIDATION (server side: the browser checks can be bypassed)
    // ==============================================================
    /**
     * $staff = true in the back office: the status (and the client, on create) are chosen too.
     * @return array [$errors, $clean]
     */
    private function validate(array $post, ?ReclamationModel $current, bool $staff): array
    {
        $errors = [];
        $c = [
            'type'        => (string) ($post['type'] ?? ''),
            'description' => trim((string) ($post['description'] ?? '')),
            'location'    => trim(preg_replace('/\s+/', ' ', (string) ($post['location'] ?? ''))),
            'project_id'  => trim((string) ($post['project_id'] ?? '')),
            'status'      => (string) ($post['status'] ?? ($current ? $current->getStatus() : 'SENT')),
            'user_id'     => (int) ($post['user_id'] ?? 0),
        ];
        if (!isset(ReclamationModel::TYPES[$c['type']])) {
            $errors['type'] = 'Choose a type: Incident, Damage or SOS.';
        }
        $len = mb_strlen($c['description']);
        if ($len < self::DESC_MIN || $len > self::DESC_MAX) {
            $errors['description'] = 'Description: ' . self::DESC_MIN . ' to ' . self::DESC_MAX . ' characters.';
        }
        $len = mb_strlen($c['location']);
        if ($len < 5 || $len > 200) {
            $errors['location'] = 'Location: 5 to 200 characters.';
        } elseif (!preg_match('/\p{L}/u', $c['location'])) {
            $errors['location'] = 'Location: give a street, a neighbourhood or a city (letters required).';
        }
        if ($c['project_id'] !== '') {
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM projects WHERE id = :id');
            $stmt->execute(['id' => (int) $c['project_id']]);
            if (!ctype_digit($c['project_id']) || !$stmt->fetchColumn()) {
                $errors['project_id'] = 'This project does not exist.';
            }
        }
        if ($staff) {
            if (!isset(ReclamationModel::STATUSES[$c['status']])) {
                $errors['status'] = 'Choose a status: Sent, In progress or Done.';
            } else {
                $answers = $current ? $current->getResponsesCount() : 0;
                if ($c['status'] === 'DONE' && $answers === 0) {
                    $errors['status'] = 'A reclamation can only be Done after at least one response.';
                } elseif ($c['status'] === 'SENT' && $answers > 0) {
                    $errors['status'] = 'This reclamation already has a response: it cannot go back to Sent.';
                }
            }
            if (!$current) {
                $stmt = $this->db->prepare("SELECT COUNT(*) FROM users WHERE id = :id AND role = 'CLIENT' AND is_banned = 0");
                $stmt->execute(['id' => $c['user_id']]);
                if (!$stmt->fetchColumn()) {
                    $errors['user_id'] = 'Choose the citizen (an active client account).';
                }
            }
        }
        return [$errors, $c];
    }

    /** Business rules of a NEW reclamation for a client: no duplicate open one, limited number of open ones. */
    private function checkClientLimits(int $userId, array $c, int $ignoreId = 0): array
    {
        $errors = [];
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM reclamations WHERE user_id = :u AND type = :t AND LOWER(location) = LOWER(:l)
                                    AND status <> 'DONE' AND id <> :ig");
        $stmt->execute(['u' => $userId, 't' => $c['type'], 'l' => $c['location'], 'ig' => $ignoreId]);
        if ($stmt->fetchColumn()) {
            $errors['location'] = 'You already have an open reclamation of this type at this location. Follow it in "My reclamations".';
        }
        if ($ignoreId === 0) {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM reclamations WHERE user_id = :u AND status <> 'DONE'");
            $stmt->execute(['u' => $userId]);
            if ((int) $stmt->fetchColumn() >= self::MAX_OPEN) {
                $errors['form'] = 'You already have ' . self::MAX_OPEN . ' open reclamations. Wait until one is processed before sending a new one.';
            }
        }
        return $errors;
    }

    // ==============================================================
    // PHOTO
    // ==============================================================
    /** Checks the uploaded photo. Returns [error, bytes, extension]; no file = ['', '', '']. */
    private function checkPhoto(array $files): array
    {
        $f = $files['photo'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['', '', ''];
        }
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > PHOTO_MAX_BYTES) {
            return ['The photo must be smaller than 2 MB.', '', ''];
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return ['The upload failed, please try again.', '', ''];
        }
        $bytes = (string) file_get_contents($f['tmp_name']);
        $info = @getimagesizefromstring($bytes);                // real content, not the file name
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? '';
        if (!$info || $ext === '') {
            return ['Only JPG, PNG or WEBP photos are accepted.', '', ''];
        }
        return ['', $bytes, $ext];
    }

    private function storePhoto(string $bytes, string $ext): ?string
    {
        if (!is_dir(self::PHOTO_DIR) && !mkdir(self::PHOTO_DIR, 0755, true)) {
            return null;
        }
        $name = 'r_' . bin2hex(random_bytes(12)) . '.' . $ext;        // random name chosen by the server
        return file_put_contents(self::PHOTO_DIR . '/' . $name, $bytes) === false ? null : $name;
    }

    private function removePhoto(?string $name): void
    {
        if ($name && is_file(self::PHOTO_DIR . '/' . basename($name))) {
            @unlink(self::PHOTO_DIR . '/' . basename($name));
        }
    }

    /** Sends the photo of a reclamation: its owner, an agent or an administrator only. */
    public function streamPhoto(int $id): void
    {
        $r = $this->getById($id);
        $allowed = $r && ((int) ($_SESSION['user_id'] ?? 0) === $r->getUserId() || self::isStaff());
        $path = $r && $r->hasPhoto() ? self::PHOTO_DIR . '/' . basename((string) $r->getPhotoUrl()) : '';
        if (!$allowed || $path === '' || !is_file($path)) {
            http_response_code(404);
            require __DIR__ . '/../View/errors/404.php';
            exit;
        }
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    // ==============================================================
    // CLIENT (website): create / update / cancel his own reclamation
    // ==============================================================
    public function create(array $post, array $files, int $userId): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$errors, $c] = $this->validate($post, null, false);
        if (!$errors) {
            $errors = $this->checkClientLimits($userId, $c);
        }
        [$photoErr, $bytes, $ext] = $this->checkPhoto($files);
        if ($photoErr !== '') {
            $errors['photo'] = $photoErr;
        }
        if ($errors) {
            return $errors;
        }
        $photo = $bytes !== '' ? $this->storePhoto($bytes, $ext) : null;
        $stmt = $this->db->prepare("INSERT INTO reclamations (type, description, location, photo_url, status, user_id, project_id)
                                    VALUES (:t, :d, :l, :ph, 'SENT', :u, :p)");
        $stmt->execute(['t' => $c['type'], 'd' => $c['description'], 'l' => $c['location'], 'ph' => $photo,
                        'u' => $userId, 'p' => $c['project_id'] !== '' ? (int) $c['project_id'] : null]);
        return [];
    }

    public function updateOwn(int $id, array $post, array $files, int $userId): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getById($id);
        if (!$current || $current->getUserId() !== $userId) {
            return ['form' => 'This reclamation does not exist.'];
        }
        if (!$current->isEditable()) {
            return ['form' => 'An agent is already working on this reclamation: it can no longer be changed.'];
        }
        [$errors, $c] = $this->validate($post, $current, false);
        if (!$errors) {
            $errors = $this->checkClientLimits($userId, $c, $id);
        }
        [$photoErr, $bytes, $ext] = $this->checkPhoto($files);
        if ($photoErr !== '') {
            $errors['photo'] = $photoErr;
        }
        if ($errors) {
            return $errors;
        }
        $photo = $this->replacePhoto($current, $bytes, $ext, !empty($post['remove_photo']));
        $stmt = $this->db->prepare('UPDATE reclamations SET type = :t, description = :d, location = :l, photo_url = :ph, project_id = :p
                                    WHERE id = :id AND user_id = :u');
        $stmt->execute(['t' => $c['type'], 'd' => $c['description'], 'l' => $c['location'], 'ph' => $photo,
                        'p' => $c['project_id'] !== '' ? (int) $c['project_id'] : null, 'id' => $id, 'u' => $userId]);
        return [];
    }

    public function cancelOwn(int $id, array $post, int $userId): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getById($id);
        if (!$current || $current->getUserId() !== $userId) {
            return ['form' => 'This reclamation does not exist.'];
        }
        if (!$current->isEditable()) {
            return ['form' => 'An agent is already working on this reclamation: it can no longer be canceled.'];
        }
        $this->db->prepare('DELETE FROM reclamations WHERE id = :id AND user_id = :u')->execute(['id' => $id, 'u' => $userId]);
        $this->removePhoto($current->getPhotoUrl());
        return [];
    }

    // ==============================================================
    // ADMIN (back office): create on behalf of a citizen / update / delete
    // ==============================================================
    public function adminCreate(array $post, array $files): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$errors, $c] = $this->validate($post, null, true);
        if (!$errors) {
            $errors = array_diff_key($this->checkClientLimits($c['user_id'], $c), ['form' => 1]);   // the open limit only applies to the website
        }
        [$photoErr, $bytes, $ext] = $this->checkPhoto($files);
        if ($photoErr !== '') {
            $errors['photo'] = $photoErr;
        }
        if ($errors) {
            return $errors;
        }
        $photo = $bytes !== '' ? $this->storePhoto($bytes, $ext) : null;
        $stmt = $this->db->prepare('INSERT INTO reclamations (type, description, location, photo_url, status, user_id, project_id)
                                    VALUES (:t, :d, :l, :ph, :s, :u, :p)');
        $stmt->execute(['t' => $c['type'], 'd' => $c['description'], 'l' => $c['location'], 'ph' => $photo, 's' => $c['status'],
                        'u' => $c['user_id'], 'p' => $c['project_id'] !== '' ? (int) $c['project_id'] : null]);
        return [];
    }

    public function adminUpdate(int $id, array $post, array $files): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getById($id);
        if (!$current) {
            return ['form' => 'This reclamation no longer exists.'];
        }
        [$errors, $c] = $this->validate($post, $current, true);
        [$photoErr, $bytes, $ext] = $this->checkPhoto($files);
        if ($photoErr !== '') {
            $errors['photo'] = $photoErr;
        }
        if ($errors) {
            return $errors;
        }
        $photo = $this->replacePhoto($current, $bytes, $ext, !empty($post['remove_photo']));
        $stmt = $this->db->prepare('UPDATE reclamations SET type = :t, description = :d, location = :l, photo_url = :ph, status = :s, project_id = :p
                                    WHERE id = :id');
        $stmt->execute(['t' => $c['type'], 'd' => $c['description'], 'l' => $c['location'], 'ph' => $photo, 's' => $c['status'],
                        'p' => $c['project_id'] !== '' ? (int) $c['project_id'] : null, 'id' => $id]);
        return [];
    }

    public function delete(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getById($id);
        if (!$current) {
            return ['form' => 'This reclamation no longer exists.'];
        }
        $this->db->prepare('DELETE FROM reclamations WHERE id = :id')->execute(['id' => $id]);   // responses: FK CASCADE
        $this->removePhoto($current->getPhotoUrl());
        return [];
    }

    /** New photo replaces the old one (old file deleted) · "remove" deletes it · otherwise unchanged. */
    private function replacePhoto(ReclamationModel $current, string $bytes, string $ext, bool $remove): ?string
    {
        $photo = $current->getPhotoUrl();
        if ($bytes !== '') {
            $new = $this->storePhoto($bytes, $ext);
            if ($new) {
                $this->removePhoto($photo);
                $photo = $new;
            }
        } elseif ($remove) {
            $this->removePhoto($photo);
            $photo = null;
        }
        return $photo;
    }
}
