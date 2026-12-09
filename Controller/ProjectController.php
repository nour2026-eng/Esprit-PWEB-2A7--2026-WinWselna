<?php
/**
 * Controller/ProjectController.php — Win Projects, entity 1 (projects): CRUD + search/filters/sort + image.
 *
 * Business rules:
 *  - progress (0..100 %) is RECALCULATED from the milestones as soon as the project has some
 *    (done / total); without milestones the administrator types it
 *  - status DONE requires 100 % (and every milestone done)
 *  - planned end ≥ start date · budget between 1 000 and 999 999 999 999 TND
 *  - deleting a project also deletes its milestones and job offers (FK CASCADE); articles, reclamations,
 *    transport lines and events only lose the link (FK SET NULL)
 *  - project photo: JPG/PNG/WEBP ≤ 2 MB, stored in uploads/projects/ under a random name (public pictures)
 * All SQL = prepared statements. Only ADMIN reaches the write methods (checked in index.php).
 */
require_once __DIR__ . '/AuthController.php';
require_once dirname(__DIR__) . '/Model/ProjectModel.php';
 
class ProjectController extends AuthController
{
    /** Sort options: key in the URL => [label, ORDER BY] (whitelist: never SQL coming from the URL) */
    public const SORTS = [
        'newest'    => ['Newest first',          'p.created_at DESC, p.id DESC'],
        'oldest'    => ['Oldest first',          'p.created_at ASC, p.id ASC'],
        'title'     => ['Title A → Z',           'p.title ASC'],
        'budget_d'  => ['Budget: highest first', 'p.budget DESC'],
        'budget'    => ['Budget: lowest first',  'p.budget ASC'],
        'progress_d'=> ['Progress: most advanced', 'p.progress DESC, p.title ASC'],
        'progress'  => ['Progress: least advanced', 'p.progress ASC, p.title ASC'],
        'end'       => ['Planned end: soonest',  'p.planned_end IS NULL, p.planned_end ASC'],
    ];
    public const MAX_BUDGET = 999999999999.99;     // DECIMAL(14,2)

    private const SELECT = 'SELECT p.*,
        (SELECT COUNT(*) FROM milestones m WHERE m.project_id = p.id) AS milestones_total,
        (SELECT COUNT(*) FROM milestones m WHERE m.project_id = p.id AND m.is_done = 1) AS milestones_done
        FROM projects p';

    // ==============================================================
    // READ
    // ==============================================================
    public static function readFilters(array $get): array
    {
        $f = [
            'q'      => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'status' => (string) ($get['status'] ?? ''),
            'gov'    => (string) ($get['gov'] ?? ''),
            'sort'   => (string) ($get['sort'] ?? 'newest'),
        ];
        if (!isset(ProjectModel::STATUSES[$f['status']])) $f['status'] = '';
        if (!in_array($f['gov'], self::GOVERNORATES, true)) $f['gov'] = '';
        if (!isset(self::SORTS[$f['sort']])) $f['sort'] = 'newest';
        return $f;
    }

    /** @return ProjectModel[] */
    public function getProjects(array $f): array
    {
        $sql = self::SELECT . ' WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (p.title LIKE :q1 OR p.description LIKE :q2 OR p.governorate LIKE :q3)';
            $params['q1'] = $params['q2'] = $params['q3'] = '%' . $f['q'] . '%';
        }
        if ($f['status'] !== '') {
            $sql .= ' AND p.status = :st';
            $params['st'] = $f['status'];
        }
        if ($f['gov'] !== '') {
            $sql .= ' AND p.governorate = :gov';
            $params['gov'] = $f['gov'];
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY ' . self::SORTS[$f['sort']][1]);
        $stmt->execute($params);
        return array_map(fn($r) => ProjectModel::fromArray($r), $stmt->fetchAll());
    }

    public function getProject(int $id): ?ProjectModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE p.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? ProjectModel::fromArray($row) : null;
    }

    /** Projects for the <select> of the milestone form: id, title, governorate, dates. */
    public function getForSelect(): array
    {
        return $this->db->query('SELECT id, title, governorate, start_date, planned_end FROM projects ORDER BY title')->fetchAll();
    }

    /** What a deletion would remove or unlink (shown in the confirm dialog). */
    public function linkedCounts(int $id): array
    {
        $out = [];
        foreach (['milestones' => 'milestones', 'job_offers' => 'job offers', 'articles' => 'articles',
                  'reclamations' => 'reclamations', 'transport_lines' => 'transport lines', 'events' => 'events'] as $table => $label) {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM `$table` WHERE project_id = :id");   // table names: fixed list above
            $stmt->execute(['id' => $id]);
            $out[$label] = (int) $stmt->fetchColumn();
        }
        return $out;
    }

    /** Open job offers of a project (shown on the public project page). */
    public function openJobs(int $id): array
    {
        $stmt = $this->db->prepare('SELECT id, title, contract_type, positions, deadline FROM job_offers
                                    WHERE project_id = :id AND deadline >= CURDATE() ORDER BY deadline');
        $stmt->execute(['id' => $id]);
        return $stmt->fetchAll();
    }

    // ==============================================================
    // VALIDATION (server side: the browser checks can be bypassed)
    // ==============================================================
    public static function validDate(string $d): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function validate(array $post, ?ProjectModel $current): array
    {
        $errors = [];
        $c = [
            'title'       => trim((string) ($post['title'] ?? '')),
            'description' => trim((string) ($post['description'] ?? '')),
            'governorate' => (string) ($post['governorate'] ?? ''),
            'budget'      => trim(str_replace([' ', ','], ['', '.'], (string) ($post['budget'] ?? ''))),
            'progress'    => trim((string) ($post['progress'] ?? '')),
            'status'      => (string) ($post['status'] ?? ''),
            'start_date'  => trim((string) ($post['start_date'] ?? '')),
            'planned_end' => trim((string) ($post['planned_end'] ?? '')),
        ];
        $len = mb_strlen($c['title']);
        if ($len < 5 || $len > 150) {
            $errors['title'] = 'Title: 5 to 150 characters.';
        }
        if (mb_strlen($c['description']) > 3000) {
            $errors['description'] = 'Description: 3000 characters maximum.';
        }
        if (!in_array($c['governorate'], self::GOVERNORATES, true)) {
            $errors['governorate'] = 'Choose a governorate from the list.';
        }
        if (!is_numeric($c['budget']) || (float) $c['budget'] < 1000 || (float) $c['budget'] > self::MAX_BUDGET) {
            $errors['budget'] = 'Budget: a number between 1 000 and 999 999 999 999 TND.';
        }
        if (!isset(ProjectModel::STATUSES[$c['status']])) {
            $errors['status'] = 'Choose a status: Planned, In progress or Done.';
        }
        // progress typed by hand only when the project has no milestone
        $total = $current ? $current->getMilestonesTotal() : 0;
        if ($total > 0) {
            $progress = (int) round($current->getMilestonesDone() * 100 / $total);
        } elseif (!preg_match('/^\d{1,3}$/', $c['progress']) || (int) $c['progress'] > 100) {
            $errors['progress'] = 'Progress: a whole number between 0 and 100.';
            $progress = 0;
        } else {
            $progress = (int) $c['progress'];
        }
        if ($c['start_date'] !== '' && !self::validDate($c['start_date'])) {
            $errors['start_date'] = 'Start date: invalid date.';
        }
        if ($c['planned_end'] !== '' && !self::validDate($c['planned_end'])) {
            $errors['planned_end'] = 'Planned end: invalid date.';
        }
        if (!isset($errors['start_date'], $errors['planned_end']) && $c['start_date'] !== '' && $c['planned_end'] !== ''
            && $c['planned_end'] < $c['start_date']) {
            $errors['planned_end'] = 'The planned end must be on or after the start date.';
        }
        if ($c['status'] === 'DONE' && !isset($errors['progress']) && $progress < 100) {
            $errors['status'] = $total > 0
                ? 'A project can only be Done when all its milestones are done.'
                : 'A project can only be Done at 100 % progress.';
        }
        // milestones already planned must stay inside the new dates
        if ($current && !$errors) {
            $stmt = $this->db->prepare('SELECT MIN(due_date) AS first, MAX(due_date) AS last FROM milestones WHERE project_id = :id');
            $stmt->execute(['id' => $current->getId()]);
            $r = $stmt->fetch();
            if ($r && $r['first'] !== null) {
                if ($c['start_date'] !== '' && $c['start_date'] > $r['first']) {
                    $errors['start_date'] = 'A milestone is due on ' . date('d M Y', strtotime($r['first'])) . ': the start date cannot be later.';
                }
                if ($c['planned_end'] !== '' && $c['planned_end'] < $r['last']) {
                    $errors['planned_end'] = 'A milestone is due on ' . date('d M Y', strtotime($r['last'])) . ': the planned end cannot be earlier.';
                }
            }
        }
        $c['progress'] = $progress;
        return [$errors, $c];
    }

    /** Checks the uploaded photo. Returns [error, bytes, extension]; no file = ['', '', '']. */
    private function checkImage(array $files): array
    {
        $f = $files['image'] ?? null;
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
        if ($info[0] < 300 || $info[1] < 150) {
            return ['The photo must be at least 300 × 150 pixels.', '', ''];
        }
        return ['', $bytes, $ext];
    }

    private function storeImage(string $bytes, string $ext): ?string
    {
        if (!is_dir(UPLOAD_PROJECTS_DIR) && !mkdir(UPLOAD_PROJECTS_DIR, 0755, true)) {
            return null;
        }
        $name = 'p_' . bin2hex(random_bytes(12)) . '.' . $ext;        // random name chosen by the server
        return file_put_contents(UPLOAD_PROJECTS_DIR . '/' . $name, $bytes) === false ? null : $name;
    }

    private function removeImage(?string $name): void
    {
        if ($name && is_file(UPLOAD_PROJECTS_DIR . '/' . basename($name))) {
            @unlink(UPLOAD_PROJECTS_DIR . '/' . basename($name));
        }
    }

    // ==============================================================
    // CREATE / UPDATE / DELETE (ADMIN)
    // ==============================================================
    public function create(array $post, array $files): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$errors, $c] = $this->validate($post, null);
        [$imgErr, $bytes, $ext] = $this->checkImage($files);
        if ($imgErr !== '') {
            $errors['image'] = $imgErr;
        }
        if ($errors) {
            return $errors;
        }
        $image = $bytes !== '' ? $this->storeImage($bytes, $ext) : null;
        $stmt = $this->db->prepare('INSERT INTO projects (title, description, governorate, budget, progress, status, start_date, planned_end, image_url)
                                    VALUES (:t, :d, :g, :b, :p, :s, :sd, :pe, :img)');
        $stmt->execute(['t' => $c['title'], 'd' => $c['description'] !== '' ? $c['description'] : null, 'g' => $c['governorate'],
                        'b' => $c['budget'], 'p' => $c['progress'], 's' => $c['status'],
                        'sd' => $c['start_date'] ?: null, 'pe' => $c['planned_end'] ?: null, 'img' => $image]);
        $this->aiRefresh((int) $this->db->lastInsertId());
        return [];
    }

    /** Win Projects AI: recalculates the stored delay prediction of the project in the background (if the AI is installed). */
    private function aiRefresh(int $projectId): void
    {
        if (class_exists('ProjectAiController')) {
            ProjectAiController::onProjectChanged($projectId);
        }
    }

    public function update(int $id, array $post, array $files): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getProject($id);
        if (!$current) {
            return ['form' => 'This project no longer exists.'];
        }
        [$errors, $c] = $this->validate($post, $current);
        [$imgErr, $bytes, $ext] = $this->checkImage($files);
        if ($imgErr !== '') {
            $errors['image'] = $imgErr;
        }
        if ($errors) {
            return $errors;
        }
        $image = $current->getImageUrl();
        if ($bytes !== '') {
            $new = $this->storeImage($bytes, $ext);
            if ($new) {
                $this->removeImage($image);
                $image = $new;
            }
        } elseif (!empty($post['remove_image'])) {
            $this->removeImage($image);
            $image = null;
        }
        $stmt = $this->db->prepare('UPDATE projects SET title = :t, description = :d, governorate = :g, budget = :b, progress = :p,
                                    status = :s, start_date = :sd, planned_end = :pe, image_url = :img WHERE id = :id');
        $stmt->execute(['t' => $c['title'], 'd' => $c['description'] !== '' ? $c['description'] : null, 'g' => $c['governorate'],
                        'b' => $c['budget'], 'p' => $c['progress'], 's' => $c['status'],
                        'sd' => $c['start_date'] ?: null, 'pe' => $c['planned_end'] ?: null, 'img' => $image, 'id' => $id]);
        $this->aiRefresh($id);
        return [];
    }

    public function delete(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getProject($id);
        if (!$current) {
            return ['form' => 'This project no longer exists.'];
        }
        // Win Jobs: the CASCADE deletes the applications of the project's job offers, but not their CV files
        $stmt = $this->db->prepare('SELECT a.cv_url FROM applications a JOIN job_offers j ON j.id = a.job_offer_id WHERE j.project_id = :id');
        $stmt->execute(['id' => $id]);
        $cvs = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $this->db->prepare('DELETE FROM projects WHERE id = :id')->execute(['id' => $id]);   // milestones + job offers (+ applications): CASCADE
        $this->removeImage($current->getImageUrl());
        if (class_exists('ApplicationController')) {
            foreach ($cvs as $cv) {
                ApplicationController::removeCvFile($cv);
            }
        }
        return [];
    }

    // ==============================================================
    // PROGRESS (called after every milestone change)
    // ==============================================================
    public function recalcProgress(int $projectId): void
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(is_done), 0) AS done FROM milestones WHERE project_id = :id');
        $stmt->execute(['id' => $projectId]);
        $m = $stmt->fetch();
        $total = (int) $m['total'];
        $done = (int) $m['done'];
        if ($total === 0) {
            // last milestone removed: back to 0 % (a finished project keeps its 100 %)
            $this->db->prepare("UPDATE projects SET progress = 0 WHERE id = :id AND status <> 'DONE'")->execute(['id' => $projectId]);
            $this->aiRefresh($projectId);
            return;
        }
        // progress = done / total · a Done project with an open milestone goes back to In progress ·
        // a Planned project whose first milestone is done becomes In progress
        $this->db->prepare("UPDATE projects SET progress = :p,
                status = CASE WHEN :open1 = 1 AND status = 'DONE' THEN 'ACTIVE'
                              WHEN :started = 1 AND status = 'PLANNED' THEN 'ACTIVE' ELSE status END
                WHERE id = :id")
             ->execute(['p' => (int) round($done * 100 / $total), 'open1' => $done < $total ? 1 : 0, 'started' => $done > 0 ? 1 : 0, 'id' => $projectId]);
        $this->aiRefresh($projectId);                    // every milestone change (admin or agent) ends here
    }
}
