<?php
/**
 * Controller/EventController.php — Win Event, entity 1: Event.
 * Business logic + data access (PDO, prepared statements only). Used by the page controllers
 * (index.php routes events / admin_events…); it never renders a page itself.
 *
 * CRUD: Create / Update / Delete = ADMIN only (checked by the page controller), Read = everybody.
 *
 * Business rules on an event (each one returns a clear error message):
 *  R1  title 5–150 characters, place 3–150, description at most 2000, type in the list, capacity 1–5000
 *  R2  the date is valid and in the future (at least 1 hour from now)
 *  R3  the optional project must exist (FK projects)
 *  R4  two scheduled events cannot use the same place less than 2 hours apart, nor while the other one is still going on;
 *      same place = same name, or less than 100 m apart on the map (A1.2)
 *  Map      latitude + longitude in Tunisia and governorate are required (A1.1) · duration 30 min to 12 h (A2.1)
 *  Agenda   new date, duration or place: the calendar file of the registered citizens is sent again, version + 1 (A2.4)
 *  Weather  a new date, place or duration resets the forecast of an outdoor event (A4.7)
 *  R5  an event that already took place cannot be edited any more
 *  R6  the capacity can never be lower than the number of citizens already registered
 *  R7  a canceled event cannot be edited
 *  R8  an event that took place with confirmed attendance cannot be deleted (history is kept)
 *  A1  raising the capacity promotes the waiting list automatically (ParticipationController) and notifies them
 *  A2  canceling an event cancels every registration in one transaction, and every citizen is notified (site + mail + SMS)
 *  A12 changing the date of an event resets its reminders (the reminder is sent again for the new date)
 *  A13 statistics dashboard: fill rate, attendance rate (present / registered), cancellation rate,
 *      most popular events, registrations / attendance / cancellations per month, per type of event
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Model/EventModel.php';
require_once __DIR__ . '/ParticipationController.php';
require_once __DIR__ . '/event/Geo.php';
require_once __DIR__ . '/event/WeatherService.php';

class EventController
{
    private PDO $db;

    public const MIN_HOURS_BEFORE = 1;   // R2: an event is created at least 1 hour in advance
    public const PLACE_GAP_MINUTES = 120; // R4: same place, at least 2 hours apart
    public const SAME_PLACE_METERS = 100; // A1.2: closer than this = the same place
    public const DURATION = [30, 720];    // A2.1, minutes

    public function __construct()
    {
        $this->db = Database::getConnexion();
    }

    // ==============================================================
    // READ
    // ==============================================================
    /** SELECT shared by every read: the event + its project (LEFT JOIN) + its counters. */
    private function baseSelect(): string
    {
        return "SELECT e.*, pr.title AS project_title, pr.governorate AS project_governorate,
                       (SELECT COALESCE(SUM(p.seats), 0) FROM participations p WHERE p.event_id = e.id AND p.status = 'ACTIVE')   AS taken,
                       (SELECT COALESCE(SUM(p.seats), 0) FROM participations p WHERE p.event_id = e.id AND p.status = 'WAITLIST') AS waiting
                FROM events e
                LEFT JOIN projects pr ON pr.id = e.project_id";
    }

    /**
     * List of events with optional filters:
     *   q (title / place), type, period ('upcoming' | 'past' | ''), status ('SCHEDULED' | 'CANCELED' | '')
     * @return EventModel[]
     */
    public function getEvents(array $filters = []): array
    {
        $where = [];
        $params = [];
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(e.title LIKE :q OR e.place LIKE :q2)';
            $params['q'] = '%' . $q . '%';
            $params['q2'] = '%' . $q . '%';
        }
        if (isset(EventModel::TYPES[$filters['type'] ?? ''])) {
            $where[] = 'e.type = :type';
            $params['type'] = $filters['type'];
        }
        if (isset(EventModel::STATUSES[$filters['status'] ?? ''])) {
            $where[] = 'e.status = :status';
            $params['status'] = $filters['status'];
        }
        $period = $filters['period'] ?? '';
        if ($period === 'upcoming') {
            $where[] = 'e.event_date > NOW()';
        } elseif ($period === 'past') {
            $where[] = 'e.event_date <= NOW()';
        }
        $sql = $this->baseSelect() . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ($period === 'past' ? ' ORDER BY e.event_date DESC' : ' ORDER BY e.event_date ASC');
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map([EventModel::class, 'fromArray'], $stmt->fetchAll());
    }

    public function findById(int $id): ?EventModel
    {
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE e.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? EventModel::fromArray($row) : null;
    }

    /** A1.3 / A2.7 — scheduled events of the map (not finished yet) and of the calendar (one year back). @return EventModel[] */
    public function getScheduled(bool $past = false): array
    {
        $rows = $this->db->query($this->baseSelect() . " WHERE e.status = 'SCHEDULED' AND e.event_date + INTERVAL e.duration_minutes MINUTE > NOW()"
            . ($past ? ' - INTERVAL 1 YEAR' : '') . ' ORDER BY e.event_date ASC LIMIT 500')->fetchAll();
        return array_map([EventModel::class, 'fromArray'], $rows);
    }

    /** Projects for the "Project" select of the form (id, title, governorate). */
    public function getProjects(): array
    {
        return $this->db->query('SELECT id, title, governorate FROM projects ORDER BY title')->fetchAll();
    }

    // ==============================================================
    // VALIDATION (server side — the JavaScript validation is only a comfort)
    // ==============================================================
    /**
     * Checks the form fields. $existing = the event being edited (null when creating).
     * @return array [errors (field => message), clean values]
     */
    public function validate(array $post, ?EventModel $existing = null): array
    {
        $errors = [];
        $clean = [
            'title'       => trim((string) ($post['title'] ?? '')),
            'description' => trim((string) ($post['description'] ?? '')),
            'type'        => (string) ($post['type'] ?? ''),
            'event_date'  => trim((string) ($post['event_date'] ?? '')),
            'place'       => trim((string) ($post['place'] ?? '')),
            'capacity'    => trim((string) ($post['capacity'] ?? '')),
            'project_id'  => trim((string) ($post['project_id'] ?? '')),
            'duration_minutes' => (string) ($post['duration_minutes'] ?? '120'),
            'is_outdoor'  => empty($post['is_outdoor']) ? 0 : 1,
        ];
        [$position, $positionErrors] = self::readPosition($post);                                     // A1.1
        $clean += $position;
        $errors += $positionErrors;
        if (!ctype_digit($clean['duration_minutes']) || (int) $clean['duration_minutes'] < self::DURATION[0] || (int) $clean['duration_minutes'] > self::DURATION[1]) {
            $errors['duration_minutes'] = 'The duration must be between 30 minutes and 12 hours.';    // A2.1
        }
        $clean['duration_minutes'] = (int) $clean['duration_minutes'];

        // R1 — lengths, type, capacity
        $len = fn(string $s) => mb_strlen($s);
        if ($len($clean['title']) < 5 || $len($clean['title']) > 150) {
            $errors['title'] = 'The title must contain 5 to 150 characters.';
        }
        if ($len($clean['description']) > 2000) {
            $errors['description'] = 'The description cannot exceed 2000 characters.';
        }
        if (!isset(EventModel::TYPES[$clean['type']])) {
            $errors['type'] = 'Choose a valid event type.';
        }
        if ($len($clean['place']) < 3 || $len($clean['place']) > 150) {
            $errors['place'] = 'The place must contain 3 to 150 characters.';
        }
        if (!ctype_digit($clean['capacity']) || (int) $clean['capacity'] < 1 || (int) $clean['capacity'] > 5000) {
            $errors['capacity'] = 'The capacity must be a whole number between 1 and 5000.';
        } elseif ($existing && (int) $clean['capacity'] < $existing->getTaken()) {
            // R6 — never fewer places than people already registered
            $errors['capacity'] = 'The capacity cannot be lower than the ' . $existing->getTaken() . ' citizens already registered.';
        }

        // R2 — valid date, in the future
        $date = DateTime::createFromFormat('Y-m-d\TH:i', $clean['event_date'])
             ?: DateTime::createFromFormat('Y-m-d H:i:s', $clean['event_date']);
        if (!$date) {
            $errors['event_date'] = 'Choose a valid date and time.';
        } else {
            $clean['event_date'] = $date->format('Y-m-d H:i:00');
            $dateChanged = !$existing || $clean['event_date'] !== date('Y-m-d H:i:00', strtotime($existing->getEventDate()));
            if ($dateChanged && $date->getTimestamp() < time() + self::MIN_HOURS_BEFORE * 3600) {
                $errors['event_date'] = 'The event must start at least ' . self::MIN_HOURS_BEFORE . ' hour from now.';
            }
        }

        // R3 — optional project must exist
        if ($clean['project_id'] === '') {
            $clean['project_id'] = null;
        } elseif (!ctype_digit($clean['project_id']) || !$this->projectExists((int) $clean['project_id'])) {
            $errors['project_id'] = 'This project does not exist.';
        } else {
            $clean['project_id'] = (int) $clean['project_id'];
        }

        // R4 — same place (name or map), less than 2 hours apart
        if (!array_intersect_key($errors, ['place' => 1, 'event_date' => 1, 'latitude' => 1, 'duration_minutes' => 1])
            && ($other = $this->placeBooked($clean, $existing ? $existing->getId() : 0)) !== null) {
            $errors['event_date'] = 'This place is already taken at that time by "' . $other . '": choose another place, or a time at least 2 hours apart.';
        }

        $clean['capacity'] = (int) $clean['capacity'];
        return [$errors, $clean];
    }

    private function projectExists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM projects WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** Title of the event that already uses this place at that time (starts less than 2 hours apart, or both overlap), or null. */
    private function placeBooked(array $c, int $ignoreId): ?string
    {
        $stmt = $this->db->prepare("SELECT title, place, latitude, longitude FROM events
            WHERE status = 'SCHEDULED' AND id <> :id
              AND (ABS(TIMESTAMPDIFF(MINUTE, event_date, :d1)) < :gap
                OR (event_date < :d2 + INTERVAL :m MINUTE AND event_date + INTERVAL duration_minutes MINUTE > :d3))");
        $stmt->execute(['id' => $ignoreId, 'd1' => $c['event_date'], 'gap' => self::PLACE_GAP_MINUTES,
                        'd2' => $c['event_date'], 'm' => $c['duration_minutes'], 'd3' => $c['event_date']]);
        foreach ($stmt->fetchAll() as $o) {
            if (mb_strtolower(trim($o['place'])) === mb_strtolower($c['place'])
                || ($o['latitude'] !== null && Geo::meters((float) $o['latitude'], (float) $o['longitude'], $c['latitude'], $c['longitude']) < self::SAME_PLACE_METERS)) {
                return $o['title'];
            }
        }
        return null;
    }

    /** A1.1 — point of the map + governorate of a form (events and proposals). @return array [clean values, errors] */
    public static function readPosition(array $post): array
    {
        $lat = filter_var($post['latitude'] ?? '', FILTER_VALIDATE_FLOAT);
        $lon = filter_var($post['longitude'] ?? '', FILTER_VALIDATE_FLOAT);
        $governorate = (string) ($post['governorate'] ?? '');
        $errors = [];
        if ($lat === false || $lon === false) {
            $errors['latitude'] = 'Click on the map to show where the event takes place.';
        } elseif (!Geo::inTunisia($lat, $lon)) {
            $errors['latitude'] = 'This point is outside Tunisia.';
        }
        if (!isset(Geo::CENTRES[$governorate])) {
            $errors['governorate'] = 'Choose a governorate from the list.';
        }
        return [['latitude' => $lat === false ? null : round($lat, 6), 'longitude' => $lon === false ? null : round($lon, 6), 'governorate' => $governorate], $errors];
    }

    // ==============================================================
    // CREATE / UPDATE / DELETE (ADMIN)
    // ==============================================================
    /** Id of the event created by the last create(). */
    public int $lastId = 0;

    /** @return array errors (empty = success) */
    public function create(array $post): array
    {
        [$errors, $c] = $this->validate($post);
        if ($errors) {
            return $errors;
        }
        $c['description'] = $c['description'] !== '' ? $c['description'] : null;
        $stmt = $this->db->prepare('INSERT INTO events (title, description, type, event_date, duration_minutes, place, latitude, longitude, governorate, is_outdoor, capacity, project_id)
                                    VALUES (:title, :description, :type, :event_date, :duration_minutes, :place, :latitude, :longitude, :governorate, :is_outdoor, :capacity, :project_id)');
        $stmt->execute($c);
        $this->lastId = (int) $this->db->lastInsertId();
        return [];
    }

    /**
     * @return array [errors, number of citizens promoted from the waiting list]
     */
    public function update(int $id, array $post): array
    {
        $event = $this->findById($id);
        if (!$event) {
            return [['form' => 'This event does not exist any more.'], 0];
        }
        if ($event->isCanceled()) {
            return [['form' => 'A canceled event cannot be edited.'], 0];                        // R7
        }
        if ($event->isPast()) {
            return [['form' => 'This event already took place: it can no longer be edited.'], 0]; // R5
        }
        [$errors, $c] = $this->validate($post, $event);
        if ($errors) {
            return [$errors, 0];
        }
        $c['description'] = $c['description'] !== '' ? $c['description'] : null;
        $dateChanged = $c['event_date'] !== date('Y-m-d H:i:00', $event->startsAt());
        $moved = !$event->hasPosition() ? $c['place'] !== $event->getPlace()
            : $c['place'] !== $event->getPlace() || Geo::meters($event->getLatitude(), $event->getLongitude(), $c['latitude'], $c['longitude']) >= self::SAME_PLACE_METERS;
        $lengthChanged = $c['duration_minutes'] !== $event->getDurationMinutes();
        $calendar = $dateChanged || $moved || $lengthChanged;                                     // what a calendar shows
        $weather = $calendar || $c['is_outdoor'] !== (int) $event->isOutdoor();
        $stmt = $this->db->prepare('UPDATE events SET title = :title, description = :description, type = :type, event_date = :event_date,
                                    duration_minutes = :duration_minutes, place = :place, latitude = :latitude, longitude = :longitude, governorate = :governorate,
                                    is_outdoor = :is_outdoor, capacity = :capacity, project_id = :project_id'
                                    . ($calendar ? ', ics_sequence = ics_sequence + 1' : '')
                                    . ($weather ? ', weather_status = NULL, weather_details = NULL, weather_checked_at = NULL, weather_kept = 0' : '') . ' WHERE id = :id');
        $stmt->execute($c + ['id' => $id]);
        // A12 — new date: the reminder of the day before will be sent again
        if ($dateChanged) {
            $this->db->prepare('UPDATE participations SET reminder_sent_at = NULL WHERE event_id = :id')->execute(['id' => $id]);
        }
        // A2.4 — the citizens learn the change, their calendar moves the event
        if ($calendar) {
            (new EventNotifier())->eventChanged($this->findById($id), $event);
        }
        // A1 — more places: the first citizens of the waiting list get them, and are notified (A8)
        $promoted = $c['capacity'] > $event->getCapacity() ? (new ParticipationController())->promoteWaitlist($id) : [];
        (new EventNotifier())->promoted($promoted);
        return [[], count($promoted)];
    }

    /** Delete (the participations are deleted by the FK ON DELETE CASCADE). */
    public function delete(int $id): array
    {
        $event = $this->findById($id);
        if (!$event) {
            return ['form' => 'This event does not exist any more.'];
        }
        if ($event->isPast() && $this->attendedCount($id) > 0) {
            return ['form' => 'This event took place and has confirmed attendance: it is kept for history. You can only cancel future events.']; // R8
        }
        if (!$event->isPast() && !$event->isCanceled() && $event->getTaken() + $event->getWaiting() > 0) {
            [$errors] = $this->cancel($id);                                    // the citizens are told, their calendar removes the event
            if ($errors) {
                return $errors;
            }
        }
        $stmt = $this->db->prepare('DELETE FROM events WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return [];
    }

    /**
     * A2 — cancels an event without deleting it: the event stays visible as "Canceled" and
     * every ACTIVE / WAITLIST registration is canceled, all in one transaction.
     * @return array [errors, number of registrations canceled]
     */
    public function cancel(int $id): array
    {
        $event = $this->findById($id);
        if (!$event) {
            return [['form' => 'This event does not exist any more.'], 0];
        }
        if ($event->isCanceled()) {
            return [['form' => 'This event is already canceled.'], 0];
        }
        if ($event->isPast()) {
            return [['form' => 'This event already took place: it cannot be canceled.'], 0];
        }
        // the citizens to notify: those who had a place or were waiting
        $concerned = array_values(array_filter((new ParticipationController())->getParticipations(['event_id' => $id]),
                                               fn($p) => $p->getStatus() !== 'CANCELED'));
        try {
            $this->db->beginTransaction();
            $this->db->prepare("UPDATE events SET status = 'CANCELED', ics_sequence = ics_sequence + 1 WHERE id = :id")->execute(['id' => $id]);
            $stmt = $this->db->prepare("UPDATE participations SET status = 'CANCELED', canceled_at = NOW() WHERE event_id = :id AND status IN ('ACTIVE', 'WAITLIST')");
            $stmt->execute(['id' => $id]);
            $count = $stmt->rowCount();
            $this->db->commit();
            (new EventNotifier())->eventCanceled($concerned);                                       // A2
            return [[], $count];
        } catch (PDOException $e) {
            $this->db->rollBack();
            return [['form' => 'The event could not be canceled. Please try again.'], 0];
        }
    }

    /** A4.4 — the forecast is bad and the administrator keeps the event as planned. */
    public function keepDespiteWeather(int $id): array
    {
        $stmt = $this->db->prepare("UPDATE events SET weather_kept = 1 WHERE id = :id AND status = 'SCHEDULED' AND weather_status = 'RISK' AND event_date > NOW()");
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() ? [] : ['form' => 'This event has no weather alert any more.'];
    }

    private function attendedCount(int $eventId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM participations WHERE event_id = :id AND attended = 1');
        $stmt->execute(['id' => $eventId]);
        return (int) $stmt->fetchColumn();
    }

    // ==============================================================
    // STATISTICS (advanced: indicators of participation for the back office)
    // ==============================================================
    public function getStats(): array
    {
        $one = fn(string $sql) => (int) $this->db->query($sql)->fetchColumn();
        $upcoming = $one("SELECT COUNT(*) FROM events WHERE status = 'SCHEDULED' AND event_date > NOW()");
        $capacityUpcoming = $one("SELECT COALESCE(SUM(capacity), 0) FROM events WHERE status = 'SCHEDULED' AND event_date > NOW()");
        $takenUpcoming = $one("SELECT COALESCE(SUM(p.seats), 0) FROM participations p JOIN events e ON e.id = p.event_id
                               WHERE p.status = 'ACTIVE' AND e.status = 'SCHEDULED' AND e.event_date > NOW()");
        $pastRegistered = $one("SELECT COALESCE(SUM(p.seats), 0) FROM participations p JOIN events e ON e.id = p.event_id
                                WHERE p.status = 'ACTIVE' AND e.status = 'SCHEDULED' AND e.event_date <= NOW()");
        $pastAttended = $one("SELECT COALESCE(SUM(p.seats), 0) FROM participations p JOIN events e ON e.id = p.event_id
                              WHERE p.status = 'ACTIVE' AND p.attended = 1 AND e.event_date <= NOW()");
        return [
            'events'         => $one('SELECT COUNT(*) FROM events'),
            'upcoming'       => $upcoming,
            'canceled'       => $one("SELECT COUNT(*) FROM events WHERE status = 'CANCELED'"),
            'registrations'  => $one("SELECT COALESCE(SUM(seats), 0) FROM participations WHERE status = 'ACTIVE'"),
            'waitlist'       => $one("SELECT COALESCE(SUM(seats), 0) FROM participations WHERE status = 'WAITLIST'"),
            'fillRate'       => $capacityUpcoming > 0 ? (int) round($takenUpcoming / $capacityUpcoming * 100) : 0,
            'attendanceRate' => $pastRegistered > 0 ? (int) round($pastAttended / $pastRegistered * 100) : 0,
        ];
    }

    // ==============================================================
    // A13 — STATISTICS DASHBOARD (admin)
    // ==============================================================
    /**
     * @return array kpis, months (labels + registrations / attendees / cancellations), top (most popular events),
     *               split (places taken / waiting / canceled registrations), byType
     */
    public function getDashboard(int $months = 6): array
    {
        $one = fn(string $sql) => (int) $this->db->query($sql)->fetchColumn();
        $stats = $this->getStats();

        // cancellation rate = canceled registrations / all registrations ever made
        $allRegistrations = $one('SELECT COUNT(*) FROM participations');
        $canceled = $one("SELECT COUNT(*) FROM participations WHERE status = 'CANCELED'");
        $checkins = $one('SELECT COALESCE(SUM(seats), 0) FROM participations WHERE attended = 1');
        $pastFill = $this->db->query("SELECT COALESCE(SUM(t.taken), 0) AS taken, COALESCE(SUM(t.capacity), 0) AS capacity FROM (
                SELECT e.capacity, (SELECT COALESCE(SUM(p.seats), 0) FROM participations p WHERE p.event_id = e.id AND p.status = 'ACTIVE') AS taken
                FROM events e WHERE e.status = 'SCHEDULED' AND e.event_date <= NOW()) t")->fetch();

        $kpis = $stats + [
            'cancellationRate' => $allRegistrations > 0 ? (int) round($canceled / $allRegistrations * 100) : 0,
            'canceledRegistrations' => $canceled,
            'allRegistrations' => $allRegistrations,
            'checkins'         => $checkins,
            'pastFillRate'     => $pastFill['capacity'] > 0 ? (int) round($pastFill['taken'] / $pastFill['capacity'] * 100) : 0,
        ];

        // per month (the last $months months, current one included)
        $keys = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $keys[] = date('Y-m', strtotime("first day of -$i month"));
        }
        $from = $keys[0] . '-01';
        $series = function (string $sql) use ($from, $keys): array {
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['from' => $from]);
            $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            return array_map(fn($k) => (int) ($rows[$k] ?? 0), $keys);
        };
        $monthly = [
            'labels'        => array_map(fn($k) => date('M y', strtotime($k . '-01')), $keys),
            'registrations' => $series("SELECT DATE_FORMAT(registered_at, '%Y-%m'), SUM(seats) FROM participations
                                        WHERE registered_at >= :from AND registered_at <= NOW() GROUP BY 1"),
            'attendees'     => $series("SELECT DATE_FORMAT(e.event_date, '%Y-%m'), SUM(p.seats) FROM participations p JOIN events e ON e.id = p.event_id
                                        WHERE p.attended = 1 AND e.event_date >= :from GROUP BY 1"),
            'cancellations' => $series("SELECT DATE_FORMAT(canceled_at, '%Y-%m'), SUM(seats) FROM participations
                                        WHERE canceled_at >= :from GROUP BY 1"),
        ];

        // most popular events: places taken, then waiting list
        $top = $this->db->query("SELECT e.id, e.title, e.event_date, e.capacity, e.status,
                   (SELECT COALESCE(SUM(p.seats), 0) FROM participations p WHERE p.event_id = e.id AND p.status = 'ACTIVE')   AS taken,
                   (SELECT COALESCE(SUM(p.seats), 0) FROM participations p WHERE p.event_id = e.id AND p.status = 'WAITLIST') AS waiting,
                   (SELECT COALESCE(SUM(p.seats), 0) FROM participations p WHERE p.event_id = e.id AND p.attended = 1)        AS present
            FROM events e WHERE e.status = 'SCHEDULED'
            ORDER BY taken + waiting DESC, taken / e.capacity DESC LIMIT 5")->fetchAll();
        foreach ($top as &$t) {
            $t['fillRate'] = $t['capacity'] > 0 ? min(100, (int) round($t['taken'] / $t['capacity'] * 100)) : 0;
            $t['past'] = strtotime($t['event_date']) <= time();
            $t['attendanceRate'] = $t['past'] && $t['taken'] > 0 ? (int) round($t['present'] / $t['taken'] * 100) : null;
        }
        unset($t);

        // per type of event
        $byType = [];
        $rows = $this->db->query("SELECT e.type, COUNT(DISTINCT e.id) AS events,
                   COALESCE(SUM(CASE WHEN p.status = 'ACTIVE' THEN p.seats END), 0) AS registered,
                   COALESCE(SUM(CASE WHEN p.status = 'ACTIVE' AND e.event_date <= NOW() THEN p.seats END), 0) AS pastRegistered,
                   COALESCE(SUM(CASE WHEN p.attended = 1 THEN p.seats END), 0) AS present
            FROM events e LEFT JOIN participations p ON p.event_id = e.id
            WHERE e.status = 'SCHEDULED' GROUP BY e.type")->fetchAll();
        foreach ($rows as $r) {
            $byType[$r['type']] = $r + ['attendanceRate' => $r['pastRegistered'] > 0 ? (int) round($r['present'] / $r['pastRegistered'] * 100) : null];
        }

        return [
            'kpis'    => $kpis,
            'monthly' => $monthly,
            'top'     => $top,
            'split'   => [$stats['registrations'], $stats['waitlist'], $one("SELECT COALESCE(SUM(seats), 0) FROM participations WHERE status = 'CANCELED'")],
            'byType'  => $byType,
            'byGovernorate' => $this->statsByGovernorate(),
            'reminders' => $one("SELECT COUNT(*) FROM participations WHERE reminder_sent_at IS NOT NULL"),
        ];
    }

    /** A1.6 — events and attendance rate of each governorate (in places, like the other figures). */
    private function statsByGovernorate(): array
    {
        $rows = $this->db->query("SELECT e.governorate, COUNT(DISTINCT e.id) AS events,
                   COALESCE(SUM(CASE WHEN p.status = 'ACTIVE' AND e.event_date <= NOW() THEN p.seats END), 0) AS expected,
                   COALESCE(SUM(CASE WHEN p.attended = 1 THEN p.seats END), 0) AS present
            FROM events e LEFT JOIN participations p ON p.event_id = e.id
            WHERE e.status = 'SCHEDULED' AND e.governorate IS NOT NULL GROUP BY e.governorate ORDER BY events DESC, e.governorate")->fetchAll();
        return array_map(fn($r) => $r + ['rate' => $r['expected'] > 0 ? (int) round($r['present'] / $r['expected'] * 100) : null], $rows);
    }
}
