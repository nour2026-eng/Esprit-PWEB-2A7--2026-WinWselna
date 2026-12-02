<?php
/**
 * Model/ProjectModel.php — Win Projects, entity 1: a public project (the "hub" linked to milestones,
 * articles, reclamations, transport lines, events and job offers).
 * Only private attributes + getters/setters + fromArray(). No SQL here.
 */
class ProjectModel
{
    private int $id = 0;
    private string $title = '';
    private string $description = '';
    private string $governorate = '';
    private float $budget = 0.0;
    private int $progress = 0;               // 0..100 (%), recalculated from the milestones when there are some
    private string $status = 'PLANNED';      // PLANNED | ACTIVE | DONE
    private ?string $startDate = null;       // Y-m-d
    private ?string $plannedEnd = null;      // Y-m-d
    private ?string $imageUrl = null;        // file name in uploads/projects/
    private string $createdAt = '';
    // read-only values filled by joins / counts (not columns of the table)
    private int $milestonesTotal = 0;
    private int $milestonesDone = 0;

    public const STATUSES = ['PLANNED' => 'Planned', 'ACTIVE' => 'In progress', 'DONE' => 'Done'];

    public function getId(): int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function getDescription(): string { return $this->description; }
    public function getGovernorate(): string { return $this->governorate; }
    public function getBudget(): float { return $this->budget; }
    public function getProgress(): int { return $this->progress; }
    public function getStatus(): string { return $this->status; }
    public function getStatusLabel(): string { return self::STATUSES[$this->status] ?? $this->status; }
    public function getStartDate(): ?string { return $this->startDate; }
    public function getPlannedEnd(): ?string { return $this->plannedEnd; }
    public function getImageUrl(): ?string { return $this->imageUrl; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getMilestonesTotal(): int { return $this->milestonesTotal; }
    public function getMilestonesDone(): int { return $this->milestonesDone; }

    /** Late = not done and the planned end date is passed. */
    public function isLate(): bool
    {
        return $this->status !== 'DONE' && $this->plannedEnd !== null && $this->plannedEnd < date('Y-m-d');
    }

    public function setId(int $id): void { $this->id = $id; }
    public function setTitle(string $title): void { $this->title = $title; }
    public function setDescription(string $description): void { $this->description = $description; }
    public function setGovernorate(string $governorate): void { $this->governorate = $governorate; }
    public function setBudget(float $budget): void { $this->budget = $budget; }
    public function setProgress(int $progress): void { $this->progress = max(0, min(100, $progress)); }
    public function setStatus(string $status): void { $this->status = $status; }
    public function setStartDate(?string $d): void { $this->startDate = ($d === '' ? null : $d); }
    public function setPlannedEnd(?string $d): void { $this->plannedEnd = ($d === '' ? null : $d); }
    public function setImageUrl(?string $f): void { $this->imageUrl = ($f === '' ? null : $f); }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }
    public function setMilestonesTotal(int $n): void { $this->milestonesTotal = $n; }
    public function setMilestonesDone(int $n): void { $this->milestonesDone = $n; }

    public static function fromArray(array $row): self
    {
        $p = new self();
        $p->setId((int) ($row['id'] ?? 0));
        $p->setTitle((string) ($row['title'] ?? ''));
        $p->setDescription((string) ($row['description'] ?? ''));
        $p->setGovernorate((string) ($row['governorate'] ?? ''));
        $p->setBudget((float) ($row['budget'] ?? 0));
        $p->setProgress((int) ($row['progress'] ?? 0));
        $p->setStatus((string) ($row['status'] ?? 'PLANNED'));
        $p->setStartDate(isset($row['start_date']) ? (string) $row['start_date'] : null);
        $p->setPlannedEnd(isset($row['planned_end']) ? (string) $row['planned_end'] : null);
        $p->setImageUrl(isset($row['image_url']) ? (string) $row['image_url'] : null);
        $p->setCreatedAt((string) ($row['created_at'] ?? ''));
        $p->setMilestonesTotal((int) ($row['milestones_total'] ?? 0));
        $p->setMilestonesDone((int) ($row['milestones_done'] ?? 0));
        return $p;
    }
}
