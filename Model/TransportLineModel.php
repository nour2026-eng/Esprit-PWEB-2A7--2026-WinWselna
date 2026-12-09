<?php
/**
 * Model/TransportLineModel.php — Win Transport, entity 1: ONE transport line (bus, metro, train, louage).
 * Only private attributes + getters/setters + fromArray() + small helpers. No SQL (that is in the controller).
 * Table `transport_lines`: 1 line → N tickets (tickets.line_id), optional link to a project (project_id, SET NULL).
 */
class TransportLineModel
{
    public const TYPES    = ['BUS' => 'Bus', 'METRO' => 'Metro', 'TRAIN' => 'Train', 'LOUAGE' => 'Louage'];
    public const STATUSES = ['ACTIVE' => 'Active', 'DISRUPTED' => 'Disrupted', 'SUSPENDED' => 'Suspended'];
    public const TYPE_BADGES   = ['BUS' => 'b-info', 'METRO' => 'b-violet', 'TRAIN' => 'b-ok', 'LOUAGE' => 'b-warn'];
    public const STATUS_BADGES = ['ACTIVE' => 'b-ok', 'DISRUPTED' => 'b-warn', 'SUSPENDED' => 'b-bad'];

    // ---- columns of transport_lines ----
    private int $id = 0;
    private string $name = '';
    private string $type = 'BUS';
    private string $departure = '';
    private string $arrival = '';
    private string $governorate = '';
    private float $fare = 0.0;
    private ?int $frequencyMin = null;
    private string $status = 'ACTIVE';
    private ?int $projectId = null;
    private string $createdAt = '';

    // ---- read-only fields filled by the JOIN / sub-queries of the controller ----
    private ?string $projectTitle = null;
    private int $ticketsCount = 0;      // every ticket of the line
    private int $upcomingValid = 0;     // VALID tickets with travel_date >= today
    private float $revenue = 0.0;       // sum of VALID + USED tickets (canceled ones are refunded)

    public static function fromArray(array $row): self
    {
        $l = new self();
        $l->id = (int) ($row['id'] ?? 0);
        $l->name = (string) ($row['name'] ?? '');
        $l->type = (string) ($row['type'] ?? 'BUS');
        $l->departure = (string) ($row['departure'] ?? '');
        $l->arrival = (string) ($row['arrival'] ?? '');
        $l->governorate = (string) ($row['governorate'] ?? '');
        $l->fare = (float) ($row['fare'] ?? 0);
        $l->frequencyMin = isset($row['frequency_min']) ? (int) $row['frequency_min'] : null;
        $l->status = (string) ($row['status'] ?? 'ACTIVE');
        $l->projectId = isset($row['project_id']) ? (int) $row['project_id'] : null;
        $l->createdAt = (string) ($row['created_at'] ?? '');
        $l->projectTitle = isset($row['project_title']) ? (string) $row['project_title'] : null;
        $l->ticketsCount = (int) ($row['tickets_count'] ?? 0);
        $l->upcomingValid = (int) ($row['upcoming_valid'] ?? 0);
        $l->revenue = (float) ($row['revenue'] ?? 0);
        return $l;
    }

    // ---- getters ----
    public function getId(): int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getType(): string { return $this->type; }
    public function getDeparture(): string { return $this->departure; }
    public function getArrival(): string { return $this->arrival; }
    public function getGovernorate(): string { return $this->governorate; }
    public function getFare(): float { return $this->fare; }
    public function getFrequencyMin(): ?int { return $this->frequencyMin; }
    public function getStatus(): string { return $this->status; }
    public function getProjectId(): ?int { return $this->projectId; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getProjectTitle(): ?string { return $this->projectTitle; }
    public function getTicketsCount(): int { return $this->ticketsCount; }
    public function getUpcomingValid(): int { return $this->upcomingValid; }
    public function getRevenue(): float { return $this->revenue; }

    // ---- setters ----
    public function setId(int $id): void { $this->id = $id; }
    public function setName(string $name): void { $this->name = $name; }
    public function setType(string $type): void { $this->type = $type; }
    public function setDeparture(string $departure): void { $this->departure = $departure; }
    public function setArrival(string $arrival): void { $this->arrival = $arrival; }
    public function setGovernorate(string $governorate): void { $this->governorate = $governorate; }
    public function setFare(float $fare): void { $this->fare = $fare; }
    public function setFrequencyMin(?int $frequencyMin): void { $this->frequencyMin = $frequencyMin; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function setProjectId(?int $projectId): void { $this->projectId = $projectId; }

    // ---- helpers used by the views ----
    public function getTypeLabel(): string { return self::TYPES[$this->type] ?? $this->type; }
    public function getStatusLabel(): string { return self::STATUSES[$this->status] ?? $this->status; }
    public function getTypeBadge(): string { return self::TYPE_BADGES[$this->type] ?? 'b-gray'; }
    public function getStatusBadge(): string { return self::STATUS_BADGES[$this->status] ?? 'b-gray'; }

    /** Business rule: tickets can be sold only on a line that is not suspended. */
    public function isBookable(): bool { return $this->status !== 'SUSPENDED'; }

    /** Fare with 3 decimals (millimes), e.g. 0.800 */
    public function getFareLabel(): string { return number_format($this->fare, 3, '.', ' '); }

    /** Short code shown in the coloured square of the line card, e.g. "Bus 28" → "28", "Metro 4" → "4" */
    public function getShortCode(): string
    {
        if (preg_match('/(\d+[A-Za-z]?)/', $this->name, $m)) {
            return $m[1];
        }
        return mb_strtoupper(mb_substr($this->name, 0, 2));
    }
}
