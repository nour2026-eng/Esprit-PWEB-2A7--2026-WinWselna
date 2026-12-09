<?php
/**
 * Model/ResponseModel.php — Win Safe, entity 2: the answer of an agent (or an administrator) to a
 * reclamation (reclamation_id → reclamations, agent_id → users, SET NULL when the author is deleted).
 * Only private attributes + getters/setters + fromArray(). No SQL here.
 */
class ResponseModel
{
    private int $id = 0;
    private string $message = '';
    private int $reclamationId = 0;
    private ?int $agentId = null;
    private string $createdAt = '';
    // read-only values filled by the joins (users, reclamations)
    private string $agentName = '';
    private string $agentRole = '';
    private string $reclamationType = '';
    private string $reclamationLocation = '';
    private string $reclamationStatus = '';
    private string $clientName = '';

    public function getId(): int { return $this->id; }
    public function getMessage(): string { return $this->message; }
    public function getReclamationId(): int { return $this->reclamationId; }
    public function getAgentId(): ?int { return $this->agentId; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getAgentName(): string { return $this->agentName !== '' ? $this->agentName : 'Deleted account'; }
    public function getAgentRole(): string { return $this->agentRole; }
    public function getReclamationType(): string { return $this->reclamationType; }
    public function getReclamationLocation(): string { return $this->reclamationLocation; }
    public function getReclamationStatus(): string { return $this->reclamationStatus; }
    public function getClientName(): string { return $this->clientName; }

    /** A response can be changed only while its reclamation is not closed. */
    public function isEditable(): bool
    {
        return $this->reclamationStatus !== 'DONE';
    }

    public function setId(int $id): void { $this->id = $id; }
    public function setMessage(string $m): void { $this->message = $m; }
    public function setReclamationId(int $id): void { $this->reclamationId = $id; }
    public function setAgentId(?int $id): void { $this->agentId = $id ?: null; }
    public function setCreatedAt(string $c): void { $this->createdAt = $c; }
    public function setAgentName(string $n): void { $this->agentName = $n; }
    public function setAgentRole(string $r): void { $this->agentRole = $r; }
    public function setReclamationType(string $t): void { $this->reclamationType = $t; }
    public function setReclamationLocation(string $l): void { $this->reclamationLocation = $l; }
    public function setReclamationStatus(string $s): void { $this->reclamationStatus = $s; }
    public function setClientName(string $n): void { $this->clientName = $n; }

    public static function fromArray(array $row): self
    {
        $r = new self();
        $r->setId((int) ($row['id'] ?? 0));
        $r->setMessage((string) ($row['message'] ?? ''));
        $r->setReclamationId((int) ($row['reclamation_id'] ?? 0));
        $r->setAgentId(isset($row['agent_id']) ? (int) $row['agent_id'] : null);
        $r->setCreatedAt((string) ($row['created_at'] ?? ''));
        $r->setAgentName((string) ($row['agent_name'] ?? ''));
        $r->setAgentRole((string) ($row['agent_role'] ?? ''));
        $r->setReclamationType((string) ($row['reclamation_type'] ?? ''));
        $r->setReclamationLocation((string) ($row['reclamation_location'] ?? ''));
        $r->setReclamationStatus((string) ($row['reclamation_status'] ?? ''));
        $r->setClientName((string) ($row['client_name'] ?? ''));
        return $r;
    }
}
