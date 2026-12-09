<?php
/**
 * Controller/MilestoneController.php — Win Projects, entity 2 (milestones, joined with projects).
 *
 * Business rules:
 *  - a milestone belongs to an existing project; its due date must stay inside the project's dates
 *    (start date ≤ due date ≤ planned end, when those dates are set)
 *  - after every create / update / delete / "done" change, the project's progress is recalculated
 *  - ADMIN: full CRUD in the back office · AGENT: marks a milestone as done from the agent space
 */
require_once __DIR__ . '/ProjectController.php';
require_once dirname(__DIR__) . '/Model/MilestoneModel.php';

class MilestoneController extends AuthController
{
    public const SORTS = [
        'due'     => ['Due date: soonest',  'm.due_date ASC, m.id ASC'],
        'due_d'   => ['Due date: latest',   'm.due_date DESC, m.id DESC'],
        'newest'  => ['Newest first',       'm.created_at DESC, m.id DESC'],
        'title'   => ['Title A → Z',        'm.title ASC'],
        'project' => ['Project A → Z',      'p.title ASC, m.due_date ASC'],
    ];
    public const STATES = ['todo' => 'To do', 'late' => 'Late', 'done' => 'Done'];

    private const SELECT = 'SELECT m.*, p.title AS project_title, p.governorate AS project_governorate
                            FROM milestones m JOIN projects p ON p.id = m.project_id';

    private ProjectController $projects;

    public function __construct()
    {
        parent::__construct();
        $this->projects = new ProjectController();
    }

    // ==============================================================
    // READ
    // ==============================================================
    public static function readFilters(array $get): array
    {
        $f = [
            'q'       => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'project' => (string) ($get['project'] ?? ''),
            'state'   => (string) ($get['state'] ?? ''),
            'sort'    => (string) ($get['sort'] ?? 'due'),
        ];
        if (!preg_match('/^[1-9]\d{0,9}$/', $f['project'])) $f['project'] = '';
        if (!isset(self::STATES[$f['state']])) $f['state'] = '';
        if (!isset(self::SORTS[$f['sort']])) $f['sort'] = 'due';
        return $f;
    }

    /** @return MilestoneModel[] */
    public function getMilestones(array $f): array
    {
        $sql = self::SELECT . ' WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (m.title LIKE :q1 OR p.title LIKE :q2)';
            $params['q1'] = $params['q2'] = '%' . $f['q'] . '%';
        }
        if ($f['project'] !== '') {
            $sql .= ' AND m.project_id = :pid';
            $params['pid'] = (int) $f['project'];
        }
        if ($f['state'] === 'done') {
            $sql .= ' AND m.is_done = 1';
        } elseif ($f['state'] === 'todo') {
            $sql .= ' AND m.is_done = 0 AND m.due_date >= CURDATE()';
        } elseif ($f['state'] === 'late') {
            $sql .= ' AND m.is_done = 0 AND m.due_date < CURDATE()';
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY ' . self::SORTS[$f['sort']][1]);
        $stmt->execute($params);
        return array_map(fn($r) => MilestoneModel::fromArray($r), $stmt->fetchAll());
    }

    /** @return MilestoneModel[] milestones of one project, in date order (public project page, PDF sheet) */
    public function getForProject(int $projectId): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE m.project_id = :id ORDER BY m.due_date ASC, m.id ASC');
        $stmt->execute(['id' => $projectId]);
        return array_map(fn($r) => MilestoneModel::fromArray($r), $stmt->fetchAll());
    }

    public function getMilestone(int $id): ?MilestoneModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE m.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? MilestoneModel::fromArray($row) : null;
    }

    // ==============================================================
    // VALIDATION
    // ==============================================================
    private function validate(array $post): array
    {
        $errors = [];
        $c = [
            'title'      => trim((string) ($post['title'] ?? '')),
            'project_id' => (string) ($post['project_id'] ?? ''),
            'due_date'   => trim((string) ($post['due_date'] ?? '')),
            'is_done'    => !empty($post['is_done']) ? 1 : 0,
        ];
        $len = mb_strlen($c['title']);
        if ($len < 5 || $len > 150) {
            $errors['title'] = 'Title: 5 to 150 characters.';
        }
        $project = preg_match('/^[1-9]\d{0,9}$/', $c['project_id']) ? $this->projects->getProject((int) $c['project_id']) : null;
        if (!$project) {
            $errors['project_id'] = 'Choose an existing project.';
        }
        if (!ProjectController::validDate($c['due_date'])) {
            $errors['due_date'] = 'Due date: choose a valid date.';
        } elseif ($project) {
            if ($project->getStartDate() && $c['due_date'] < $project->getStartDate()) {
                $errors['due_date'] = 'The due date cannot be before the project start (' . date('d M Y', strtotime($project->getStartDate())) . ').';
            } elseif ($project->getPlannedEnd() && $c['due_date'] > $project->getPlannedEnd()) {
                $errors['due_date'] = 'The due date cannot be after the project planned end (' . date('d M Y', strtotime($project->getPlannedEnd())) . ').';
            }
        }
        return [$errors, $c];
    }

    // ==============================================================
    // CREATE / UPDATE / DELETE (ADMIN)
    // ==============================================================
    public function create(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$errors, $c] = $this->validate($post);
        if ($errors) {
            return $errors;
        }
        $this->db->prepare('INSERT INTO milestones (title, due_date, is_done, project_id) VALUES (:t, :d, :done, :p)')
                 ->execute(['t' => $c['title'], 'd' => $c['due_date'], 'done' => $c['is_done'], 'p' => (int) $c['project_id']]);
        $this->projects->recalcProgress((int) $c['project_id']);
        return [];
    }

    public function update(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getMilestone($id);
        if (!$current) {
            return ['form' => 'This milestone no longer exists.'];
        }
        [$errors, $c] = $this->validate($post);
        if ($errors) {
            return $errors;
        }
        $this->db->prepare('UPDATE milestones SET title = :t, due_date = :d, is_done = :done, project_id = :p WHERE id = :id')
                 ->execute(['t' => $c['title'], 'd' => $c['due_date'], 'done' => $c['is_done'], 'p' => (int) $c['project_id'], 'id' => $id]);
        $this->projects->recalcProgress((int) $c['project_id']);
        if ($current->getProjectId() !== (int) $c['project_id']) {
            $this->projects->recalcProgress($current->getProjectId());    // moved to another project
        }
        return [];
    }

    public function delete(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getMilestone($id);
        if (!$current) {
            return ['form' => 'This milestone no longer exists.'];
        }
        $this->db->prepare('DELETE FROM milestones WHERE id = :id')->execute(['id' => $id]);
        $this->projects->recalcProgress($current->getProjectId());
        return [];
    }

    /** Done / not done (ADMIN toggle in the table, AGENT "Mark as done" in the agent space). */
    public function setDone(int $id, bool $done, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getMilestone($id);
        if (!$current) {
            return ['form' => 'This milestone no longer exists.'];
        }
        $this->db->prepare('UPDATE milestones SET is_done = :d WHERE id = :id')->execute(['d' => $done ? 1 : 0, 'id' => $id]);
        $this->projects->recalcProgress($current->getProjectId());
        return [];
    }
}
