<?php
/**
 * Controller/ParticipationController.php — Win Event, entity 2: Participation (JOIN ON participations.event_id).
 * Business logic + data access (PDO, prepared statements only). Never renders a page itself.
 *
 * CRUD: Create (registration form) and Delete (cancel) = the CLIENT, on his own registrations
 *       Update (confirm attendance) = ADMIN · Read = the client (his own) and the ADMIN (all).
 *
 * Business rules:
 *  R9   only a scheduled event that has not started can be joined
 *  R10  registrations close 1 hour before the start
 *  R11  one registration per citizen and per event (UNIQUE event_id + user_id; a canceled one is reactivated)
 *  R12  « Check capacity » (use case include): the group (citizen + guests) gets places only if they all fit
 *  R13  a citizen cancels only HIS OWN registration, and only before the event starts
 *  R14  attendance is confirmed only for a registered (ACTIVE) citizen, from 2 hours before the start (check-in)
 *  R15  registration form: valid Tunisian phone, note ≤ 500 characters, at most 3 guests,
 *       each guest has a valid name, optional valid email / phone, no duplicate guest, not yourself,
 *       a guest is not already registered to the event, and the group is never bigger than the event
 *  A3   full event → the group joins a WAITING LIST (position shown); when places are freed
 *       (cancellation or bigger capacity) the first group of the list gets them if it fits (strict FIFO)
 *  A4   schedule conflict: a citizen cannot be registered to two events less than 2 hours apart
 *  A5   no overbooking even with simultaneous clicks: the event row is locked (SELECT … FOR UPDATE)
 *       inside a transaction while the places are counted
 *  A6   CSV export of the participant list of an event (sign-in sheet, guests included)
 *  A7   registering accepts the invitations received for this event (InvitationController)
 *  A8   automatic WAITING LIST with notification: the group that gets the freed places is notified (site + mail with ticket + SMS)
 *  A9   QR TICKET: every registration gets a secret ticket code (QR code, PDF); scanning it at the entrance
 *       fills « Confirm attendance »: valid ticket, right event, check-in window, never twice (checkIn)
 *  A10  CERTIFICATE of participation (PDF) only for a citizen whose attendance was confirmed
 *  A11  mail + SMS of confirmation at registration + automatic REMINDER (mail + SMS) 24 h before the event, sent once
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Model/ParticipationModel.php';
require_once __DIR__ . '/../Model/GuestModel.php';
require_once __DIR__ . '/event/EventNotifier.php';
require_once __DIR__ . '/PointsController.php';

class ParticipationController
{
    private PDO $db;

    public const CLOSE_HOURS_BEFORE = 1;     // R10
    public const CONFLICT_MINUTES = 120;     // A4

    public function __construct()
    {
        $this->db = Database::getConnexion();
    }

    // ==============================================================
    // READ (JOIN ON participations.event_id + participations.user_id)
    // ==============================================================
    /** Position in the waiting list (1 = next group to get places), 0 when not waiting. */
    private function waitPositionSql(): string
    {
        return "CASE WHEN p.status = 'WAITLIST' THEN (SELECT COUNT(*) FROM participations w
                   WHERE w.event_id = p.event_id AND w.status = 'WAITLIST'
                     AND (w.registered_at < p.registered_at OR (w.registered_at = p.registered_at AND w.id <= p.id)))
                ELSE 0 END";
    }

    private function baseSelect(): string
    {
        return 'SELECT p.*, e.title AS event_title, e.event_date, e.place AS event_place, e.status AS event_status,
                       u.full_name AS user_name, u.email AS user_email, u.phone AS user_phone,
                       ' . $this->waitPositionSql() . ' AS wait_position
                FROM participations p
                JOIN events e ON e.id = p.event_id
                JOIN users u ON u.id = p.user_id';
    }

    /** Runs a SELECT on participations and attaches the guests of each one (one extra query). */
    private function fetchWithGuests(string $sql, array $params): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $list = array_map([ParticipationModel::class, 'fromArray'], $stmt->fetchAll());
        if ($list) {
            $ids = array_map(fn($p) => $p->getId(), $list);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $g = $this->db->prepare("SELECT * FROM participation_guests WHERE participation_id IN ($in) ORDER BY id");
            $g->execute($ids);
            $byParticipation = [];
            foreach ($g->fetchAll() as $row) {
                $byParticipation[(int) $row['participation_id']][] = GuestModel::fromArray($row);
            }
            foreach ($list as $p) {
                $p->setGuests($byParticipation[$p->getId()] ?? []);
            }
        }
        return $list;
    }

    /**
     * Back office list. Filters: event_id, status, q (citizen name / email, or guest name)
     * @return ParticipationModel[]
     */
    public function getParticipations(array $filters = []): array
    {
        $where = [];
        $params = [];
        if (!empty($filters['event_id'])) {
            $where[] = 'p.event_id = :event';
            $params['event'] = (int) $filters['event_id'];
        }
        if (isset(ParticipationModel::STATUSES[$filters['status'] ?? ''])) {
            $where[] = 'p.status = :status';
            $params['status'] = $filters['status'];
        }
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(u.full_name LIKE :q OR u.email LIKE :q2
                         OR EXISTS (SELECT 1 FROM participation_guests g WHERE g.participation_id = p.id AND g.full_name LIKE :q3))';
            $params['q'] = $params['q2'] = $params['q3'] = '%' . $q . '%';
        }
        $sql = $this->baseSelect() . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY e.event_date DESC, FIELD(p.status, "ACTIVE", "WAITLIST", "CANCELED"), p.registered_at ASC';
        return $this->fetchWithGuests($sql, $params);
    }

    /** "View my registrations" (client). @return ParticipationModel[] */
    public function getForUser(int $userId): array
    {
        return $this->fetchWithGuests($this->baseSelect() . ' WHERE p.user_id = :u ORDER BY e.event_date >= NOW() DESC, e.event_date ASC', ['u' => $userId]);
    }

    public function findById(int $id): ?ParticipationModel
    {
        $list = $this->fetchWithGuests($this->baseSelect() . ' WHERE p.id = :id', ['id' => $id]);
        return $list[0] ?? null;
    }

    // ==============================================================
    // VALIDATION of the registration form (R15)
    // ==============================================================
    private static function validPhone(string $phone): bool
    {
        return (bool) preg_match('/^(\+216)?[2-9]\d{7}$/', preg_replace('/\s+/', '', $phone));
    }

    /**
     * @return array [errors (field => message), clean values: phone, note, needs_access, guests (list of [name, email, phone])]
     */
    public function validateForm(array $post, UserModel $user, int $eventId): array
    {
        $errors = [];
        $clean = [
            'phone'        => preg_replace('/\s+/', '', (string) ($post['phone'] ?? '')),
            'note'         => trim((string) ($post['note'] ?? '')),
            'needs_access' => !empty($post['needs_access']),
            'guests'       => [],
        ];
        if (!self::validPhone($clean['phone'])) {
            $errors['phone'] = 'Enter a valid Tunisian phone number (8 digits).';
        }
        if (mb_strlen($clean['note']) > 500) {
            $errors['note'] = 'Your message cannot exceed 500 characters.';
        }

        // guests: rows with at least one filled field are kept
        $names = (array) ($post['guest_name'] ?? []);
        $emails = (array) ($post['guest_email'] ?? []);
        $phones = (array) ($post['guest_phone'] ?? []);
        $seen = [];
        $rows = 0;
        foreach ($names as $i => $name) {
            $g = ['name' => trim((string) $name), 'email' => mb_strtolower(trim((string) ($emails[$i] ?? ''))),
                  'phone' => preg_replace('/\s+/', '', (string) ($phones[$i] ?? ''))];
            if ($g['name'] === '' && $g['email'] === '' && $g['phone'] === '') {
                continue;
            }
            $rows++;
            $n = count($clean['guests']) + 1;
            if (!preg_match("/^[\p{L}][\p{L}' -]{2,99}$/u", $g['name'])) {
                $errors["guest_name_$i"] = "Guest $n: enter a valid full name (3 to 100 letters).";
            }
            if ($g['email'] !== '') {
                if (!filter_var($g['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($g['email']) > 150) {
                    $errors["guest_email_$i"] = "Guest $n: invalid email address.";
                } elseif ($g['email'] === mb_strtolower($user->getEmail())) {
                    $errors["guest_email_$i"] = "Guest $n: you cannot add yourself as a guest.";
                } elseif (isset($seen[$g['email']])) {
                    $errors["guest_email_$i"] = "Guest $n: this guest is already in your list.";
                } elseif ($this->emailRegistered($eventId, $g['email'], $user->getId())) {
                    $errors["guest_email_$i"] = "Guest $n: this person is already registered to the event.";
                }
                $seen[$g['email']] = true;
            }
            if ($g['phone'] !== '' && !self::validPhone($g['phone'])) {
                $errors["guest_phone_$i"] = "Guest $n: invalid phone number.";
            }
            $clean['guests'][] = $g;
        }
        if ($rows > GuestModel::MAX_PER_REGISTRATION) {
            $errors['guests'] = 'You can bring at most ' . GuestModel::MAX_PER_REGISTRATION . ' guests.';
        }
        return [$errors, $clean];
    }

    /** A guest email that is already registered to this event, as a citizen or as somebody else's guest. */
    private function emailRegistered(int $eventId, string $email, int $ignoreUserId): bool
    {
        $stmt = $this->db->prepare("SELECT
              (SELECT COUNT(*) FROM participations p JOIN users u ON u.id = p.user_id
                WHERE p.event_id = :e1 AND p.status IN ('ACTIVE', 'WAITLIST') AND LOWER(u.email) = :m1)
            + (SELECT COUNT(*) FROM participation_guests g JOIN participations p ON p.id = g.participation_id
                WHERE p.event_id = :e2 AND p.status IN ('ACTIVE', 'WAITLIST') AND p.user_id <> :u AND LOWER(g.email) = :m2)");
        $stmt->execute(['e1' => $eventId, 'm1' => $email, 'e2' => $eventId, 'u' => $ignoreUserId, 'm2' => $email]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // ==============================================================
    // CREATE — registration form (with « Check capacity »)
    // ==============================================================
    /** Places taken by the ACTIVE groups of an event. */
    private function takenSeats(int $eventId): int
    {
        $stmt = $this->db->prepare("SELECT COALESCE(SUM(seats), 0) FROM participations WHERE event_id = :e AND status = 'ACTIVE'");
        $stmt->execute(['e' => $eventId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array [errors, resulting status: 'ACTIVE' | 'WAITLIST' | '' on error]
     */
    public function register(int $eventId, UserModel $user, array $post): array
    {
        [$errors, $form] = $this->validateForm($post, $user, $eventId);
        if ($errors) {
            return [$errors, ''];
        }
        $userId = $user->getId();
        $seats = 1 + count($form['guests']);
        try {
            $this->db->beginTransaction();

            // A5 — lock the event row: two citizens clicking at the same time cannot both take the last places
            $stmt = $this->db->prepare('SELECT id, title, event_date, capacity, status FROM events WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $eventId]);
            $event = $stmt->fetch();

            $error = null;
            if (!$event) {
                $error = 'This event does not exist.';
            } elseif ($event['status'] !== 'SCHEDULED') {
                $error = 'This event has been canceled.';                                                     // R9
            } elseif (strtotime($event['event_date']) <= time()) {
                $error = 'This event already started.';                                                       // R9
            } elseif (strtotime($event['event_date']) - time() < self::CLOSE_HOURS_BEFORE * 3600) {
                $error = 'Registrations close ' . self::CLOSE_HOURS_BEFORE . ' hour before the event starts.'; // R10
            } elseif ($seats > (int) $event['capacity']) {
                $error = 'Your group (' . $seats . ' people) is bigger than the event (' . $event['capacity'] . ' places).'; // R15
            }

            $existing = null;
            if (!$error) {
                $stmt = $this->db->prepare('SELECT id, status FROM participations WHERE event_id = :e AND user_id = :u');
                $stmt->execute(['e' => $eventId, 'u' => $userId]);
                $existing = $stmt->fetch() ?: null;
                if ($existing && $existing['status'] !== 'CANCELED') {
                    $error = $existing['status'] === 'WAITLIST'
                        ? 'You are already on the waiting list of this event.'
                        : 'You are already registered to this event.';                                      // R11
                }
            }

            if (!$error && ($conflict = $this->conflictingEvent($userId, $eventId, $event['event_date']))) {
                $error = 'You are already registered to "' . $conflict . '" less than 2 hours apart.';      // A4
            }

            if ($error) {
                $this->db->rollBack();
                return [['form' => $error], ''];
            }

            // R12 — Check capacity: places for the whole group, and nobody already waiting before (FIFO), else waiting list (A3)
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM participations WHERE event_id = :e AND status = 'WAITLIST'");
            $stmt->execute(['e' => $eventId]);
            $queue = (int) $stmt->fetchColumn();
            $status = ($queue === 0 && $this->takenSeats($eventId) + $seats <= (int) $event['capacity']) ? 'ACTIVE' : 'WAITLIST';

            $data = ['s' => $status, 'seats' => $seats, 'phone' => $form['phone'],
                     'note' => $form['note'] !== '' ? $form['note'] : null, 'acc' => $form['needs_access'] ? 1 : 0];
            if ($existing) {
                // R11 — the UNIQUE (event_id, user_id) row is reused: back in the queue from now, new form data
                // (new ticket code: the ticket of the canceled registration is no longer valid)
                $stmt = $this->db->prepare('UPDATE participations SET status = :s, attended = 0, seats = :seats, phone = :phone, note = :note,
                                            needs_access = :acc, ticket_code = :code, checked_in_at = NULL, reminder_sent_at = NULL,
                                            canceled_at = NULL, registered_at = NOW() WHERE id = :id');
                $stmt->execute($data + ['code' => self::newTicketCode(), 'id' => $existing['id']]);
                $participationId = (int) $existing['id'];
                $this->db->prepare('DELETE FROM participation_guests WHERE participation_id = :id')->execute(['id' => $participationId]);
            } else {
                $stmt = $this->db->prepare('INSERT INTO participations (status, seats, phone, note, needs_access, ticket_code, event_id, user_id)
                                            VALUES (:s, :seats, :phone, :note, :acc, :code, :e, :u)');
                $stmt->execute($data + ['code' => self::newTicketCode(), 'e' => $eventId, 'u' => $userId]);
                $participationId = (int) $this->db->lastInsertId();
            }
            $ins = $this->db->prepare('INSERT INTO participation_guests (participation_id, full_name, email, phone) VALUES (:p, :n, :m, :t)');
            foreach ($form['guests'] as $g) {
                $ins->execute(['p' => $participationId, 'n' => $g['name'], 'm' => $g['email'] !== '' ? $g['email'] : null,
                               't' => $g['phone'] !== '' ? $g['phone'] : null]);
            }

            // A7 — the invitations this citizen received for this event are now accepted
            $stmt = $this->db->prepare("UPDATE event_invitations SET status = 'ACCEPTED'
                                        WHERE event_id = :e AND LOWER(invitee_email) = :m AND status = 'PENDING'");
            $stmt->execute(['e' => $eventId, 'm' => mb_strtolower($user->getEmail())]);

            $this->db->commit();
            // A11 / A9 — confirmation (site + mail): the ticket with its QR code, or the position in the waiting list
            (new EventNotifier())->registered($participationId);
            return [[], $status];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return [['form' => 'Your registration could not be saved. Please try again.'], ''];
        }
    }

    /** A9 — secret code of a ticket (24 hexadecimal characters = 96 random bits: cannot be guessed). */
    private static function newTicketCode(): string
    {
        return bin2hex(random_bytes(12));
    }

    /** A4 — title of another event of this citizen less than 2 hours apart, or null. */
    private function conflictingEvent(int $userId, int $eventId, string $date): ?string
    {
        $stmt = $this->db->prepare("SELECT e.title FROM participations p JOIN events e ON e.id = p.event_id
            WHERE p.user_id = :u AND p.event_id <> :e AND p.status IN ('ACTIVE', 'WAITLIST') AND e.status = 'SCHEDULED'
              AND ABS(TIMESTAMPDIFF(MINUTE, e.event_date, :d)) < :gap LIMIT 1");
        $stmt->execute(['u' => $userId, 'e' => $eventId, 'd' => $date, 'gap' => self::CONFLICT_MINUTES]);
        $title = $stmt->fetchColumn();
        return $title === false ? null : (string) $title;
    }

    // ==============================================================
    // DELETE (logical) — the citizen cancels his registration (his guests with him)
    // ==============================================================
    /**
     * @return array [errors, true when a group of the waiting list got the freed places]
     */
    public function cancel(int $participationId, int $userId): array
    {
        $p = $this->findById($participationId);
        if (!$p || $p->getUserId() !== $userId) {
            return [['form' => 'This registration was not found.'], false];                    // R13 (own only)
        }
        if ($p->getStatus() === 'CANCELED') {
            return [['form' => 'This registration is already canceled.'], false];
        }
        if ($p->eventStarted()) {
            return [['form' => 'The event already started: the registration can no longer be canceled.'], false]; // R13
        }
        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare("UPDATE participations SET status = 'CANCELED', canceled_at = NOW() WHERE id = :id");
            $stmt->execute(['id' => $participationId]);
            // A3 — freed places go to the waiting list; a waiting group leaving can unblock the next one too
            $promoted = $this->promoteWaitlist($p->getEventId(), false);
            $this->db->commit();
            if ($p->getStatus() === 'ACTIVE') {
                (new EventNotifier())->selfCanceled($p);                                 // A2.5: removed from the citizen's calendar
                (new PointsController())->lateCancel($p);                                // A5: less than 24 h before the start
            }
            (new EventNotifier())->promoted($promoted);                                  // A8
            return [[], $promoted !== []];
        } catch (PDOException $e) {
            $this->db->rollBack();
            return [['form' => 'Your registration could not be canceled. Please try again.'], false];
        }
    }

    /**
     * A3 — gives the free places of an event to the waiting list, in strict FIFO order:
     * the first group gets places only if the whole group fits; nobody overtakes it.
     * @param bool $ownTransaction false when the caller already opened a transaction
     * @return int[] ids of the participations promoted — the CALLER notifies them after its commit (EventNotifier::promoted)
     */
    public function promoteWaitlist(int $eventId, bool $ownTransaction = true): array
    {
        try {
            if ($ownTransaction) {
                $this->db->beginTransaction();
            }
            $stmt = $this->db->prepare("SELECT capacity, status, event_date FROM events WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $eventId]);
            $event = $stmt->fetch();
            $promoted = [];
            if ($event && $event['status'] === 'SCHEDULED' && strtotime($event['event_date']) > time()) {
                $free = (int) $event['capacity'] - $this->takenSeats($eventId);
                $stmt = $this->db->prepare("SELECT id, seats FROM participations WHERE event_id = :e AND status = 'WAITLIST'
                                            ORDER BY registered_at ASC, id ASC");
                $stmt->execute(['e' => $eventId]);
                $up = $this->db->prepare("UPDATE participations SET status = 'ACTIVE' WHERE id = :id");
                foreach ($stmt->fetchAll() as $row) {
                    if ((int) $row['seats'] > $free) {
                        break;                                  // strict FIFO: the first group waits for enough places
                    }
                    $up->execute(['id' => $row['id']]);
                    $free -= (int) $row['seats'];
                    $promoted[] = (int) $row['id'];
                }
            }
            if ($ownTransaction) {
                $this->db->commit();
            }
            return $promoted;
        } catch (PDOException $e) {
            if ($ownTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if (!$ownTransaction) {
                throw $e;
            }
            return [];
        }
    }

    // ==============================================================
    // UPDATE — the admin confirms attendance ("Confirm attendance" use case), by hand or by scanning the QR ticket
    // ==============================================================
    public function setAttendance(int $participationId, bool $attended): array
    {
        $p = $this->findById($participationId);
        if (!$p) {
            return ['form' => 'This registration was not found.'];
        }
        if ($p->getStatus() !== 'ACTIVE') {
            return ['form' => 'Only a registered citizen (not waiting, not canceled) can be marked present.']; // R14
        }
        if ($attended && strtotime($p->getEventDate()) - time() > ParticipationModel::CHECKIN_OPENS_HOURS_BEFORE * 3600) {
            return ['form' => 'Attendance can be confirmed from ' . ParticipationModel::CHECKIN_OPENS_HOURS_BEFORE . ' hours before the start.']; // R14
        }
        $stmt = $this->db->prepare('UPDATE participations SET attended = :a, checked_in_at = ' . ($attended ? 'COALESCE(checked_in_at, NOW())' : 'NULL') . ' WHERE id = :id');
        $stmt->execute(['a' => $attended ? 1 : 0, 'id' => $participationId]);
        $attended ? (new PointsController())->attended($p) : (new PointsController())->notAttended($p);
        return [];
    }

    public function findByTicket(string $code): ?ParticipationModel
    {
        $code = strtolower(preg_replace('/[^0-9a-f]/i', '', $code));     // accepts "3F9A-21C0-..." typed by hand
        if (strlen($code) !== 24) {
            return null;
        }
        $list = $this->fetchWithGuests($this->baseSelect() . ' WHERE p.ticket_code = :c', ['c' => $code]);
        return $list[0] ?? null;
    }

    /**
     * A9 — check-in by scanning the QR code of a ticket at the entrance.
     *  C1 the ticket exists           C2 its registration has a place (not waiting, not canceled)
     *  C3 the event is not canceled   C4 it is the event being scanned (when the admin chose one)
     *  C5 check-in window: from 2 h before the start until 12 h after
     *  C6 a ticket is used only once (a second scan shows when it was used)
     * @return array [result: 'ok' | 'already' | 'error', message, ?ParticipationModel]
     */
    public function checkIn(string $code, int $expectedEventId = 0): array
    {
        $p = $this->findByTicket($code);
        if (!$p) {
            return ['error', 'Unknown ticket: this QR code is not a Win Event ticket, or it was replaced by a newer one.', null];         // C1
        }
        if ($p->getStatus() !== 'ACTIVE') {
            return ['error', $p->getStatus() === 'WAITLIST' ? 'This citizen is still on the waiting list: the ticket is not valid.'
                                                             : 'This registration was canceled: the ticket is not valid.', $p];       // C2
        }
        if ($p->getEventStatus() !== 'SCHEDULED') {
            return ['error', 'This event was canceled.', $p];                                                                         // C3
        }
        if ($expectedEventId > 0 && $p->getEventId() !== $expectedEventId) {
            return ['error', 'Wrong event: this ticket is for "' . $p->getEventTitle() . '" (' . date('d/m H:i', strtotime($p->getEventDate())) . ').', $p]; // C4
        }
        if (!$p->checkinOpen()) {
            return ['error', strtotime($p->getEventDate()) > time()
                ? 'Too early: check-in opens ' . ParticipationModel::CHECKIN_OPENS_HOURS_BEFORE . ' hours before the start (' . date('d/m/Y H:i', strtotime($p->getEventDate())) . ').'
                : 'This event is over: the ticket can no longer be used.', $p];                                                     // C5
        }
        if ($p->isAttended()) {
            return ['already', 'Already checked in' . ($p->getCheckedInAt() ? ' at ' . date('H:i', strtotime($p->getCheckedInAt())) : '') . ': this ticket was already used.', $p]; // C6
        }
        // the UPDATE works only once, even with two scans at the same time
        $stmt = $this->db->prepare("UPDATE participations SET attended = 1, checked_in_at = NOW() WHERE id = :id AND attended = 0 AND status = 'ACTIVE'");
        $stmt->execute(['id' => $p->getId()]);
        if ($stmt->rowCount() === 0) {
            return ['already', 'Already checked in: this ticket was already used.', $p];
        }
        $p = $this->findById($p->getId());
        (new EventNotifier())->checkedIn($p);
        (new PointsController())->attended($p);
        return ['ok', 'Welcome ' . $p->getUserName() . ($p->getSeats() > 1 ? ' + ' . ($p->getSeats() - 1) . ' guest(s)' : '') . ': attendance confirmed.', $p];
    }

    // ==============================================================
    // A11 — reminders of the day before
    // ==============================================================
    /** Registrations to remind: a place, event in less than $hours, not reminded yet, registered before the reminder time. @return int[] */
    public function dueReminderIds(int $hours): array
    {
        $stmt = $this->db->prepare("SELECT p.id FROM participations p JOIN events e ON e.id = p.event_id
            WHERE p.status = 'ACTIVE' AND e.status = 'SCHEDULED' AND p.reminder_sent_at IS NULL
              AND e.event_date > NOW() AND e.event_date <= NOW() + INTERVAL :h HOUR
              AND p.registered_at < e.event_date - INTERVAL :h2 HOUR
            ORDER BY e.event_date");
        $stmt->execute(['h' => $hours, 'h2' => $hours]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** true only for the request that marks it first (the reminder is never sent twice). */
    public function markReminderSent(int $id): bool
    {
        $stmt = $this->db->prepare('UPDATE participations SET reminder_sent_at = NOW() WHERE id = :id AND reminder_sent_at IS NULL');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() === 1;
    }

    // ==============================================================
    // A6 — CSV export of the participant list of one event (guests on their own line)
    // ==============================================================
    public function exportRows(int $eventId): array
    {
        $rows = [['#', 'Full name', 'Email', 'Phone', 'Role', 'Status', 'Waiting position', 'Registered at', 'Accessibility', 'Message', 'Attended', 'Checked in at']];
        $n = 0;
        foreach ($this->getParticipations(['event_id' => $eventId]) as $p) {
            if ($p->getStatus() === 'CANCELED') {
                continue;
            }
            $status = ParticipationModel::STATUSES[$p->getStatus()];
            $rows[] = [++$n, $p->getUserName(), $p->getUserEmail(), $p->getPhone() ?: $p->getUserPhone(), 'Citizen', $status,
                       $p->getWaitPosition() ?: '', $p->getRegisteredAt(), $p->needsAccess() ? 'Needs access' : '', $p->getNote(),
                       $p->isAttended() ? 'Yes' : 'No', $p->getCheckedInAt() ?? ''];
            foreach ($p->getGuests() as $g) {
                $rows[] = [++$n, $g->getFullName(), $g->getEmail(), $g->getPhone(), 'Guest of ' . $p->getUserName(), $status,
                           $p->getWaitPosition() ?: '', $p->getRegisteredAt(), '', '', $p->isAttended() ? 'Yes' : 'No', $p->getCheckedInAt() ?? ''];
            }
        }
        return $rows;
    }
}
