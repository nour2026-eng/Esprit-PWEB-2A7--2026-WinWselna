<?php
/**
 * Models/event/ParticipationModel.php — Win Event, entity 2.
 * Represents ONE registration of a citizen (user_id) to an event (event_id).
 * Only private attributes + getters/setters + fromArray(). No SQL here.
 *
 * Status: ACTIVE (has a place) · WAITLIST (event was full, waits for a place) · CANCELED (by the citizen or the event).
 * The registration form adds: seats (1 + guests), phone, note for the organiser, accessibility needs, guests.
 * The ticket: ticketCode (written in the QR code), checkedInAt (scan at the entrance), reminderSentAt, canceledAt.
 * The JOIN done by Controllers/event/ParticipationController.php also fills the event and user columns
 * ($eventTitle, $eventDate, $eventPlace, $eventStatus, $userName, $userEmail, $userPhone) and $waitPosition.
 */
class ParticipationModel
{
    // ------------------------------------------------------------
    // ATTRIBUTES
    // ------------------------------------------------------------
    private int $id = 0;
    private string $status = 'ACTIVE';
    private bool $attended = false;
    private int $eventId = 0;
    private int $userId = 0;
    private string $registeredAt = '';

    // data of the registration form
    private int $seats = 1;            // 1 + number of guests: the whole group takes places
    private string $phone = '';
    private string $note = '';
    private bool $needsAccess = false;
    /** @var GuestModel[] */
    private array $guests = [];

    // ticket, check-in and notifications
    private string $ticketCode = '';
    private ?string $checkedInAt = null;
    private ?string $reminderSentAt = null;
    private ?string $canceledAt = null;

    // filled by the JOIN ON participations.event_id / participations.user_id
    private string $eventTitle = '';
    private string $eventDate = '';
    private string $eventPlace = '';
    private string $eventStatus = 'SCHEDULED';
    private string $userName = '';
    private string $userEmail = '';
    private string $userPhone = '';
    private int $waitPosition = 0;

    public const STATUSES = ['ACTIVE' => 'Registered', 'WAITLIST' => 'Waiting list', 'CANCELED' => 'Canceled'];
    public const CHECKIN_OPENS_HOURS_BEFORE = 2;    // the ticket can be scanned from 2 hours before the start…
    public const CHECKIN_CLOSES_HOURS_AFTER = 12;   // …until 12 hours after it

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getId(): int { return $this->id; }
    public function getStatus(): string { return $this->status; }
    public function isAttended(): bool { return $this->attended; }
    public function getEventId(): int { return $this->eventId; }
    public function getUserId(): int { return $this->userId; }
    public function getRegisteredAt(): string { return $this->registeredAt; }
    public function getSeats(): int { return $this->seats; }
    public function getPhone(): string { return $this->phone; }
    public function getNote(): string { return $this->note; }
    public function needsAccess(): bool { return $this->needsAccess; }
    /** @return GuestModel[] */
    public function getGuests(): array { return $this->guests; }
    public function getEventTitle(): string { return $this->eventTitle; }
    public function getEventDate(): string { return $this->eventDate; }
    public function getEventPlace(): string { return $this->eventPlace; }
    public function getEventStatus(): string { return $this->eventStatus; }
    public function getUserName(): string { return $this->userName; }
    public function getUserEmail(): string { return $this->userEmail; }
    public function getUserPhone(): string { return $this->userPhone; }
    public function getWaitPosition(): int { return $this->waitPosition; }
    public function getTicketCode(): string { return $this->ticketCode; }
    public function getCheckedInAt(): ?string { return $this->checkedInAt; }
    public function getReminderSentAt(): ?string { return $this->reminderSentAt; }
    public function getCanceledAt(): ?string { return $this->canceledAt; }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setId(int $id): void { $this->id = $id; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function setAttended(bool $attended): void { $this->attended = $attended; }
    public function setEventId(int $eventId): void { $this->eventId = $eventId; }
    public function setUserId(int $userId): void { $this->userId = $userId; }
    public function setRegisteredAt(string $registeredAt): void { $this->registeredAt = $registeredAt; }
    public function setSeats(int $seats): void { $this->seats = max(1, $seats); }
    public function setPhone(string $phone): void { $this->phone = $phone; }
    public function setNote(string $note): void { $this->note = $note; }
    public function setNeedsAccess(bool $needsAccess): void { $this->needsAccess = $needsAccess; }
    public function setGuests(array $guests): void { $this->guests = $guests; }
    public function setEventTitle(string $eventTitle): void { $this->eventTitle = $eventTitle; }
    public function setEventDate(string $eventDate): void { $this->eventDate = $eventDate; }
    public function setEventPlace(string $eventPlace): void { $this->eventPlace = $eventPlace; }
    public function setEventStatus(string $eventStatus): void { $this->eventStatus = $eventStatus; }
    public function setUserName(string $userName): void { $this->userName = $userName; }
    public function setUserEmail(string $userEmail): void { $this->userEmail = $userEmail; }
    public function setUserPhone(string $userPhone): void { $this->userPhone = $userPhone; }
    public function setWaitPosition(int $waitPosition): void { $this->waitPosition = $waitPosition; }
    public function setTicketCode(string $ticketCode): void { $this->ticketCode = $ticketCode; }
    public function setCheckedInAt(?string $checkedInAt): void { $this->checkedInAt = $checkedInAt; }
    public function setReminderSentAt(?string $reminderSentAt): void { $this->reminderSentAt = $reminderSentAt; }
    public function setCanceledAt(?string $canceledAt): void { $this->canceledAt = $canceledAt; }

    /** The event already started (attendance can be confirmed, the citizen can no longer cancel). */
    public function eventStarted(): bool { return $this->eventDate !== '' && strtotime($this->eventDate) <= time(); }

    /** The ticket (QR code) exists only for a citizen who HAS a place to an event that is still scheduled. */
    public function hasTicket(): bool { return $this->status === 'ACTIVE' && $this->eventStatus === 'SCHEDULED' && $this->ticketCode !== ''; }

    /** Check-in window: from 2 hours before the start until 12 hours after it. */
    public function checkinOpen(): bool
    {
        $start = strtotime($this->eventDate);
        return $this->eventDate !== '' && time() >= $start - self::CHECKIN_OPENS_HOURS_BEFORE * 3600
            && time() <= $start + self::CHECKIN_CLOSES_HOURS_AFTER * 3600;
    }

    /** The certificate of participation is given ONLY to a citizen whose attendance was confirmed. */
    public function canGetCertificate(): bool { return $this->status === 'ACTIVE' && $this->attended && $this->eventStarted(); }

    // ------------------------------------------------------------
    // CONVERT ARRAY (SQL row) TO OBJECT
    // ------------------------------------------------------------
    public static function fromArray(array $row): self
    {
        $p = new self();
        $p->setId((int) ($row['id'] ?? 0));
        $p->setStatus((string) ($row['status'] ?? 'ACTIVE'));
        $p->setAttended((bool) ($row['attended'] ?? false));
        $p->setEventId((int) ($row['event_id'] ?? 0));
        $p->setUserId((int) ($row['user_id'] ?? 0));
        $p->setRegisteredAt((string) ($row['registered_at'] ?? ''));
        $p->setSeats((int) ($row['seats'] ?? 1));
        $p->setPhone((string) ($row['phone'] ?? ''));
        $p->setNote((string) ($row['note'] ?? ''));
        $p->setNeedsAccess((bool) ($row['needs_access'] ?? false));
        $p->setEventTitle((string) ($row['event_title'] ?? ''));
        $p->setEventDate((string) ($row['event_date'] ?? ''));
        $p->setEventPlace((string) ($row['event_place'] ?? ''));
        $p->setEventStatus((string) ($row['event_status'] ?? 'SCHEDULED'));
        $p->setUserName((string) ($row['user_name'] ?? ''));
        $p->setUserEmail((string) ($row['user_email'] ?? ''));
        $p->setUserPhone((string) ($row['user_phone'] ?? ''));
        $p->setWaitPosition((int) ($row['wait_position'] ?? 0));
        $p->setTicketCode((string) ($row['ticket_code'] ?? ''));
        $p->setCheckedInAt($row['checked_in_at'] ?? null);
        $p->setReminderSentAt($row['reminder_sent_at'] ?? null);
        $p->setCanceledAt($row['canceled_at'] ?? null);
        return $p;
    }
}
