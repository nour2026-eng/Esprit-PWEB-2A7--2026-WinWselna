<?php
/**
 * Models/event/InvitationModel.php — Win Event: a citizen invites someone (by email) to an event
 * (table event_invitations). An invitation does not reserve a place: the invitee registers himself.
 * The JOIN done by Controllers/event/InvitationController.php fills the event and inviter columns.
 */
class InvitationModel
{
    private int $id = 0;
    private int $eventId = 0;
    private int $inviterId = 0;
    private string $inviteeEmail = '';
    private string $message = '';
    private string $status = 'PENDING';
    private string $createdAt = '';

    // filled by the JOIN (events, users)
    private string $eventTitle = '';
    private string $eventDate = '';
    private string $eventPlace = '';
    private string $eventStatus = 'SCHEDULED';
    private string $inviterName = '';

    public const STATUSES = ['PENDING' => 'Pending', 'ACCEPTED' => 'Accepted', 'DECLINED' => 'Declined'];
    public const MAX_PER_EVENT = 10;   // anti-spam: invitations one citizen can send for one event

    public function getId(): int { return $this->id; }
    public function getEventId(): int { return $this->eventId; }
    public function getInviterId(): int { return $this->inviterId; }
    public function getInviteeEmail(): string { return $this->inviteeEmail; }
    public function getMessage(): string { return $this->message; }
    public function getStatus(): string { return $this->status; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getEventTitle(): string { return $this->eventTitle; }
    public function getEventDate(): string { return $this->eventDate; }
    public function getEventPlace(): string { return $this->eventPlace; }
    public function getEventStatus(): string { return $this->eventStatus; }
    public function getInviterName(): string { return $this->inviterName; }

    public function setId(int $id): void { $this->id = $id; }
    public function setEventId(int $eventId): void { $this->eventId = $eventId; }
    public function setInviterId(int $inviterId): void { $this->inviterId = $inviterId; }
    public function setInviteeEmail(string $inviteeEmail): void { $this->inviteeEmail = $inviteeEmail; }
    public function setMessage(string $message): void { $this->message = $message; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }
    public function setEventTitle(string $eventTitle): void { $this->eventTitle = $eventTitle; }
    public function setEventDate(string $eventDate): void { $this->eventDate = $eventDate; }
    public function setEventPlace(string $eventPlace): void { $this->eventPlace = $eventPlace; }
    public function setEventStatus(string $eventStatus): void { $this->eventStatus = $eventStatus; }
    public function setInviterName(string $inviterName): void { $this->inviterName = $inviterName; }

    /** The invitation can still be used: pending, event scheduled and not started. */
    public function isOpen(): bool
    {
        return $this->status === 'PENDING' && $this->eventStatus === 'SCHEDULED' && strtotime($this->eventDate) > time();
    }

    public static function fromArray(array $row): self
    {
        $i = new self();
        $i->setId((int) ($row['id'] ?? 0));
        $i->setEventId((int) ($row['event_id'] ?? 0));
        $i->setInviterId((int) ($row['inviter_id'] ?? 0));
        $i->setInviteeEmail((string) ($row['invitee_email'] ?? ''));
        $i->setMessage((string) ($row['message'] ?? ''));
        $i->setStatus((string) ($row['status'] ?? 'PENDING'));
        $i->setCreatedAt((string) ($row['created_at'] ?? ''));
        $i->setEventTitle((string) ($row['event_title'] ?? ''));
        $i->setEventDate((string) ($row['event_date'] ?? ''));
        $i->setEventPlace((string) ($row['event_place'] ?? ''));
        $i->setEventStatus((string) ($row['event_status'] ?? 'SCHEDULED'));
        $i->setInviterName((string) ($row['inviter_name'] ?? ''));
        return $i;
    }
}
