<?php
/**
 * Model/ReclamationModel.php — Win Safe, entity 1: a problem reported by a citizen
 * (user_id → users, optional project_id → projects). Answered by Responses (entity 2).
 * Only private attributes + getters/setters + fromArray(). No SQL here.
 */
class ReclamationModel
{
    public const TYPES = ['INCIDENT' => 'Incident', 'DAMAGE' => 'Damage', 'SOS' => 'SOS · emergency'];
    public const STATUSES = ['SENT' => 'Sent', 'ONGOING' => 'In progress', 'DONE' => 'Done'];
    public const TYPE_BADGES = ['INCIDENT' => 'b-warn', 'DAMAGE' => 'b-violet', 'SOS' => 'b-bad'];
    public const STATUS_BADGES = ['SENT' => 'b-info', 'ONGOING' => 'b-warn', 'DONE' => 'b-ok'];

    private int $id = 0;
    private string $type = 'INCIDENT';
    private string $description = '';
    private string $location = '';
    private ?string $photoUrl = null;
    private string $status = 'SENT';
    private int $userId = 0;
    private ?int $projectId = null;
    private string $createdAt = '';
    private string $updatedAt = '';
    // read-only values filled by the joins (users, projects, responses)
    private string $clientName = '';
    private string $clientEmail = '';
    private string $projectTitle = '';
    private int $responsesCount = 0;
    private ?string $lastResponseAt = null;

    public function getId(): int { return $this->id; }
    public function getType(): string { return $this->type; }
    public function getTypeLabel(): string { return self::TYPES[$this->type] ?? $this->type; }
    public function getDescription(): string { return $this->description; }
    public function getLocation(): string { return $this->location; }
    public function getPhotoUrl(): ?string { return $this->photoUrl; }
    public function hasPhoto(): bool { return $this->photoUrl !== null && $this->photoUrl !== ''; }
    public function getStatus(): string { return $this->status; }
    public function getStatusLabel(): string { return self::STATUSES[$this->status] ?? $this->status; }
    public function getUserId(): int { return $this->userId; }
    public function getProjectId(): ?int { return $this->projectId; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getUpdatedAt(): string { return $this->updatedAt; }
    public function getClientName(): string { return $this->clientName; }
    public function getClientEmail(): string { return $this->clientEmail; }
    public function getProjectTitle(): string { return $this->projectTitle; }
    public function getResponsesCount(): int { return $this->responsesCount; }
    public function getLastResponseAt(): ?string { return $this->lastResponseAt; }

    /** The citizen can still change or cancel it: nobody has started working on it. */
    public function isEditable(): bool
    {
        return $this->status === 'SENT' && $this->responsesCount === 0;
    }

    /** An SOS still open is a priority for the agents. */
    public function isUrgent(): bool
    {
        return $this->type === 'SOS' && $this->status !== 'DONE';
    }

    public function setId(int $id): void { $this->id = $id; }
    public function setType(string $type): void { $this->type = $type; }
    public function setDescription(string $d): void { $this->description = $d; }
    public function setLocation(string $l): void { $this->location = $l; }
    public function setPhotoUrl(?string $p): void { $this->photoUrl = ($p === '' ? null : $p); }
    public function setStatus(string $s): void { $this->status = $s; }
    public function setUserId(int $id): void { $this->userId = $id; }
    public function setProjectId(?int $id): void { $this->projectId = $id ?: null; }
    public function setCreatedAt(string $c): void { $this->createdAt = $c; }
    public function setUpdatedAt(string $u): void { $this->updatedAt = $u; }
    public function setClientName(string $n): void { $this->clientName = $n; }
    public function setClientEmail(string $m): void { $this->clientEmail = $m; }
    public function setProjectTitle(string $t): void { $this->projectTitle = $t; }
    public function setResponsesCount(int $n): void { $this->responsesCount = $n; }
    public function setLastResponseAt(?string $d): void { $this->lastResponseAt = $d; }

    public static function fromArray(array $row): self
    {
        $r = new self();
        $r->setId((int) ($row['id'] ?? 0));
        $r->setType((string) ($row['type'] ?? 'INCIDENT'));
        $r->setDescription((string) ($row['description'] ?? ''));
        $r->setLocation((string) ($row['location'] ?? ''));
        $r->setPhotoUrl(isset($row['photo_url']) ? (string) $row['photo_url'] : null);
        $r->setStatus((string) ($row['status'] ?? 'SENT'));
        $r->setUserId((int) ($row['user_id'] ?? 0));
        $r->setProjectId(isset($row['project_id']) ? (int) $row['project_id'] : null);
        $r->setCreatedAt((string) ($row['created_at'] ?? ''));
        $r->setUpdatedAt((string) ($row['updated_at'] ?? ''));
        $r->setClientName((string) ($row['client_name'] ?? ''));
        $r->setClientEmail((string) ($row['client_email'] ?? ''));
        $r->setProjectTitle((string) ($row['project_title'] ?? ''));
        $r->setResponsesCount((int) ($row['responses_count'] ?? 0));
        $r->setLastResponseAt(isset($row['last_response_at']) ? (string) $row['last_response_at'] : null);
        return $r;
    }
}
