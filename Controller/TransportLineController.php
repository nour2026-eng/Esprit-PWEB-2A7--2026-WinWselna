<?php
/**
 * Controller/TransportLineController.php — Win Transport, entity 1: transport lines.
 * All the SQL (PDO prepared statements) + server-side validation + business rules of the lines.
 *
 * Business rules:
 *  - name 2–100, departure / arrival 2–120 and different from each other, type and status from the lists,
 *    governorate from the 24 governorates, fare 0.100–100.000 TND, frequency 1–240 minutes (optional)
 *  - a line name is unique inside a governorate (also a UNIQUE key in the database)
 *  - the linked project is optional but must exist
 *  - a SUSPENDED line sells no ticket; suspending a line automatically cancels its upcoming VALID tickets
 *  - changing the fare never changes the price of tickets already sold (total stored at purchase time)
 *  - a line that still has upcoming VALID tickets cannot be deleted (suspend it first);
 *    deleting a line deletes its past / canceled tickets (FK ON DELETE CASCADE)
 */
require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/../Model/TransportLineModel.php';

class TransportLineController extends AuthController
{
    /** Sort whitelist: key from the URL → [label, ORDER BY]. Never SQL coming from the browser. */
    public const SORTS = [
        'newest'    => ['Newest first', 'l.created_at DESC, l.id DESC'],
        'name'      => ['Name A → Z', 'l.name ASC, l.governorate ASC'],
        'fare_asc'  => ['Fare: low to high', 'l.fare ASC, l.name ASC'],
        'fare_desc' => ['Fare: high to low', 'l.fare DESC, l.name ASC'],
        'frequency' => ['Most frequent', 'l.frequency_min IS NULL, l.frequency_min ASC, l.name ASC'],
        'tickets'   => ['Most tickets sold', 'tickets_count DESC, l.name ASC'],
    ];
    public const FARE_MIN = 0.1;
    public const FARE_MAX = 100.0;

    /** Number of tickets canceled by the last update (line suspended) — read by the router for the message. */
    public int $canceledTickets = 0;

    // ==============================================================
    // FILTERS (GET) — every value is cleaned and checked against a whitelist
    // ==============================================================
    public static function readFilters(array $get): array
    {
        $type = (string) ($get['type'] ?? '');
        $status = (string) ($get['status'] ?? '');
        $gov = (string) ($get['gov'] ?? '');
        $sort = (string) ($get['sort'] ?? 'newest');
        return [
            'q'      => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'type'   => isset(TransportLineModel::TYPES[$type]) ? $type : '',
            'status' => isset(TransportLineModel::STATUSES[$status]) ? $status : '',
            'gov'    => in_array($gov, self::GOVERNORATES, true) ? $gov : '',
            'sort'   => isset(self::SORTS[$sort]) ? $sort : 'newest',
        ];
    }

    /** SELECT shared by the list and findLine(): line + project (LEFT JOIN) + ticket figures. */
    private function baseSelect(): string
    {
        return "SELECT l.*, p.title AS project_title,
                       (SELECT COUNT(*) FROM tickets t WHERE t.line_id = l.id) AS tickets_count,
                       (SELECT COUNT(*) FROM tickets t WHERE t.line_id = l.id AND t.status = 'VALID' AND t.travel_date >= CURDATE()) AS upcoming_valid,
                       (SELECT COALESCE(SUM(t.total_price), 0) FROM tickets t WHERE t.line_id = l.id AND t.status IN ('VALID','USED')) AS revenue
                FROM transport_lines l
                LEFT JOIN projects p ON p.id = l.project_id";
    }

    // ==============================================================
    // READ
    // ==============================================================
    /** @return TransportLineModel[] */
    public function getLines(array $f): array
    {
        $sql = $this->baseSelect() . ' WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            // EMULATE_PREPARES is off: one placeholder per position (:q1, :q2…)
            $sql .= ' AND (l.name LIKE :q1 OR l.departure LIKE :q2 OR l.arrival LIKE :q3 OR l.governorate LIKE :q4 OR p.title LIKE :q5)';
            foreach (['q1', 'q2', 'q3', 'q4', 'q5'] as $k) {
                $params[$k] = '%' . $f['q'] . '%';
            }
        }
        if ($f['type'] !== '') {
            $sql .= ' AND l.type = :type';
            $params['type'] = $f['type'];
        }
        if ($f['status'] !== '') {
            $sql .= ' AND l.status = :status';
            $params['status'] = $f['status'];
        }
        if ($f['gov'] !== '') {
            $sql .= ' AND l.governorate = :gov';
            $params['gov'] = $f['gov'];
        }
        $sql .= ' ORDER BY ' . self::SORTS[$f['sort']][1];
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $r) => TransportLineModel::fromArray($r), $stmt->fetchAll());
    }

    public function findLine(int $id): ?TransportLineModel
    {
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE l.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? TransportLineModel::fromArray($row) : null;
    }

    /** Lines for the <select> of the ticket form (id, name, fare, status). */
    public function getLineOptions(): array
    {
        return $this->db->query('SELECT id, name, governorate, fare, status FROM transport_lines ORDER BY name ASC, governorate ASC')->fetchAll();
    }

    /** Projects for the optional "linked project" <select>. */
    public function getProjectOptions(): array
    {
        return $this->db->query('SELECT id, title, governorate FROM projects ORDER BY title ASC')->fetchAll();
    }

    // ==============================================================
    // STATISTICS of the module (back office)
    // ==============================================================
    public function stats(): array
    {
        $byType = array_fill_keys(array_keys(TransportLineModel::TYPES), 0);
        $byStatus = array_fill_keys(array_keys(TransportLineModel::STATUSES), 0);
        foreach ($this->db->query('SELECT type, status, COUNT(*) AS n FROM transport_lines GROUP BY type, status')->fetchAll() as $r) {
            if (isset($byType[$r['type']])) $byType[$r['type']] += (int) $r['n'];
            if (isset($byStatus[$r['status']])) $byStatus[$r['status']] += (int) $r['n'];
        }
        $top = $this->db->query(
            "SELECT l.id, l.name, l.governorate, COALESCE(SUM(t.quantity), 0) AS passengers, COALESCE(SUM(t.total_price), 0) AS revenue
             FROM transport_lines l
             LEFT JOIN tickets t ON t.line_id = l.id AND t.status IN ('VALID','USED')
             GROUP BY l.id, l.name, l.governorate
             HAVING passengers > 0
             ORDER BY revenue DESC, passengers DESC LIMIT 5"
        )->fetchAll();
        return [
            'total'    => array_sum($byType),
            'byType'   => $byType,
            'byStatus' => $byStatus,
            'avgFare'  => (float) $this->db->query('SELECT COALESCE(AVG(fare), 0) FROM transport_lines')->fetchColumn(),
            'top'      => $top,
        ];
    }

    // ==============================================================
    // SERVER-SIDE VALIDATION → [errors (field => message), clean values]
    // ==============================================================
    private function validate(array $post, ?TransportLineModel $current): array
    {
        $errors = [];
        $clean = [
            'name'          => trim((string) ($post['name'] ?? '')),
            'type'          => (string) ($post['type'] ?? ''),
            'departure'     => trim((string) ($post['departure'] ?? '')),
            'arrival'       => trim((string) ($post['arrival'] ?? '')),
            'governorate'   => (string) ($post['governorate'] ?? ''),
            'fare'          => str_replace(',', '.', trim((string) ($post['fare'] ?? ''))),
            'frequency_min' => trim((string) ($post['frequency_min'] ?? '')),
            'status'        => (string) ($post['status'] ?? ''),
            'project_id'    => trim((string) ($post['project_id'] ?? '')),
        ];

        $len = mb_strlen($clean['name']);
        if ($len < 2 || $len > 100) {
            $errors['name'] = 'Line name: 2 to 100 characters.';
        } elseif (!preg_match('/^[\p{L}\d][\p{L}\d .\'\/-]*$/u', $clean['name'])) {
            $errors['name'] = 'Line name: letters, digits, spaces and . \' / - only.';
        }
        if (!isset(TransportLineModel::TYPES[$clean['type']])) {
            $errors['type'] = 'Choose a type from the list.';
        }
        foreach (['departure' => 'Departure', 'arrival' => 'Arrival'] as $f => $label) {
            $l = mb_strlen($clean[$f]);
            if ($l < 2 || $l > 120) {
                $errors[$f] = $label . ': 2 to 120 characters.';
            } elseif (!preg_match('/^[\p{L}\d][\p{L}\d .,\'()\/-]*$/u', $clean[$f])) {
                $errors[$f] = $label . ': letters, digits and simple punctuation only.';
            }
        }
        if (!isset($errors['departure']) && !isset($errors['arrival'])
            && mb_strtolower($clean['departure']) === mb_strtolower($clean['arrival'])) {
            $errors['arrival'] = 'The arrival must be different from the departure.';
        }
        if (!in_array($clean['governorate'], self::GOVERNORATES, true)) {
            $errors['governorate'] = 'Choose a governorate from the list.';
        }
        if (!preg_match('/^\d{1,3}(\.\d{1,3})?$/', $clean['fare']) || (float) $clean['fare'] < self::FARE_MIN || (float) $clean['fare'] > self::FARE_MAX) {
            $errors['fare'] = 'Fare: a price between 0.100 and 100.000 TND (3 decimals maximum).';
        }
        if ($clean['frequency_min'] !== '' && (!ctype_digit($clean['frequency_min']) || (int) $clean['frequency_min'] < 1 || (int) $clean['frequency_min'] > 240)) {
            $errors['frequency_min'] = 'Frequency: a whole number of minutes between 1 and 240 (or empty).';
        }
        if (!isset(TransportLineModel::STATUSES[$clean['status']])) {
            $errors['status'] = 'Choose a status from the list.';
        }
        if ($clean['project_id'] !== '') {
            $stmt = $this->db->prepare('SELECT id FROM projects WHERE id = :id');
            $stmt->execute(['id' => ctype_digit($clean['project_id']) ? (int) $clean['project_id'] : 0]);
            if (!$stmt->fetch()) {
                $errors['project_id'] = 'This project does not exist.';
            }
        }
        // unique name inside a governorate (friendly message before the UNIQUE key of the database)
        if (!isset($errors['name']) && !isset($errors['governorate'])) {
            $stmt = $this->db->prepare('SELECT id FROM transport_lines WHERE name = :n AND governorate = :g AND id <> :id');
            $stmt->execute(['n' => $clean['name'], 'g' => $clean['governorate'], 'id' => $current ? $current->getId() : 0]);
            if ($stmt->fetch()) {
                $errors['name'] = 'A line with this name already exists in ' . $clean['governorate'] . '.';
            }
        }
        return [$errors, $clean];
    }

    /** Builds a model from clean values (used by create and update). */
    private function hydrate(TransportLineModel $line, array $c): TransportLineModel
    {
        $line->setName($c['name']);
        $line->setType($c['type']);
        $line->setDeparture($c['departure']);
        $line->setArrival($c['arrival']);
        $line->setGovernorate($c['governorate']);
        $line->setFare(round((float) $c['fare'], 3));
        $line->setFrequencyMin($c['frequency_min'] === '' ? null : (int) $c['frequency_min']);
        $line->setStatus($c['status']);
        $line->setProjectId($c['project_id'] === '' ? null : (int) $c['project_id']);
        return $line;
    }

    private function params(TransportLineModel $l): array
    {
        return [
            'name' => $l->getName(), 'type' => $l->getType(), 'departure' => $l->getDeparture(), 'arrival' => $l->getArrival(),
            'governorate' => $l->getGovernorate(), 'fare' => $l->getFare(), 'frequency_min' => $l->getFrequencyMin(),
            'status' => $l->getStatus(), 'project_id' => $l->getProjectId(),
        ];
    }

    // ==============================================================
    // CREATE
    // ==============================================================
    public function create(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$errors, $clean] = $this->validate($post, null);
        if ($errors) {
            return $errors;
        }
        $line = $this->hydrate(new TransportLineModel(), $clean);
        $stmt = $this->db->prepare(
            'INSERT INTO transport_lines (name, type, departure, arrival, governorate, fare, frequency_min, status, project_id)
             VALUES (:name, :type, :departure, :arrival, :governorate, :fare, :frequency_min, :status, :project_id)'
        );
        $stmt->execute($this->params($line));
        return [];
    }

    // ==============================================================
    // UPDATE — suspending the line cancels its upcoming VALID tickets
    // ==============================================================
    public function update(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->findLine($id);
        if (!$current) {
            return ['form' => 'This line no longer exists.'];
        }
        [$errors, $clean] = $this->validate($post, $current);
        if ($errors) {
            return $errors;
        }
        $line = $this->hydrate($current, $clean);
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'UPDATE transport_lines SET name = :name, type = :type, departure = :departure, arrival = :arrival,
                 governorate = :governorate, fare = :fare, frequency_min = :frequency_min, status = :status, project_id = :project_id
                 WHERE id = :id'
            );
            $stmt->execute($this->params($line) + ['id' => $id]);
            $this->canceledTickets = 0;
            if ($line->getStatus() === 'SUSPENDED') {
                $stmt = $this->db->prepare("UPDATE tickets SET status = 'CANCELED' WHERE line_id = :id AND status = 'VALID' AND travel_date >= CURDATE()");
                $stmt->execute(['id' => $id]);
                $this->canceledTickets = $stmt->rowCount();
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            return ['form' => 'The line could not be updated. Please try again.'];
        }
        return [];
    }

    // ==============================================================
    // DELETE — blocked while upcoming VALID tickets exist
    // ==============================================================
    public function delete(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $line = $this->findLine($id);
        if (!$line) {
            return ['form' => 'This line no longer exists.'];
        }
        if ($line->getUpcomingValid() > 0) {
            $n = $line->getUpcomingValid();
            return ['form' => 'The line "' . $line->getName() . '" still has ' . $n . ' valid upcoming ticket' . ($n > 1 ? 's' : '')
                . ': suspend it first (this cancels them), then delete it.'];
        }
        $stmt = $this->db->prepare('DELETE FROM transport_lines WHERE id = :id');   // tickets: ON DELETE CASCADE
        $stmt->execute(['id' => $id]);
        return [];
    }
}
