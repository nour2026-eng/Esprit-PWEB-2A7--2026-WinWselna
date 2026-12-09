<?php
/**
 * Controller/ResponseController.php — Win Safe, entity 2 (responses): the answers of the agents
 * (agent space, website) and of the administrators (back office) to the reclamations.
 * All SQL = prepared statements; ORDER BY comes from a whitelist.
 *
 * Business rules:
 *  - only an AGENT (agent space) or an ADMIN (back office) writes a response; message 10 to 1000 characters
 *  - the author chooses the new status of the reclamation: In progress or Done
 *  - the FIRST response moves a Sent reclamation to In progress automatically
 *  - no new response on a Done reclamation (an admin reopens it first)
 *  - an agent edits / deletes only HIS responses, and only while the reclamation is not Done
 *  - deleting the last response sends the reclamation back to Sent (Done needs at least one response)
 *  - the status change and the response are saved together (transaction)
 */
require_once __DIR__ . '/AuthController.php';
require_once dirname(__DIR__) . '/Model/ResponseModel.php';
require_once dirname(__DIR__) . '/Model/ReclamationModel.php';

class ResponseController extends AuthController
{
    public const MSG_MIN = 10;
    public const MSG_MAX = 1000;
    public const NEXT_STATUSES = ['ONGOING' => 'In progress', 'DONE' => 'Done'];

    public const SORTS = [
        'newest'      => ['Newest first',      's.created_at DESC, s.id DESC'],
        'oldest'      => ['Oldest first',      's.created_at ASC, s.id ASC'],
        'reclamation' => ['By reclamation',    's.reclamation_id DESC, s.created_at ASC'],
        'author'      => ['Author A → Z',      'a.full_name IS NULL, a.full_name ASC, s.created_at DESC'],
    ];

    private const SELECT = 'SELECT s.*, a.full_name AS agent_name, a.role AS agent_role,
        r.type AS reclamation_type, r.location AS reclamation_location, r.status AS reclamation_status, c.full_name AS client_name
        FROM responses s
        JOIN reclamations r ON r.id = s.reclamation_id
        JOIN users c ON c.id = r.user_id
        LEFT JOIN users a ON a.id = s.agent_id';

    // ==============================================================
    // READ
    // ==============================================================
    public static function readFilters(array $get): array
    {
        $f = [
            'q'           => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'reclamation' => (string) ($get['reclamation'] ?? ''),
            'status'      => (string) ($get['status'] ?? ''),
            'author'      => (string) ($get['author'] ?? ''),
            'sort'        => (string) ($get['sort'] ?? 'newest'),
        ];
        if (!ctype_digit($f['reclamation'])) $f['reclamation'] = '';
        if (!isset(ReclamationModel::STATUSES[$f['status']])) $f['status'] = '';
        if (!ctype_digit($f['author'])) $f['author'] = '';
        if (!isset(self::SORTS[$f['sort']])) $f['sort'] = 'newest';
        return $f;
    }

    /** @return ResponseModel[] */
    public function getResponses(array $f): array
    {
        $sql = self::SELECT . ' WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (s.message LIKE :q1 OR a.full_name LIKE :q2 OR c.full_name LIKE :q3 OR r.location LIKE :q4)';
            $params['q1'] = $params['q2'] = $params['q3'] = $params['q4'] = '%' . $f['q'] . '%';
        }
        if ($f['reclamation'] !== '') {
            $sql .= ' AND s.reclamation_id = :rid';
            $params['rid'] = (int) $f['reclamation'];
        }
        if ($f['status'] !== '') {
            $sql .= ' AND r.status = :st';
            $params['st'] = $f['status'];
        }
        if ($f['author'] !== '') {
            $sql .= ' AND s.agent_id = :au';
            $params['au'] = (int) $f['author'];
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY ' . self::SORTS[$f['sort']][1]);
        $stmt->execute($params);
        return array_map(fn($r) => ResponseModel::fromArray($r), $stmt->fetchAll());
    }

    public function getById(int $id): ?ResponseModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE s.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? ResponseModel::fromArray($row) : null;
    }

    /**
     * Responses of several reclamations at once, oldest first (conversation thread under each reclamation).
     * @return array<int, ResponseModel[]> reclamation id => responses
     */
    public function threadsFor(array $reclamationIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $reclamationIds)));
        if (!$ids) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));       // one "?" per id, values bound below
        $stmt = $this->db->prepare(self::SELECT . " WHERE s.reclamation_id IN ($marks) ORDER BY s.created_at ASC, s.id ASC");
        $stmt->execute($ids);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['reclamation_id']][] = ResponseModel::fromArray($row);
        }
        return $out;
    }

    /** Authors of responses (agents and admins) for the filter of the back office. */
    public function getAuthors(): array
    {
        return $this->db->query("SELECT DISTINCT a.id, a.full_name, a.role FROM responses s JOIN users a ON a.id = s.agent_id ORDER BY a.full_name")->fetchAll();
    }

    /** Reclamations that can still receive a response (not Done) for the select of the back-office form. */
    public function getOpenReclamations(): array
    {
        return $this->db->query("SELECT r.id, r.type, r.location, r.status, u.full_name AS client FROM reclamations r
                                 JOIN users u ON u.id = r.user_id WHERE r.status <> 'DONE'
                                 ORDER BY FIELD(r.type, 'SOS', 'INCIDENT', 'DAMAGE'), r.created_at ASC")->fetchAll();
    }

    // ==============================================================
    // VALIDATION
    // ==============================================================
    private function validateMessage(array $post): array
    {
        $m = trim((string) ($post['message'] ?? ''));
        $len = mb_strlen($m);
        return [$len < self::MSG_MIN || $len > self::MSG_MAX ? 'Message: ' . self::MSG_MIN . ' to ' . self::MSG_MAX . ' characters.' : '', $m];
    }

    private function reclamationRow(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, status FROM reclamations WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Agents change only their own responses; admins change any. */
    private function canChange(ResponseModel $r, int $userId, string $role): bool
    {
        return $role === 'ADMIN' || ($role === 'AGENT' && $r->getAgentId() === $userId);
    }

    // ==============================================================
    // CREATE (agent space or back office)
    // ==============================================================
    public function create(array $post, int $authorId): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $errors = [];
        $rec = $this->reclamationRow((int) ($post['reclamation_id'] ?? 0));
        if (!$rec) {
            $errors['reclamation_id'] = 'Choose an existing reclamation.';
        } elseif ($rec['status'] === 'DONE') {
            $errors['reclamation_id'] = 'This reclamation is already Done: it cannot receive a new response.';
        }
        [$msgErr, $message] = $this->validateMessage($post);
        if ($msgErr !== '') {
            $errors['message'] = $msgErr;
        }
        $status = (string) ($post['status'] ?? '');
        if (!isset(self::NEXT_STATUSES[$status])) {
            $errors['status'] = 'Choose the new status: In progress or Done.';
        }
        if ($errors) {
            return $errors;
        }
        // response + new status together: both saved or none
        $this->db->beginTransaction();
        try {
            $this->db->prepare('INSERT INTO responses (message, reclamation_id, agent_id) VALUES (:m, :r, :a)')
                     ->execute(['m' => $message, 'r' => (int) $rec['id'], 'a' => $authorId]);
            // a response exists now: Sent → In progress (first response), or Done if the author closes it
            $this->db->prepare('UPDATE reclamations SET status = :s WHERE id = :id')->execute(['s' => $status, 'id' => (int) $rec['id']]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            return ['form' => 'The response could not be saved. Please try again.'];
        }
        return [];
    }

    // ==============================================================
    // UPDATE / DELETE (author agent, or admin)
    // ==============================================================
    public function update(int $id, array $post, int $userId, string $role): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getById($id);
        if (!$current || !$this->canChange($current, $userId, $role)) {
            return ['form' => 'You can only change your own responses.'];
        }
        if (!$current->isEditable()) {
            return ['form' => 'This reclamation is Done: its responses can no longer be changed.'];
        }
        [$msgErr, $message] = $this->validateMessage($post);
        if ($msgErr !== '') {
            return ['message' => $msgErr];
        }
        $this->db->prepare('UPDATE responses SET message = :m WHERE id = :id')->execute(['m' => $message, 'id' => $id]);
        return [];
    }

    public function delete(int $id, array $post, int $userId, string $role): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getById($id);
        if (!$current || !$this->canChange($current, $userId, $role)) {
            return ['form' => 'You can only delete your own responses.'];
        }
        if ($role !== 'ADMIN' && !$current->isEditable()) {
            return ['form' => 'This reclamation is Done: its responses can no longer be deleted.'];
        }
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM responses WHERE id = :id')->execute(['id' => $id]);
            // no response left → back to Sent (Done and In progress both need a response)
            $this->db->prepare("UPDATE reclamations SET status = 'SENT'
                                WHERE id = :id AND NOT EXISTS (SELECT 1 FROM responses WHERE reclamation_id = :id2)")
                     ->execute(['id' => $current->getReclamationId(), 'id2' => $current->getReclamationId()]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            return ['form' => 'The response could not be deleted. Please try again.'];
        }
        return [];
    }
}
