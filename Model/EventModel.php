<?php
/**
 * Model/EventModel.php — Win Event, entity 1.
 * Represents ONE public event (consultation, meeting, opening), optionally about a project.
 * Only private attributes + getters/setters + fromArray() + small read-only helpers on its own data.
 * No SQL here (that belongs to Controller/EventController.php).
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
    // A1 position · A2 duration, version of the calendar file · A4 weather
    private ?float $latitude = null;
    private ?float $longitude = null;
    private string $governorate = '';
    private int $durationMinutes = 120;
    private bool $outdoor = false;
    private string $weatherStatus = '';
    private array $weather = [];
    private bool $weatherKept = false;
    private int $icsSequence = 0;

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

    public function getLatitude(): ?float { return $this->latitude; }
    public function getLongitude(): ?float { return $this->longitude; }
    public function hasPosition(): bool { return $this->latitude !== null && $this->longitude !== null; }
    public function getGovernorate(): string { return $this->governorate; }
    public function getDurationMinutes(): int { return $this->durationMinutes; }
    public function isOutdoor(): bool { return $this->outdoor; }
    /** Forecast of an outdoor event: temp, rain, prob, wind, code, reasons ([] = not checked yet). */
    public function getWeather(): array { return $this->weather; }
    public function isWeatherRisk(): bool { return $this->weatherStatus === 'RISK'; }
    public function isWeatherKept(): bool { return $this->weatherKept; }
    public function getIcsSequence(): int { return $this->icsSequence; }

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

    public function setPosition(?float $latitude, ?float $longitude, string $governorate): void
    {
        $this->latitude = $latitude;
        $this->longitude = $longitude;
        $this->governorate = $governorate;
    }
    public function setDurationMinutes(int $minutes): void { $this->durationMinutes = $minutes; }
    public function setOutdoor(bool $outdoor): void { $this->outdoor = $outdoor; }
    public function setWeather(string $status, string $json, bool $kept): void
    {
        $this->weatherStatus = $status;
        $this->weather = json_decode($json, true) ?: [];
        $this->weatherKept = $kept;
    }
    public function setIcsSequence(int $icsSequence): void { $this->icsSequence = $icsSequence; }

    // ------------------------------------------------------------
    // READ-ONLY HELPERS (class diagram: isFull())
    // ------------------------------------------------------------
    /** No place left: every place is taken by an ACTIVE participation. */
    public function isFull(): bool { return $this->taken >= $this->capacity; }

    public function placesLeft(): int { return max(0, $this->capacity - $this->taken); }

    public function startsAt(): int { return (int) strtotime($this->eventDate); }

    public function endsAt(): int { return $this->startsAt() + $this->durationMinutes * 60; }

    /** Colour of the marker on the map (A1.3): 'free' places left · 'full' waiting list · 'closed' registrations closed (R10). */
    public function mapState(): string
    {
        return $this->startsAt() - 3600 <= time() ? 'closed' : ($this->isFull() || $this->waiting > 0 ? 'full' : 'free');
    }

    /** "2 h", "1 h 30", "45 min" */
    public function durationLabel(): string
    {
        $h = intdiv($this->durationMinutes, 60);
        $m = $this->durationMinutes % 60;
        return $h === 0 ? "$m min" : ($m === 0 ? "$h h" : sprintf('%d h %02d', $h, $m));
    }

    /** ☀️ ⛅ 🌧️ ⛈️… from the WMO code of the forecast, '' when it was not checked. */
    public function weatherIcon(): string
    {
        if (!$this->weather) {
            return '';
        }
        $c = (int) $this->weather['code'];
        return match (true) {
            $c <= 1 => '☀️', $c <= 3 => '⛅', $c <= 48 => '🌫️', $c >= 95 => '⛈️', ($c >= 71 && $c <= 77) || $c === 85 || $c === 86 => '🌨️', default => '🌧️',
        };
    }

    /** "17 °C · rain 4 mm (80%) · wind 35 km/h" */
    public function weatherText(): string
    {
        $w = $this->weather;
        return $w ? $w['temp'] . ' °C · rain ' . $w['rain'] . ' mm (' . $w['prob'] . '%) · wind ' . $w['wind'] . ' km/h' : '';
    }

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
        $event->setPosition(isset($row['latitude']) ? (float) $row['latitude'] : null, isset($row['longitude']) ? (float) $row['longitude'] : null,
                            (string) ($row['governorate'] ?? ''));
        $event->setDurationMinutes((int) ($row['duration_minutes'] ?? 120));
        $event->setOutdoor((bool) ($row['is_outdoor'] ?? false));
        $event->setWeather((string) ($row['weather_status'] ?? ''), (string) ($row['weather_details'] ?? ''), (bool) ($row['weather_kept'] ?? false));
        $event->setIcsSequence((int) ($row['ics_sequence'] ?? 0));
        return $event;
    }
}
