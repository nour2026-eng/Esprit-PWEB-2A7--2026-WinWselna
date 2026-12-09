<?php
/**
 * Controller/ArticleController.php — Win News, entity 2 (articles, joined with categories and projects):
 * CRUD + publish/unpublish + search/filters/sort (back office and website) + cover image + statistics.
 *
 * Business rules:
 *  - title 5 to 180 characters and UNIQUE (whatever the case) · content 50 to 20 000 characters
 *  - the category is required and must exist · the linked project is optional and must exist
 *  - publication date set by the SERVER: publishing without a date = now; a future date (≤ 1 year) = scheduled
 *    publication; a date in the past is refused (except the date the article already has); a draft has no date
 *  - only PUBLISHED articles whose publication date is reached are visible on the website (drafts and
 *    scheduled articles return "not found")
 *  - unpublishing an article sets it back to draft and clears its publication date
 *  - cover image: JPG/PNG/WEBP ≤ 2 MB, ≥ 300 × 150 px, random name in uploads/articles/, deleted with its article
 *  - deleting a project keeps its articles (project_id SET NULL) · a category with articles cannot be deleted
 * All SQL = prepared statements. Only ADMIN reaches the write methods (checked in index.php).
 */
require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/CategoryController.php';
require_once dirname(__DIR__) . '/Model/ArticleModel.php';

class ArticleController extends AuthController 
{
    /** Back-office sorts: key in the URL => [label, ORDER BY] (whitelist) */
    public const SORTS = [
        'newest'      => ['Newest first',              'a.created_at DESC, a.id DESC'],
        'oldest'      => ['Oldest first',              'a.created_at ASC, a.id ASC'],
        'published_d' => ['Publication: most recent',  'a.published_at IS NULL, a.published_at DESC'],
        'title'       => ['Title A → Z',               'a.title ASC'],
        'category'    => ['Category A → Z',            'c.name ASC, a.title ASC'],
    ];
    /** Website sorts */
    public const FRONT_SORTS = [
        'latest' => ['Latest first',       'a.published_at DESC, a.id DESC'],
        'oldest' => ['Oldest first',       'a.published_at ASC, a.id ASC'],
        'title'  => ['Title A → Z',        'a.title ASC'],
        'quick'  => ['Quick reads first',  'CHAR_LENGTH(a.content) ASC'],
    ];
    public const TITLE_MIN = 5, TITLE_MAX = 180, CONTENT_MIN = 50, CONTENT_MAX = 20000;

    private const SELECT = 'SELECT a.*, c.name AS category_name, p.title AS project_title
                            FROM articles a
                            JOIN categories c ON c.id = a.category_id
                            LEFT JOIN projects p ON p.id = a.project_id';

    // ==============================================================
    // READ — back office
    // ==============================================================
    public static function readFilters(array $get): array
    {
        $f = [
            'q'        => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'category' => (string) ($get['category'] ?? ''),
            'state'    => (string) ($get['state'] ?? ''),
            'project'  => (string) ($get['project'] ?? ''),
            'sort'     => (string) ($get['sort'] ?? 'newest'),
        ];
        if (!ctype_digit($f['category'])) $f['category'] = '';
        if (!isset(ArticleModel::STATES[$f['state']])) $f['state'] = '';
        if ($f['project'] !== 'none' && !ctype_digit($f['project'])) $f['project'] = '';
        if (!isset(self::SORTS[$f['sort']])) $f['sort'] = 'newest';
        return $f;
    }

    /** @return ArticleModel[] */
    public function getArticles(array $f): array
    {
        $sql = self::SELECT . ' WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (a.title LIKE :q1 OR a.content LIKE :q2 OR c.name LIKE :q3 OR p.title LIKE :q4)';
            $params['q1'] = $params['q2'] = $params['q3'] = $params['q4'] = '%' . $f['q'] . '%';
        }
        if ($f['category'] !== '') {
            $sql .= ' AND a.category_id = :cat';
            $params['cat'] = (int) $f['category'];
        }
        if ($f['state'] === 'DRAFT') {
            $sql .= " AND a.status = 'DRAFT'";
        } elseif ($f['state'] === 'SCHEDULED') {
            $sql .= " AND a.status = 'PUBLISHED' AND a.published_at > NOW()";
        } elseif ($f['state'] === 'PUBLISHED') {
            $sql .= ' AND ' . CategoryController::VISIBLE_SQL;
        }
        if ($f['project'] === 'none') {
            $sql .= ' AND a.project_id IS NULL';
        } elseif ($f['project'] !== '') {
            $sql .= ' AND a.project_id = :pr';
            $params['pr'] = (int) $f['project'];
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY ' . self::SORTS[$f['sort']][1]);
        $stmt->execute($params);
        return array_map(fn($r) => ArticleModel::fromArray($r), $stmt->fetchAll());
    }

    public function getArticle(int $id): ?ArticleModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE a.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? ArticleModel::fromArray($row) : null;
    }

    /** Projects for the <select> of the article form and the filter. */
    public function getProjectsForSelect(): array
    {
        return $this->db->query('SELECT id, title, governorate FROM projects ORDER BY title')->fetchAll();
    }

    // ==============================================================
    // READ — website (only visible articles)
    // ==============================================================
    public static function readFrontFilters(array $get): array
    {
        $f = [
            'q'        => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'category' => (string) ($get['category'] ?? ''),
            'sort'     => (string) ($get['sort'] ?? 'latest'),
        ];
        if (!ctype_digit($f['category'])) $f['category'] = '';
        if (!isset(self::FRONT_SORTS[$f['sort']])) $f['sort'] = 'latest';
        return $f;
    }

    /** @return ArticleModel[] */
    public function getPublished(array $f): array
    {
        $sql = self::SELECT . ' WHERE ' . CategoryController::VISIBLE_SQL;
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (a.title LIKE :q1 OR a.content LIKE :q2 OR c.name LIKE :q3 OR p.title LIKE :q4)';
            $params['q1'] = $params['q2'] = $params['q3'] = $params['q4'] = '%' . $f['q'] . '%';
        }
        if ($f['category'] !== '') {
            $sql .= ' AND a.category_id = :cat';
            $params['cat'] = (int) $f['category'];
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY ' . self::FRONT_SORTS[$f['sort']][1]);
        $stmt->execute($params);
        return array_map(fn($r) => ArticleModel::fromArray($r), $stmt->fetchAll());
    }

    /** One article of the website: null when it does not exist, is a draft or is scheduled. */
    public function getPublicArticle(int $id): ?ArticleModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE a.id = :id AND ' . CategoryController::VISIBLE_SQL);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? ArticleModel::fromArray($row) : null;
    }

    /** Other visible articles of the same category (article page). @return ArticleModel[] */
    public function getRelated(ArticleModel $a, int $limit = 3): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE a.category_id = :cat AND a.id <> :id AND ' . CategoryController::VISIBLE_SQL
                                   . ' ORDER BY a.published_at DESC LIMIT ' . max(1, min(10, $limit)));
        $stmt->execute(['cat' => $a->getCategoryId(), 'id' => $a->getId()]);
        return array_map(fn($r) => ArticleModel::fromArray($r), $stmt->fetchAll());
    }

    // ==============================================================
    // VALIDATION (server side: the browser checks can be bypassed)
    // ==============================================================
    private function validate(array $post, ?ArticleModel $current): array
    {
        $errors = [];
        $c = [
            'title'        => preg_replace('/\s+/u', ' ', trim((string) ($post['title'] ?? ''))),
            'content'      => trim(str_replace("\r\n", "\n", (string) ($post['content'] ?? ''))),
            'category_id'  => trim((string) ($post['category_id'] ?? '')),
            'project_id'   => trim((string) ($post['project_id'] ?? '')),
            'status'       => (string) ($post['status'] ?? ''),
            'published_at' => trim((string) ($post['published_at'] ?? '')),
        ];
        // title: length + unique
        $len = mb_strlen($c['title']);
        if ($len < self::TITLE_MIN || $len > self::TITLE_MAX) {
            $errors['title'] = 'Title: 5 to 180 characters.';
        } else {
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM articles WHERE title = :t AND id <> :id');
            $stmt->execute(['t' => $c['title'], 'id' => $current ? $current->getId() : 0]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors['title'] = 'An article with this title already exists.';
            }
        }
        // content
        $len = mb_strlen($c['content']);
        if ($len < self::CONTENT_MIN) {
            $errors['content'] = 'Content: at least 50 characters.';
        } elseif ($len > self::CONTENT_MAX) {
            $errors['content'] = 'Content: 20 000 characters maximum.';
        }
        // category (join 1): required and existing
        if (!ctype_digit($c['category_id']) || !$this->exists('categories', (int) $c['category_id'])) {
            $errors['category_id'] = 'Choose a category from the list.';
        }
        // project (join 2): optional, but existing
        if ($c['project_id'] !== '' && (!ctype_digit($c['project_id']) || !$this->exists('projects', (int) $c['project_id']))) {
            $errors['project_id'] = 'This project does not exist.';
        }
        // status + publication date (computed by the server)
        if (!isset(ArticleModel::STATUSES[$c['status']])) {
            $errors['status'] = 'Choose a status: Draft or Published.';
        }
        $c['published_at_db'] = null;
        $currentDate = ($current && $current->getStatus() === 'PUBLISHED') ? $current->getPublishedAt() : null;
        if ($c['published_at'] !== '' && !self::validDate($c['published_at'])) {
            $errors['published_at'] = 'Publication date: invalid date.';
        } elseif ($c['status'] === 'DRAFT' && $c['published_at'] !== '') {
            $errors['published_at'] = 'A draft has no publication date: choose "Published" or leave the date empty.';
        } elseif ($c['status'] === 'PUBLISHED') {
            $today = date('Y-m-d');
            $d = $c['published_at'];
            if ($d === '' || ($currentDate !== null && $d === substr($currentDate, 0, 10))) {
                $c['published_at_db'] = $currentDate ?? date('Y-m-d H:i:s');      // keep the date it already has, or now
            } elseif ($d < $today) {
                $errors['published_at'] = 'The publication date cannot be in the past.';
            } elseif ($d === $today) {
                $c['published_at_db'] = date('Y-m-d H:i:s');
            } elseif ($d > date('Y-m-d', strtotime('+1 year'))) {
                $errors['published_at'] = 'A publication can be scheduled at most one year ahead.';
            } else {
                $c['published_at_db'] = $d . ' 08:00:00';                       // scheduled: visible from 8 am that day
            }
        }
        return [$errors, $c];
    }

    public static function validDate(string $d): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function exists(string $table, int $id): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `$table` WHERE id = :id");     // table name: fixed by the caller
        $stmt->execute(['id' => $id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // ==============================================================
    // COVER IMAGE
    // ==============================================================
    /** Checks the uploaded image. Returns [error, bytes, extension]; no file = ['', '', '']. */
    private function checkImage(array $files): array
    {
        $f = $files['image'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['', '', ''];
        }
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > PHOTO_MAX_BYTES) {
            return ['The image must be smaller than 2 MB.', '', ''];
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return ['The upload failed, please try again.', '', ''];
        }
        $bytes = (string) file_get_contents($f['tmp_name']);
        $info = @getimagesizefromstring($bytes);                         // real content, not the file name
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? '';
        if (!$info || $ext === '') {
            return ['Only JPG, PNG or WEBP images are accepted.', '', ''];
        }
        if ($info[0] < 300 || $info[1] < 150) {
            return ['The image must be at least 300 × 150 pixels.', '', ''];
        }
        return ['', $bytes, $ext];
    }

    private function storeImage(string $bytes, string $ext): ?string
    {
        if (!is_dir(UPLOAD_ARTICLES_DIR) && !mkdir(UPLOAD_ARTICLES_DIR, 0755, true)) {
            return null;
        }
        $name = 'a_' . bin2hex(random_bytes(12)) . '.' . $ext;            // random name chosen by the server
        return file_put_contents(UPLOAD_ARTICLES_DIR . '/' . $name, $bytes) === false ? null : $name;
    }

    private function removeImage(?string $name): void
    {
        if ($name && preg_match('/^a_[a-f0-9]{24}\.(jpg|png|webp)$/', basename($name)) && is_file(UPLOAD_ARTICLES_DIR . '/' . basename($name))) {
            @unlink(UPLOAD_ARTICLES_DIR . '/' . basename($name));
        }
    }

    // ==============================================================
    // CREATE / UPDATE / DELETE / PUBLISH (ADMIN)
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
        $this->db->prepare('INSERT INTO articles (title, content, image_url, status, published_at, category_id, project_id)
                            VALUES (:t, :c, :img, :s, :pa, :cat, :pr)')
                 ->execute(['t' => $c['title'], 'c' => $c['content'], 'img' => $image, 's' => $c['status'], 'pa' => $c['published_at_db'],
                            'cat' => (int) $c['category_id'], 'pr' => $c['project_id'] !== '' ? (int) $c['project_id'] : null]);
        return [];
    }

    public function update(int $id, array $post, array $files): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getArticle($id);
        if (!$current) {
            return ['form' => 'This article no longer exists.'];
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
        $this->db->prepare('UPDATE articles SET title = :t, content = :c, image_url = :img, status = :s, published_at = :pa,
                            category_id = :cat, project_id = :pr WHERE id = :id')
                 ->execute(['t' => $c['title'], 'c' => $c['content'], 'img' => $image, 's' => $c['status'], 'pa' => $c['published_at_db'],
                            'cat' => (int) $c['category_id'], 'pr' => $c['project_id'] !== '' ? (int) $c['project_id'] : null, 'id' => $id]);
        return [];
    }

    public function delete(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getArticle($id);
        if (!$current) {
            return ['form' => 'This article no longer exists.'];
        }
        $this->db->prepare('DELETE FROM articles WHERE id = :id')->execute(['id' => $id]);
        $this->removeImage($current->getImageUrl());
        return [];
    }

    /** Quick publish (now) / unpublish (back to draft) from the list. */
    public function setPublished(int $id, bool $publish, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getArticle($id);
        if (!$current) {
            return ['form' => 'This article no longer exists.'];
        }
        if ($publish && $current->isVisible()) {
            return ['form' => 'This article is already published.'];
        }
        if (!$publish && $current->getStatus() === 'DRAFT') {
            return ['form' => 'This article is already a draft.'];
        }
        // publishing now also publishes a scheduled article immediately
        $this->db->prepare('UPDATE articles SET status = :s, published_at = :pa WHERE id = :id')
                 ->execute(['s' => $publish ? 'PUBLISHED' : 'DRAFT', 'pa' => $publish ? date('Y-m-d H:i:s') : null, 'id' => $id]);
        return [];
    }

    // ==============================================================
    // AGENT SPACE (front office) — agents propose drafts, only the administrator publishes
    //  - an agent always saves a DRAFT (status and publication date are forced by the server)
    //  - an agent may edit / delete an article only while it is a draft; published or scheduled
    //    articles are locked (back office only)
    // ==============================================================
    /** Drafts waiting for the administrator (newest first). @return ArticleModel[] */
    public function getDrafts(): array
    {
        return $this->getArticles(self::readFilters(['state' => 'DRAFT', 'sort' => 'newest']));
    }

    private static function asDraft(array $post): array
    {
        $post['status'] = 'DRAFT';
        $post['published_at'] = '';
        return $post;
    }

    public function agentCreate(array $post, array $files): array
    {
        return $this->create(self::asDraft($post), $files);
    }

    public function agentUpdate(int $id, array $post, array $files): array
    {
        $current = $this->getArticle($id);
        if (!$current) {
            return ['form' => 'This article no longer exists.'];
        }
        if ($current->getStatus() !== 'DRAFT') {
            return ['form' => 'This article has been published by the administrator: it can no longer be changed from the agent space.'];
        }
        return $this->update($id, self::asDraft($post), $files);
    }

    public function agentDelete(int $id, array $post): array
    {
        $current = $this->getArticle($id);
        if ($current && $current->getStatus() !== 'DRAFT') {
            return ['form' => 'This article has been published by the administrator: only the administrator can delete it.'];
        }
        return $this->delete($id, $post);
    }

    // ==============================================================
    // STATISTICS (back office · Win News statistics page)
    // ==============================================================
    public function getStats(): array
    {
        $one = fn(string $sql) => (int) $this->db->query($sql)->fetchColumn();
        $visible = CategoryController::VISIBLE_SQL;
        $k = [
            'total'      => $one('SELECT COUNT(*) FROM articles'),
            'published'  => $one("SELECT COUNT(*) FROM articles a WHERE $visible"),
            'scheduled'  => $one("SELECT COUNT(*) FROM articles WHERE status = 'PUBLISHED' AND published_at > NOW()"),
            'drafts'     => $one("SELECT COUNT(*) FROM articles WHERE status = 'DRAFT'"),
            'categories' => $one('SELECT COUNT(*) FROM categories'),
            'emptyCats'  => $one('SELECT COUNT(*) FROM categories c WHERE NOT EXISTS (SELECT 1 FROM articles a WHERE a.category_id = c.id)'),
            'withProject'=> $one('SELECT COUNT(*) FROM articles WHERE project_id IS NOT NULL'),
            'withImage'  => $one('SELECT COUNT(*) FROM articles WHERE image_url IS NOT NULL'),
            'last30'     => $one("SELECT COUNT(*) FROM articles a WHERE $visible AND a.published_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
        ];
        // average reading time of the published articles (words ≈ spaces + 1, 200 words / minute)
        $words = (float) $this->db->query("SELECT COALESCE(AVG(CHAR_LENGTH(a.content) - CHAR_LENGTH(REPLACE(a.content, ' ', '')) + 1), 0)
                                           FROM articles a WHERE $visible")->fetchColumn();
        $k['avgReading'] = $words > 0 ? max(1, (int) ceil($words / ArticleModel::WORDS_PER_MINUTE)) : 0;
        $k['publishRate'] = $k['total'] ? (int) round($k['published'] * 100 / $k['total']) : 0;

        // per month, last 6 months (empty months included): articles written / articles published
        $labels = $written = $published = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = date('Y-m', strtotime("first day of -$i month"));
            $labels[$m] = date('M', strtotime($m . '-01'));
            $written[$m] = $published[$m] = 0;
        }
        foreach ($this->db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS n FROM articles GROUP BY m")->fetchAll() as $r) {
            if (isset($written[$r['m']])) $written[$r['m']] = (int) $r['n'];
        }
        foreach ($this->db->query("SELECT DATE_FORMAT(a.published_at, '%Y-%m') AS m, COUNT(*) AS n FROM articles a WHERE $visible GROUP BY m")->fetchAll() as $r) {
            if (isset($published[$r['m']])) $published[$r['m']] = (int) $r['n'];
        }

        return [
            'kpis'       => $k,
            'monthly'    => ['labels' => array_values($labels), 'written' => array_values($written), 'published' => array_values($published)],
            'byCategory' => $this->db->query("SELECT c.id, c.name, COUNT(a.id) AS total,
                                                     COALESCE(SUM(CASE WHEN $visible THEN 1 ELSE 0 END), 0) AS published
                                              FROM categories c LEFT JOIN articles a ON a.category_id = c.id
                                              GROUP BY c.id, c.name ORDER BY total DESC, c.name ASC")->fetchAll(),
            'byProject'  => $this->db->query('SELECT p.id, p.title, p.governorate, COUNT(a.id) AS n FROM articles a
                                              JOIN projects p ON p.id = a.project_id GROUP BY p.id, p.title, p.governorate
                                              ORDER BY n DESC, p.title ASC LIMIT 5')->fetchAll(),
            'upcoming'   => array_map(fn($r) => ArticleModel::fromArray($r),
                                      $this->db->query(self::SELECT . " WHERE a.status = 'PUBLISHED' AND a.published_at > NOW() ORDER BY a.published_at ASC LIMIT 5")->fetchAll()),
            'latest'     => array_map(fn($r) => ArticleModel::fromArray($r),
                                      $this->db->query(self::SELECT . " WHERE $visible ORDER BY a.published_at DESC LIMIT 5")->fetchAll()),
        ];
    }
}
