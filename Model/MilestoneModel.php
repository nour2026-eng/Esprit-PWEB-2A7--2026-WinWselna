<?php
/**
 * Model/MilestoneModel.php — Win Projects, entity 2: one step of a project (project_id → projects).
 * Only private attributes + getters/setters + fromArray(). No SQL here.
 */
class MilestoneModel
{
    private int $id = 0;
    private string $title = '';
    private string $dueDate = '';            // Y-m-d
    private bool $isDone = false;
    private int $projectId = 0;
    private string $createdAt = '';
    // read-only values filled by the join with projects
    private string $projectTitle = '';
    private string $projectGovernorate = '';

    public function getId(): int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function getDueDate(): string { return $this->dueDate; }
    public function isDone(): bool { return $this->isDone; }
    public function getProjectId(): int { return $this->projectId; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getProjectTitle(): string { return $this->projectTitle; }
    public function getProjectGovernorate(): string { return $this->projectGovernorate; }

    /** Late = not done and the due date is passed. */
    public function isLate(): bool
    {
        return !$this->isDone && $this->dueDate !== '' && $this->dueDate < date('Y-m-d');
    }

    public function setId(int $id): void { $this->id = $id; }
    public function setTitle(string $title): void { $this->title = $title; }
    public function setDueDate(string $d): void { $this->dueDate = $d; }
    public function setIsDone(bool $done): void { $this->isDone = $done; }
    public function setProjectId(int $id): void { $this->projectId = $id; }
    public function setCreatedAt(string $c): void { $this->createdAt = $c; }
    public function setProjectTitle(string $t): void { $this->projectTitle = $t; }
    public function setProjectGovernorate(string $g): void { $this->projectGovernorate = $g; }

    public static function fromArray(array $row): self
    {
        $m = new self();
        $m->setId((int) ($row['id'] ?? 0));
        $m->setTitle((string) ($row['title'] ?? ''));
        $m->setDueDate((string) ($row['due_date'] ?? ''));
        $m->setIsDone((bool) ($row['is_done'] ?? false));
        $m->setProjectId((int) ($row['project_id'] ?? 0));
        $m->setCreatedAt((string) ($row['created_at'] ?? ''));
        $m->setProjectTitle((string) ($row['project_title'] ?? ''));
        $m->setProjectGovernorate((string) ($row['project_governorate'] ?? ''));
        return $m;
    }
}
