<?php
/**
 * Models/event/GuestModel.php — Win Event: a guest who comes with a citizen (table participation_guests).
 * Each guest takes one place of the event. Only private attributes + getters/setters + fromArray().
 */
class GuestModel
{
    private int $id = 0;
    private int $participationId = 0;
    private string $fullName = '';
    private string $email = '';
    private string $phone = '';

    public const MAX_PER_REGISTRATION = 3;

    public function getId(): int { return $this->id; }
    public function getParticipationId(): int { return $this->participationId; }
    public function getFullName(): string { return $this->fullName; }
    public function getEmail(): string { return $this->email; }
    public function getPhone(): string { return $this->phone; }

    public function setId(int $id): void { $this->id = $id; }
    public function setParticipationId(int $participationId): void { $this->participationId = $participationId; }
    public function setFullName(string $fullName): void { $this->fullName = $fullName; }
    public function setEmail(string $email): void { $this->email = $email; }
    public function setPhone(string $phone): void { $this->phone = $phone; }

    public static function fromArray(array $row): self
    {
        $g = new self();
        $g->setId((int) ($row['id'] ?? 0));
        $g->setParticipationId((int) ($row['participation_id'] ?? 0));
        $g->setFullName((string) ($row['full_name'] ?? ''));
        $g->setEmail((string) ($row['email'] ?? ''));
        $g->setPhone((string) ($row['phone'] ?? ''));
        return $g;
    }
}
