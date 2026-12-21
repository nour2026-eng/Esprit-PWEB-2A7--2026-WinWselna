<?php
/**
 * Controller/TicketController.php — Win Transport, entity 2: tickets (JOIN transport_lines + users).
 * All the SQL (PDO prepared statements) + server-side validation + business rules of the tickets.
 *
 * Business rules:
 *  - a ticket is bought for an existing line that is NOT suspended, for a travel date between today and today + 60 days,
 *    for 1 to 10 passengers; the total price is ALWAYS computed by the server (line fare × quantity)
 *  - each ticket gets a unique random QR code (shown to the agent on board)
 *  - a client holds at most one VALID ticket per line and per travel date (he changes its quantity instead)
 *  - the client sees and manages only HIS tickets; he can change the date / quantity or cancel a ticket only while it is
 *    VALID and its travel date has not passed; he can remove a ticket from his history only once it is CANCELED
 *  - check on board (agent / admin): the QR code must exist, the ticket must be VALID, for TODAY, on a line not suspended
 *    → it becomes USED. A USED ticket can never be used again nor modified.
 *  - admin: can sell a ticket for a client, correct a ticket (canceled → valid only if still in the future), delete it
 */
require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/../Model/TicketModel.php';
require_once __DIR__ . '/../Model/TransportLineModel.php';

class TicketController extends AuthController
{
    /** Sort whitelist: key from the URL → [label, ORDER BY]. */
    public const SORTS = [
        'newest'      => ['Newest purchases', 't.purchased_at DESC, t.id DESC'],
        'travel_asc'  => ['Travel date: soonest', 't.travel_date ASC, t.id ASC'],
        'travel_desc' => ['Travel date: latest', 't.travel_date DESC, t.id DESC'],
        'total_desc'  => ['Highest total', 't.total_price DESC, t.id DESC'],
        'line'        => ['Line A → Z', 'l.name ASC, t.travel_date ASC'],
    ];
    /** Filter on the travel date. */
    public const WHEN = ['today' => 'Travelling today', 'upcoming' => 'Upcoming', 'past' => 'Past'];

    /** QR code of the last ticket created (for the success message). */
    public ?string $lastQr = null;
    /** Text of the last successful check on board (for the success message). */
    public string $checkMessage = '';

    // ==============================================================
    // FILTERS (GET)
    // ==============================================================
    public static function readFilters(array $get): array
    {
        $status = (string) ($get['status'] ?? '');
        $when = (string) ($get['when'] ?? '');
        $sort = (string) ($get['sort'] ?? 'newest');
        $line = (string) ($get['line'] ?? '');
        return [
            'q'      => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'status' => isset(TicketModel::STATUSES[$status]) ? $status : '',
            'when'   => isset(self::WHEN[$when]) ? $when : '',
            'line'   => ctype_digit($line) ? $line : '',
            'sort'   => isset(self::SORTS[$sort]) ? $sort : 'newest',
        ];
    }

    private function baseSelect(): string
    {
        return 'SELECT t.*, l.name AS line_name, l.type AS line_type, l.status AS line_status, l.departure, l.arrival,
                       l.governorate AS line_governorate, l.fare, u.full_name AS user_full_name, u.email AS user_email
                FROM tickets t
                JOIN transport_lines l ON l.id = t.line_id
                JOIN users u ON u.id = t.user_id';
    }

    // ==============================================================
    // READ
    // ==============================================================
    /** @return TicketModel[] — back office list (search + filters + sort) */
    public function getTickets(array $f): array
    {
        $sql = $this->baseSelect() . ' WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (t.qr_code LIKE :q1 OR u.full_name LIKE :q2 OR u.email LIKE :q3 OR l.name LIKE :q4 OR l.departure LIKE :q5 OR l.arrival LIKE :q6)';
            foreach (['q1', 'q2', 'q3', 'q4', 'q5', 'q6'] as $k) {
                $params[$k] = '%' . $f['q'] . '%';
            }
        }
        if ($f['status'] !== '') {
            $sql .= ' AND t.status = :status';
            $params['status'] = $f['status'];
        }
        if ($f['line'] !== '') {
            $sql .= ' AND t.line_id = :line';
            $params['line'] = (int) $f['line'];
        }
        if ($f['when'] === 'today') {
            $sql .= ' AND t.travel_date = CURDATE()';
        } elseif ($f['when'] === 'upcoming') {
            $sql .= ' AND t.travel_date >= CURDATE()';
        } elseif ($f['when'] === 'past') {
            $sql .= ' AND t.travel_date < CURDATE()';
        }
        $sql .= ' ORDER BY ' . self::SORTS[$f['sort']][1];
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $r) => TicketModel::fromArray($r), $stmt->fetchAll());
    }

    /** @return TicketModel[] — tickets of ONE client (front office "My tickets") */
    public function getUserTickets(int $userId): array
    {
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE t.user_id = :u
            ORDER BY (t.status = \'VALID\' AND t.travel_date >= CURDATE()) DESC, t.travel_date ASC, t.id DESC');
        $stmt->execute(['u' => $userId]);
        return array_map(fn(array $r) => TicketModel::fromArray($r), $stmt->fetchAll());
    }

    public function findTicket(int $id): ?TicketModel
    {
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE t.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? TicketModel::fromArray($row) : null;
    }

    /** Clients for the "sell a ticket" <select> of the back office. */
    public function getClientOptions(): array
    {
        return $this->db->query("SELECT id, full_name, email FROM users WHERE role = 'CLIENT' ORDER BY full_name ASC")->fetchAll();
    }

    private function findLineRow(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, name, fare, status FROM transport_lines WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    // ==============================================================
    // STATISTICS of the module (back office)
    // ==============================================================
    public function stats(): array
    {
        $byStatus = array_fill_keys(array_keys(TicketModel::STATUSES), 0);
        foreach ($this->db->query('SELECT status, COUNT(*) AS n FROM tickets GROUP BY status')->fetchAll() as $r) {
            if (isset($byStatus[$r['status']])) $byStatus[$r['status']] = (int) $r['n'];
        }
        // tickets sold per month (last 6 months, empty months included) — canceled ones excluded
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $months[date('Y-m', strtotime("first day of -$i month"))] = ['tickets' => 0, 'revenue' => 0.0];
        }
        foreach ($this->db->query(
            "SELECT DATE_FORMAT(purchased_at, '%Y-%m') AS m, COUNT(*) AS n, SUM(total_price) AS r FROM tickets
             WHERE status IN ('VALID','USED') AND purchased_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
             GROUP BY m"
        )->fetchAll() as $r) {
            if (isset($months[$r['m']])) {
                $months[$r['m']] = ['tickets' => (int) $r['n'], 'revenue' => (float) $r['r']];
            }
        }
        $q = fn(string $sql) => $this->db->query($sql)->fetchColumn();
        return [
            'total'      => array_sum($byStatus),
            'byStatus'   => $byStatus,
            'revenue'    => (float) $q("SELECT COALESCE(SUM(total_price), 0) FROM tickets WHERE status IN ('VALID','USED')"),
            'passengers' => (int) $q("SELECT COALESCE(SUM(quantity), 0) FROM tickets WHERE status IN ('VALID','USED')"),
            'today'      => (int) $q("SELECT COUNT(*) FROM tickets WHERE travel_date = CURDATE() AND status IN ('VALID','USED')"),
            'todayUsed'  => (int) $q("SELECT COUNT(*) FROM tickets WHERE travel_date = CURDATE() AND status = 'USED'"),
            'perMonth'   => $months,
        ];
    }

    // ==============================================================
    // SERVER-SIDE VALIDATION
    // ==============================================================
    /** True if $d is a real date written YYYY-MM-DD. */
    private function validDate(string $d): bool
    {
        $dt = DateTime::createFromFormat('!Y-m-d', $d);
        return $dt !== false && $dt->format('Y-m-d') === $d;
    }

    /**
     * Validates line / travel date / quantity. $requireFuture = the ticket will be VALID (date in the sale window,
     * line not suspended). Returns [errors, clean values, line row].
     */
    private function validate(array $post, bool $requireFuture, int $userId, int $ignoreId = 0): array
    {
        $errors = [];
        $clean = [
            'line_id'     => trim((string) ($post['line_id'] ?? '')),
            'travel_date' => trim((string) ($post['travel_date'] ?? '')),
            'quantity'    => trim((string) ($post['quantity'] ?? '')),
        ];
        $line = ctype_digit($clean['line_id']) ? $this->findLineRow((int) $clean['line_id']) : null;
        if (!$line) {
            $errors['line_id'] = 'Choose an existing line.';
        } elseif ($requireFuture && $line['status'] === 'SUSPENDED') {
            $errors['line_id'] = 'The line "' . $line['name'] . '" is suspended: no ticket can be sold for it.';
        }
        if (!$this->validDate($clean['travel_date'])) {
            $errors['travel_date'] = 'Choose a valid travel date.';
        } elseif ($requireFuture) {
            $max = date('Y-m-d', strtotime('+' . TicketModel::SALE_WINDOW_DAYS . ' days'));
            if ($clean['travel_date'] < date('Y-m-d')) {
                $errors['travel_date'] = 'The travel date cannot be in the past.';
            } elseif ($clean['travel_date'] > $max) {
                $errors['travel_date'] = 'Tickets are sold at most ' . TicketModel::SALE_WINDOW_DAYS . ' days in advance (until ' . date('d M Y', strtotime($max)) . ').';
            }
        }
        if (!ctype_digit($clean['quantity']) || (int) $clean['quantity'] < 1 || (int) $clean['quantity'] > TicketModel::MAX_QUANTITY) {
            $errors['quantity'] = 'Quantity: a whole number of passengers between 1 and ' . TicketModel::MAX_QUANTITY . '.';
        }
        // one VALID ticket per client, per line and per day
        if (!$errors && $requireFuture && $userId > 0) {
            $stmt = $this->db->prepare("SELECT id FROM tickets WHERE user_id = :u AND line_id = :l AND travel_date = :d AND status = 'VALID' AND id <> :id");
            $stmt->execute(['u' => $userId, 'l' => (int) $clean['line_id'], 'd' => $clean['travel_date'], 'id' => $ignoreId]);
            if ($stmt->fetch()) {
                $errors['travel_date'] = 'There is already a valid ticket on this line for this date: change its quantity instead.';
            }
        }
        return [$errors, $clean, $line];
    }

    /**
     * What the QR code of a ticket contains: the link of the agent space with the ticket code
     * (…?action=agent&ticket=WW-…#t-tickets). The agent's scanner reads the code from it; a phone camera opens it.
     * Set APP_URL (Config/secrets.php) to the address of the PC so that a phone can open it.
     */
    public static function qrUrl(string $code): string
    {
        return absoluteUrl('agent', ['ticket' => $code]) . '#t-tickets';
    }

    /** Random, unique QR code, e.g. WW-3F9A1C7B20 */
    private function newQrCode(): string
    {
        $check = $this->db->prepare('SELECT id FROM tickets WHERE qr_code = :c');
        do {
            $code = 'WW-' . strtoupper(bin2hex(random_bytes(5)));
            $check->execute(['c' => $code]);
        } while ($check->fetch());
        return $code;
    }

    private function insert(int $userId, array $clean, array $line): void
    {
        $qty = (int) $clean['quantity'];
        $this->lastQr = $this->newQrCode();
        $stmt = $this->db->prepare(
            'INSERT INTO tickets (qr_code, travel_date, quantity, total_price, status, line_id, user_id)
             VALUES (:qr, :d, :q, :total, \'VALID\', :l, :u)'
        );
        $stmt->execute([
            'qr' => $this->lastQr, 'd' => $clean['travel_date'], 'q' => $qty,
            'total' => round((float) $line['fare'] * $qty, 3),       // computed by the server, never sent by the browser
            'l' => (int) $line['id'], 'u' => $userId,
        ]);
    }

    // ==============================================================
    // CLIENT (front office) — buy / change / cancel / remove HIS tickets
    // ==============================================================
    public function buy(int $userId, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$errors, $clean, $line] = $this->validate($post, true, $userId);
        if ($errors) {
            return $errors;
        }
        $this->insert($userId, $clean, $line);
        return [];
    }

    /** Ticket of this client, or null (ownership check: a client never touches another client's ticket). */
    private function ownTicket(int $userId, int $id): ?TicketModel
    {
        $t = $this->findTicket($id);
        return ($t && $t->getUserId() === $userId) ? $t : null;
    }

    public function clientUpdate(int $userId, int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $t = $this->ownTicket($userId, $id);
        if (!$t) {
            return ['form' => 'This ticket does not exist.'];
        }
        if (!$t->isEditable()) {
            return ['form' => 'Only a valid ticket whose travel date has not passed can be changed.'];
        }
        $post['line_id'] = (string) $t->getLineId();               // the line of a ticket never changes for the client
        [$errors, $clean, $line] = $this->validate($post, true, $userId, $id);
        if ($errors) {
            return $errors;
        }
        $qty = (int) $clean['quantity'];
        $stmt = $this->db->prepare('UPDATE tickets SET travel_date = :d, quantity = :q, total_price = :total WHERE id = :id');
        $stmt->execute(['d' => $clean['travel_date'], 'q' => $qty, 'total' => round((float) $line['fare'] * $qty, 3), 'id' => $id]);
        return [];
    }

    public function clientCancel(int $userId, int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $t = $this->ownTicket($userId, $id);
        if (!$t) {
            return ['form' => 'This ticket does not exist.'];
        }
        if (!$t->isEditable()) {
            return ['form' => 'Only a valid ticket whose travel date has not passed can be canceled.'];
        }
        $stmt = $this->db->prepare("UPDATE tickets SET status = 'CANCELED' WHERE id = :id AND status = 'VALID'");
        $stmt->execute(['id' => $id]);
        return [];
    }

    public function clientDelete(int $userId, int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $t = $this->ownTicket($userId, $id);
        if (!$t) {
            return ['form' => 'This ticket does not exist.'];
        }
        if (!$t->isDeletableByClient()) {
            return ['form' => 'Only a canceled ticket can be removed from your history.'];
        }
        $stmt = $this->db->prepare('DELETE FROM tickets WHERE id = :id AND user_id = :u');
        $stmt->execute(['id' => $id, 'u' => $userId]);
        return [];
    }

    // ==============================================================
    // ADMIN (back office) — sell for a client / correct / delete
    // ==============================================================
    public function adminCreate(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $userId = ctype_digit((string) ($post['user_id'] ?? '')) ? (int) $post['user_id'] : 0;
        $stmt = $this->db->prepare("SELECT id FROM users WHERE id = :id AND role = 'CLIENT'");
        $stmt->execute(['id' => $userId]);
        $clientOk = (bool) $stmt->fetch();
        [$errors, $clean, $line] = $this->validate($post, true, $clientOk ? $userId : 0);
        if (!$clientOk) {
            $errors['user_id'] = 'Choose an existing client.';
        }
        if ($errors) {
            return $errors;
        }
        $this->insert($userId, $clean, $line);
        return [];
    }

    public function adminUpdate(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $t = $this->findTicket($id);
        if (!$t) {
            return ['form' => 'This ticket no longer exists.'];
        }
        if ($t->getStatus() === 'USED') {
            return ['form' => 'A used ticket has already been checked on board: it cannot be modified.'];
        }
        $status = (string) ($post['status'] ?? '');
        if (!isset(TicketModel::STATUSES[$status])) {
            return ['status' => 'Choose a status from the list.'];
        }
        $becomesValid = $status === 'VALID';
        // a canceled ticket becomes valid again only for a future date on a running line (same rules as a purchase)
        [$errors, $clean, $line] = $this->validate($post, $becomesValid, $becomesValid ? $t->getUserId() : 0, $id);
        if ($errors) {
            return $errors;
        }
        $qty = (int) $clean['quantity'];
        // price recomputed only if the line or the quantity changes (a later fare change does not touch sold tickets)
        $total = ((int) $line['id'] !== $t->getLineId() || $qty !== $t->getQuantity())
            ? round((float) $line['fare'] * $qty, 3) : $t->getTotalPrice();
        $stmt = $this->db->prepare('UPDATE tickets SET line_id = :l, travel_date = :d, quantity = :q, total_price = :total, status = :s WHERE id = :id');
        $stmt->execute(['l' => (int) $line['id'], 'd' => $clean['travel_date'], 'q' => $qty, 'total' => $total, 's' => $status, 'id' => $id]);
        return [];
    }

    public function adminDelete(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        if (!$this->findTicket($id)) {
            return ['form' => 'This ticket no longer exists.'];
        }
        $stmt = $this->db->prepare('DELETE FROM tickets WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return [];
    }

    // ==============================================================
    // CHECK ON BOARD (agent + admin): QR code → USED
    // ==============================================================
    public function checkQr(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $code = strtoupper(preg_replace('/\s+/', '', (string) ($post['qr_code'] ?? '')));
        if (!preg_match('/^WW-[0-9A-F]{10}$/', $code)) {
            return ['qr_code' => 'Invalid QR code: it looks like WW- followed by 10 characters (0-9, A-F).'];
        }
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE t.qr_code = :c');
        $stmt->execute(['c' => $code]);
        $row = $stmt->fetch();
        if (!$row) {
            return ['qr_code' => 'No ticket has the code ' . $code . '.'];
        }
        $t = TicketModel::fromArray($row);
        if ($t->getStatus() === 'USED') {
            return ['qr_code' => 'Ticket ' . $code . ' has ALREADY been used: it cannot be used twice.'];
        }
        if ($t->getStatus() === 'CANCELED') {
            return ['qr_code' => 'Ticket ' . $code . ' was canceled: it is not valid.'];
        }
        if (!$t->isToday()) {
            return ['qr_code' => 'Ticket ' . $code . ' is valid for ' . date('d M Y', strtotime($t->getTravelDate())) . ', not for today.'];
        }
        if ($t->getLineStatus() === 'SUSPENDED') {
            return ['qr_code' => 'The line ' . $t->getLineName() . ' is suspended.'];
        }
        $stmt = $this->db->prepare("UPDATE tickets SET status = 'USED' WHERE id = :id AND status = 'VALID'");
        $stmt->execute(['id' => $t->getId()]);
        if ($stmt->rowCount() !== 1) {
            return ['qr_code' => 'Ticket ' . $code . ' has just been used by someone else.'];
        }
        $this->checkMessage = 'Ticket ' . $code . ' is valid: ' . $t->getQuantity() . ' passenger' . ($t->getQuantity() > 1 ? 's' : '')
            . ' on ' . $t->getLineName() . ' (' . $t->getUserFullName() . '). It is now marked as used.';
        return [];
    }
}
