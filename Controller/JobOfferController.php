<?php
/**
 * Controller/JobOfferController.php — Win Jobs, entity 1: job offers.
 * List / search / filter / sort (back office + website), Create / Update / Delete (ADMIN only).
 * Reuses the DB connection and the CSRF check of AuthController. All SQL = prepared statements.
 *
 * Business rules:
 *  - an offer belongs to an existing project (projects is only READ here, owned by Win Projects)
 *  - open offer = deadline today or later AND accepted applications < positions
 *  - positions can never become lower than the accepted applications
 *  - deleting an offer deletes its applications (ON DELETE CASCADE) AND their CV files
 */
require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/../Model/JobOfferModel.php';

class JobOfferController extends AuthController
{
    public const TITLE_MIN = 3;
    public const TITLE_MAX = 150;
    public const DESCRIPTION_MAX = 2000;
    public const POSITIONS_MIN = 1;
    public const POSITIONS_MAX = 500;
    public const SALARY_MIN = 460;            // Tunisian minimum wage (TND / month)
    public const SALARY_MAX = 99999.99;

    /** Back-office sorts: key in the URL => [label, SQL ORDER BY] (whitelist: never SQL from the URL) */
    public const SORTS = [
        'newest'   => ['Newest first',           'j.created_at DESC, j.id DESC'],
        'deadline' => ['Deadline soonest',       'j.deadline ASC, j.id ASC'],
        'salary'   => ['Salary high → low',      'j.salary IS NULL, j.salary DESC, j.id DESC'],
        'title'    => ['Title A → Z',            'j.title ASC, j.id ASC'],
    ];
    /** Website sorts */
    public const FRONT_SORTS = [
        'newest'   => ['Newest first',           'j.created_at DESC, j.id DESC'],
        'deadline' => ['Deadline soonest',       'j.deadline ASC, j.id ASC'],
        'salary'   => ['Best salary',            'j.salary IS NULL, j.salary DESC, j.id DESC'],
    ];

    /** SELECT shared by every list: offer + project + application counters */
    private const BASE_SQL = "SELECT j.*, p.title AS project_title, p.governorate AS project_governorate,
            (SELECT COUNT(*) FROM applications a WHERE a.job_offer_id = j.id) AS applications_count,
            (SELECT COUNT(*) FROM applications a WHERE a.job_offer_id = j.id AND a.status = 'OK') AS accepted_count
        FROM job_offers j JOIN projects p ON p.id = j.project_id";
    private const OPEN_SQL = "(j.deadline >= CURDATE() AND (SELECT COUNT(*) FROM applications a WHERE a.job_offer_id = j.id AND a.status = 'OK') < j.positions)";

    // ==============================================================
    // FILTERS (GET) — every value is whitelisted
    // ==============================================================
    /** Back-office filters: q, contract, project, state (open|closed), sort */
    public static function readFilters(array $get): array
    {
        $f = [
            'q'        => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'contract' => (string) ($get['contract'] ?? ''),
            'project'  => (string) ($get['project'] ?? ''),
            'state'    => (string) ($get['state'] ?? ''),
            'sort'     => (string) ($get['sort'] ?? 'newest'),
        ];
        if (!in_array($f['contract'], JobOfferModel::CONTRACTS, true)) $f['contract'] = '';
        if (!ctype_digit($f['project']) || (int) $f['project'] <= 0) $f['project'] = '';
        if (!in_array($f['state'], ['open', 'closed'], true)) $f['state'] = '';
        if (!isset(self::SORTS[$f['sort']])) $f['sort'] = 'newest';
        return $f;
    }

    /** Website filters: q, contract, gov, sort */
    public static function readFrontFilters(array $get): array
    {
        $f = [
            'q'        => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'contract' => (string) ($get['contract'] ?? ''),
            'gov'      => (string) ($get['gov'] ?? ''),
            'sort'     => (string) ($get['sort'] ?? 'newest'),
        ];
        if (!in_array($f['contract'], JobOfferModel::CONTRACTS, true)) $f['contract'] = '';
        if (!in_array($f['gov'], self::GOVERNORATES, true)) $f['gov'] = '';
        if (!isset(self::FRONT_SORTS[$f['sort']])) $f['sort'] = 'newest';
        return $f;
    }

    // ==============================================================
    // READ
    // ==============================================================
    /** @return JobOfferModel[] every offer (back office) matching readFilters() */
    public function getOffers(array $f): array
    {
        $sql = self::BASE_SQL . ' WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (j.title LIKE :q1 OR p.title LIKE :q2)';
            $params['q1'] = $params['q2'] = '%' . $f['q'] . '%';
        }
        if ($f['contract'] !== '') {
            $sql .= ' AND j.contract_type = :contract';
            $params['contract'] = $f['contract'];
        }
        if ($f['project'] !== '') {
            $sql .= ' AND j.project_id = :project';
            $params['project'] = (int) $f['project'];
        }
        if ($f['state'] === 'open') {
            $sql .= ' AND ' . self::OPEN_SQL;
        } elseif ($f['state'] === 'closed') {
            $sql .= ' AND NOT ' . self::OPEN_SQL;
        }
        $sql .= ' ORDER BY ' . self::SORTS[$f['sort']][1];
        return $this->fetchOffers($sql, $params);
    }

    /**
     * @return JobOfferModel[] offers shown on the website (readFrontFilters()): deadline not passed.
     * Offers whose positions are all filled stay visible with a "Closed" badge.
     */
    public function getOpenOffers(array $f): array
    {
        $sql = self::BASE_SQL . ' WHERE j.deadline >= CURDATE()';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (j.title LIKE :q1 OR p.title LIKE :q2 OR j.description LIKE :q3)';
            $params['q1'] = $params['q2'] = $params['q3'] = '%' . $f['q'] . '%';
        }
        if ($f['contract'] !== '') {
            $sql .= ' AND j.contract_type = :contract';
            $params['contract'] = $f['contract'];
        }
        if ($f['gov'] !== '') {
            $sql .= ' AND p.governorate = :gov';
            $params['gov'] = $f['gov'];
        }
        $sql .= ' ORDER BY ' . self::FRONT_SORTS[$f['sort']][1];
        return $this->fetchOffers($sql, $params);
    }

    public function getOffer(int $id): ?JobOfferModel
    {
        $rows = $this->fetchOffers(self::BASE_SQL . ' WHERE j.id = :id LIMIT 1', ['id' => $id]);
        return $rows[0] ?? null;
    }

    /** Counters of the back-office summary chips. */
    public function getCounts(): array
    {
        $row = $this->db->query("SELECT COUNT(*) AS total, COALESCE(SUM(" . self::OPEN_SQL . "), 0) AS open_n,
                                        COALESCE(SUM(j.positions), 0) AS positions,
                                        (SELECT COUNT(*) FROM applications) AS applications
                                 FROM job_offers j")->fetch();
        return ['total' => (int) $row['total'], 'open' => (int) $row['open_n'], 'closed' => (int) $row['total'] - (int) $row['open_n'],
                'positions' => (int) $row['positions'], 'applications' => (int) $row['applications']];
    }

    /** Projects for the "Project" select (READ only: projects belong to Win Projects). */
    public function getProjectsForSelect(): array
    {
        return $this->db->query('SELECT id, title, governorate FROM projects ORDER BY title ASC, id ASC')->fetchAll();
    }

    /** Offers for the "Offer" filter of the applications page. */
    public function getOffersForSelect(): array
    {
        return $this->db->query('SELECT id, title FROM job_offers ORDER BY title ASC, id ASC')->fetchAll();
    }

    /** @return JobOfferModel[] */
    private function fetchOffers(string $sql, array $params): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $row) => JobOfferModel::fromArray($row), $stmt->fetchAll());
    }

    // ==============================================================
    // VALIDATION (server side: every rule of the browser is checked again)
    // ==============================================================
    /** @return array [errors, clean values] — $current = the offer being updated (null on create) */
    private function validate(array $post, ?JobOfferModel $current): array
    {
        $errors = [];
        $title = trim((string) ($post['title'] ?? ''));
        $len = mb_strlen($title);
        if ($len < self::TITLE_MIN || $len > self::TITLE_MAX) {
            $errors['title'] = 'Title: 3 to 150 characters.';
        }

        $projectRaw = trim((string) ($post['project_id'] ?? ''));
        $projectId = ctype_digit($projectRaw) ? (int) $projectRaw : 0;
        if ($projectId <= 0 || !$this->projectExists($projectId)) {
            $errors['project_id'] = 'Choose an existing project.';
        }

        $contract = (string) ($post['contract_type'] ?? '');
        if (!in_array($contract, JobOfferModel::CONTRACTS, true)) {
            $errors['contract_type'] = 'Choose CDD or CDI.';
        }

        $positions = filter_var(trim((string) ($post['positions'] ?? '')), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => self::POSITIONS_MIN, 'max_range' => self::POSITIONS_MAX]]);
        if ($positions === false) {
            $errors['positions'] = 'Positions: a whole number between 1 and 500.';
        } elseif ($current && $positions < $current->getAcceptedCount()) {
            $n = $current->getAcceptedCount();
            $errors['positions'] = "Already $n accepted application" . ($n > 1 ? 's' : '') . ': positions cannot be lower.';
        }

        $salaryRaw = str_replace(',', '.', trim((string) ($post['salary'] ?? '')));
        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $salaryRaw) || (float) $salaryRaw < self::SALARY_MIN || (float) $salaryRaw > self::SALARY_MAX) {
            $errors['salary'] = 'Salary: between 460 and 99 999 TND.';
        }

        $deadline = trim((string) ($post['deadline'] ?? ''));
        $d = DateTime::createFromFormat('!Y-m-d', $deadline);
        if (!$d || $d->format('Y-m-d') !== $deadline) {
            $errors['deadline'] = 'The deadline must be today or later.';
        } elseif ($deadline < date('Y-m-d') && (!$current || $deadline !== $current->getDeadline())) {
            // create: today or later · update: may keep its old date, but cannot be moved into the past
            $errors['deadline'] = 'The deadline must be today or later.';
        }

        $description = trim((string) ($post['description'] ?? ''));
        if (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Description: 2000 characters maximum.';
        }

        return [$errors, [
            'title' => $title, 'project_id' => $projectId, 'contract_type' => $contract, 'positions' => (int) $positions,
            'salary' => round((float) $salaryRaw, 2), 'deadline' => $deadline, 'description' => $description === '' ? null : $description,
        ]];
    }

    private function projectExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM projects WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    // ==============================================================
    // CREATE
    // ==============================================================
    public function create(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$errors, $c] = $this->validate($post, null);
        if ($errors) {
            return $errors;
        }
        $stmt = $this->db->prepare('INSERT INTO job_offers (title, description, contract_type, positions, salary, deadline, project_id)
                                    VALUES (:title, :description, :contract_type, :positions, :salary, :deadline, :project_id)');
        $stmt->execute($c);
        return [];
    }

    // ==============================================================
    // UPDATE
    // ==============================================================
    public function update(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getOffer($id);
        if (!$current) {
            return ['form' => 'This job offer no longer exists.'];
        }
        [$errors, $c] = $this->validate($post, $current);
        if ($errors) {
            return $errors;
        }
        $stmt = $this->db->prepare('UPDATE job_offers SET title = :title, description = :description, contract_type = :contract_type,
                                    positions = :positions, salary = :salary, deadline = :deadline, project_id = :project_id WHERE id = :id');
        $stmt->execute($c + ['id' => $id]);
        return [];
    }

    // ==============================================================
    // DELETE (applications removed by ON DELETE CASCADE, their CV files removed here)
    // ==============================================================
    public function delete(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        if (!$this->getOffer($id)) {
            return ['form' => 'This job offer no longer exists.'];
        }
        $stmt = $this->db->prepare('SELECT cv_url FROM applications WHERE job_offer_id = :id');
        $stmt->execute(['id' => $id]);
        $files = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $this->db->prepare('DELETE FROM job_offers WHERE id = :id')->execute(['id' => $id]);

        require_once __DIR__ . '/ApplicationController.php';
        foreach ($files as $file) {
            ApplicationController::removeCvFile((string) $file);
        }
        return [];
    }
}
