<?php
/**
 * Model/JobOfferModel.php
 * Represents ONE job offer of Win Jobs (table job_offers), created for a public project (project_id).
 * Only private attributes + getters/setters + fromArray(). No SQL here (that belongs to JobOfferController).
 */
class JobOfferModel
{
    // ------------------------------------------------------------
    // ATTRIBUTES (columns of job_offers)
    // ------------------------------------------------------------
    private int $id = 0;
    private string $title = '';
    private string $description = '';
    private string $contractType = 'CDD';     // CDD | CDI
    private int $positions = 1;
    private ?float $salary = null;            // monthly, TND
    private string $deadline = '';            // YYYY-MM-DD
    private int $projectId = 0;
    private string $createdAt = '';

    // ------------------------------------------------------------
    // READ-ONLY FIELDS filled by the joins of the controller
    // ------------------------------------------------------------
    private string $projectTitle = '';
    private string $projectGovernorate = '';
    private int $applicationsCount = 0;
    private int $acceptedCount = 0;           // applications with status OK

    public const CONTRACTS = ['CDD', 'CDI'];

    public function __construct()
    {
    }

    // ------------------------------------------------------------
    // GETTERS
    // ------------------------------------------------------------
    public function getId(): int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function getDescription(): string { return $this->description; }
    public function getContractType(): string { return $this->contractType; }
    public function getPositions(): int { return $this->positions; }
    public function getSalary(): ?float { return $this->salary; }
    public function getDeadline(): string { return $this->deadline; }
    public function getProjectId(): int { return $this->projectId; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getProjectTitle(): string { return $this->projectTitle; }
    public function getProjectGovernorate(): string { return $this->projectGovernorate; }
    public function getApplicationsCount(): int { return $this->applicationsCount; }
    public function getAcceptedCount(): int { return $this->acceptedCount; }

    /** Positions still free: positions − accepted applications (never below 0). */
    public function getPositionsLeft(): int
    {
        return max(0, $this->positions - $this->acceptedCount);
    }

    /** Whole days until the deadline (0 = today, negative = passed). */
    public function getDaysLeft(): int
    {
        if ($this->deadline === '') {
            return -1;
        }
        $today = new DateTimeImmutable('today');
        $end = new DateTimeImmutable($this->deadline);
        return (int) $today->diff($end)->format('%r%a');
    }

    /** Open = deadline today or later AND accepted applications < positions. */
    public function isOpen(): bool
    {
        return $this->getDaysLeft() >= 0 && $this->acceptedCount < $this->positions;
    }

    // ------------------------------------------------------------
    // SETTERS
    // ------------------------------------------------------------
    public function setId(int $id): void { $this->id = $id; }
    public function setTitle(string $title): void { $this->title = $title; }
    public function setDescription(?string $description): void { $this->description = (string) $description; }
    public function setContractType(string $contractType): void { $this->contractType = $contractType; }
    public function setPositions(int $positions): void { $this->positions = $positions; }
    public function setSalary(?float $salary): void { $this->salary = $salary; }
    public function setDeadline(string $deadline): void { $this->deadline = $deadline; }
    public function setProjectId(int $projectId): void { $this->projectId = $projectId; }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }
    public function setProjectTitle(string $projectTitle): void { $this->projectTitle = $projectTitle; }
    public function setProjectGovernorate(string $projectGovernorate): void { $this->projectGovernorate = $projectGovernorate; }
    public function setApplicationsCount(int $n): void { $this->applicationsCount = $n; }
    public function setAcceptedCount(int $n): void { $this->acceptedCount = $n; }

    // ------------------------------------------------------------
    // CONVERT ARRAY (SQL row) TO OBJECT
    // ------------------------------------------------------------
    public static function fromArray(array $row): self
    {
        $o = new self();
        $o->setId((int) ($row['id'] ?? 0));
        $o->setTitle((string) ($row['title'] ?? ''));
        $o->setDescription(isset($row['description']) ? (string) $row['description'] : '');
        $o->setContractType((string) ($row['contract_type'] ?? 'CDD'));
        $o->setPositions((int) ($row['positions'] ?? 1));
        $o->setSalary(isset($row['salary']) ? (float) $row['salary'] : null);
        $o->setDeadline((string) ($row['deadline'] ?? ''));
        $o->setProjectId((int) ($row['project_id'] ?? 0));
        $o->setCreatedAt((string) ($row['created_at'] ?? ''));
        $o->setProjectTitle((string) ($row['project_title'] ?? ''));
        $o->setProjectGovernorate((string) ($row['project_governorate'] ?? ''));
        $o->setApplicationsCount((int) ($row['applications_count'] ?? 0));
        $o->setAcceptedCount((int) ($row['accepted_count'] ?? 0));
        return $o;
    }
}
