<?php
/**
 * Model/ProposalModel.php — an event proposed by a citizen (Win Event, A3). Read-only object filled by ProposalController
 * (columns of event_proposals + author, number of votes, "did I vote"). No SQL here.
 * VOTING → PENDING (enough votes) → ACCEPTED (an event is created) or REFUSED · VOTING → EXPIRED (not enough votes in time)
 */
class ProposalModel
{
    public const STATUSES = [
        'VOTING'   => ['b-info', 'Open for votes'],
        'PENDING'  => ['b-warn', 'Waiting for the administration'],
        'ACCEPTED' => ['b-ok', 'Accepted'],
        'REFUSED'  => ['b-bad', 'Refused'],
        'EXPIRED'  => ['b-gray', 'Expired'],
    ];

    private function __construct(private array $row)
    {
    }

    public static function fromArray(array $row): self
    {
        return new self($row);
    }

    public function getId(): int { return (int) $this->row['id']; }
    public function getUserId(): int { return (int) $this->row['user_id']; }
    public function getTitle(): string { return $this->row['title']; }
    public function getDescription(): string { return (string) $this->row['description']; }
    public function getType(): string { return $this->row['type']; }
    public function getPlace(): string { return $this->row['place']; }
    public function getLatitude(): float { return (float) $this->row['latitude']; }
    public function getLongitude(): float { return (float) $this->row['longitude']; }
    public function getGovernorate(): string { return $this->row['governorate']; }
    public function getWantedDate(): string { return $this->row['wanted_date']; }
    public function isOutdoor(): bool { return (bool) $this->row['is_outdoor']; }
    public function getStatus(): string { return $this->row['status']; }
    public function getRefusalReason(): string { return (string) $this->row['refusal_reason']; }
    public function getEventId(): ?int { return $this->row['event_id'] === null ? null : (int) $this->row['event_id']; }
    public function getCreatedAt(): string { return $this->row['created_at']; }
    public function getAuthorFullName(): string { return (string) ($this->row['full_name'] ?? ''); }
    public function getVotes(): int { return (int) ($this->row['votes'] ?? 0); }
    public function hasMyVote(): bool { return !empty($this->row['my_vote']); }

    public function daysLeft(): int
    {
        return max(0, (int) ceil((strtotime($this->getCreatedAt()) + ProposalController::VOTE_DAYS * 86400 - time()) / 86400));
    }

    public function votePercent(): int
    {
        return min(100, (int) round($this->getVotes() / PROPOSAL_VOTES * 100));
    }
}
