<?php
/**
 * Models/event/EventModel.php — Win Event, entity 1.
 * Represents ONE public event (consultation, meeting, opening), optionally about a project.
 * Only private attributes + getters/setters + fromArray() + small read-only helpers on its own data.
 * No SQL here (that belongs to Controllers/event/EventController.php).
 *
 * Some attributes do not come from the "events" table but from the JOIN / COUNT done by the controller:
 *   $projectTitle, $projectGovernorate (JOIN projects), $taken (places of ACTIVE participations), $waiting (places on the WAITLIST).
 */
class EventModel
{
    // ------------------------------------------------------------
    // ATTRIBUTES
    // ------------------------------------------------------------
    private int $id = 0;
    private string $title = '';
    private string $description = '';
    private string $type = 'MEETING';
    private string $eventDate = '';
    private string $place = '';
    private int $capacity = 50;
    private string $status = 'SCHEDULED';
    private ?int $projectId = null;
    private string $createdAt = '';

    // computed by the controller (JOIN / COUNT)
    private string $projectTitle = '';
    private string $projectGovernorate = '';
    private int $taken = 0;
    private int $waiting = 0;

    public const TYPES = ['CONSULTATION' => 'Consultation', 'MEETING' => 'Meeting', 'OPENING' => 'Opening'];
    public const STATUSES = ['SCHEDULED' => 'Scheduled', 'CANCELED' => 'Canceled'];

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getId(): int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function getDescription(): string { return $this->description; }
    public function getType(): string { return $this->type; }
    public function getEventDate(): string { return $this->eventDate; }
    public function getPlace(): string { return $this->place; }
    public function getCapacity(): int { return $this->capacity; }
    public function getStatus(): string { return $this->status; }
    public function getProjectId(): ?int { return $this->projectId; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getProjectTitle(): string { return $this->projectTitle; }
    public function getProjectGovernorate(): string { return $this->projectGovernorate; }
    public function getTaken(): int { return $this->taken; }
    public function getWaiting(): int { return $this->waiting; }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setId(int $id): void { $this->id = $id; }
    public function setTitle(string $title): void { $this->title = $title; }
    public function setDescription(string $description): void { $this->description = $description; }
    public function setType(string $type): void { $this->type = $type; }
    public function setEventDate(string $eventDate): void { $this->eventDate = $eventDate; }
    public function setPlace(string $place): void { $this->place = $place; }
    public function setCapacity(int $capacity): void { $this->capacity = $capacity; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function setProjectId(?int $projectId): void { $this->projectId = $projectId; }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }
    public function setProjectTitle(string $projectTitle): void { $this->projectTitle = $projectTitle; }
    public function setProjectGovernorate(string $projectGovernorate): void { $this->projectGovernorate = $projectGovernorate; }
    public function setTaken(int $taken): void { $this->taken = $taken; }
    public function setWaiting(int $waiting): void { $this->waiting = $waiting; }

    // ------------------------------------------------------------
    // READ-ONLY HELPERS (class diagram: isFull())
    // ------------------------------------------------------------
    /** No place left: every place is taken by an ACTIVE participation. */
    public function isFull(): bool { return $this->taken >= $this->capacity; }

    public function placesLeft(): int { return max(0, $this->capacity - $this->taken); }

    public function isPast(): bool { return strtotime($this->eventDate) <= time(); }

    public function isCanceled(): bool { return $this->status === 'CANCELED'; }

    /** Fill rate in % (taken / capacity). */
    public function fillRate(): int { return $this->capacity > 0 ? (int) min(100, round($this->taken / $this->capacity * 100)) : 0; }

    // ------------------------------------------------------------
    // CONVERT ARRAY (SQL row) TO OBJECT
    // ------------------------------------------------------------
    public static function fromArray(array $row): self
    {
        $event = new self();
        $event->setId((int) ($row['id'] ?? 0));
        $event->setTitle((string) ($row['title'] ?? ''));
        $event->setDescription((string) ($row['description'] ?? ''));
        $event->setType((string) ($row['type'] ?? 'MEETING'));
        $event->setEventDate((string) ($row['event_date'] ?? ''));
        $event->setPlace((string) ($row['place'] ?? ''));
        $event->setCapacity((int) ($row['capacity'] ?? 50));
        $event->setStatus((string) ($row['status'] ?? 'SCHEDULED'));
        $event->setProjectId(isset($row['project_id']) ? (int) $row['project_id'] : null);
        $event->setCreatedAt((string) ($row['created_at'] ?? ''));
        $event->setProjectTitle((string) ($row['project_title'] ?? ''));
        $event->setProjectGovernorate((string) ($row['project_governorate'] ?? ''));
        $event->setTaken((int) ($row['taken'] ?? 0));
        $event->setWaiting((int) ($row['waiting'] ?? 0));
        return $event;
    }
}
