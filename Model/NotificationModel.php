<?php
/**
 * Model/NotificationModel.php — a notification shown to a citizen on the website
 * (registration confirmed, waiting list, a place was freed for you, reminder, event canceled…).
 * The same message is also sent by mail and by SMS (Controller/event/EventNotifier.php).
 */
class NotificationModel
{
    private int $id = 0;
    private int $userId = 0;
    private string $type = '';
    private string $title = '';
    private string $message = '';
    private string $link = '';
    private bool $read = false;
    private string $createdAt = '';

    public const TYPES = [
        'REGISTERED'     => ['i-check', 'b-ok'],
        'WAITLIST'       => ['i-clock', 'b-warn'],
        'PROMOTED'       => ['i-ticket', 'b-ok'],
        'REMINDER'       => ['i-bell', 'b-info'],
        'EVENT_CANCELED' => ['i-close', 'b-bad'],
        'CHECKED_IN'     => ['i-check', 'b-ok'],
        // Win Event: date or place changed / weather risk (admin) / citizen proposals / badge earned
        'EVENT_CHANGED'  => ['i-calendar', 'b-warn'],
        'WEATHER'        => ['i-ban', 'b-bad'],
        'PROPOSAL_READY' => ['i-flag', 'b-info'],
        'PROPOSAL_OK'    => ['i-check', 'b-ok'],
        'PROPOSAL_NO'    => ['i-close', 'b-bad'],
        'BADGE'          => ['i-trophy', 'b-ok'],
        // Win Safe SOS (SosController): staff alerted / citizen told his alert is handled / citizen safe now
        'SOS'            => ['i-sos', 'b-bad'],
        'SOS_TAKEN'      => ['i-check', 'b-ok'],
        'SOS_SAFE'       => ['i-check', 'b-ok'],
        // Win News community (CommunityController): post to review (staff) / published / refused / new comment (author)
        'COMMUNITY_NEW'   => ['i-chat', 'b-info'],
        'COMMUNITY_OK'    => ['i-check', 'b-ok'],
        'COMMUNITY_NO'    => ['i-close', 'b-bad'],
        'COMMUNITY_REPLY' => ['i-chat', 'b-info'],
    ];

    public function getId(): int { return $this->id; }
    public function getUserId(): int { return $this->userId; }
    public function getType(): string { return $this->type; }
    public function getTitle(): string { return $this->title; }
    public function getMessage(): string { return $this->message; }
    public function getLink(): string { return $this->link; }
    public function isRead(): bool { return $this->read; }
    public function getCreatedAt(): string { return $this->createdAt; }

    public function setId(int $id): void { $this->id = $id; }
    public function setUserId(int $userId): void { $this->userId = $userId; }
    public function setType(string $type): void { $this->type = $type; }
    public function setTitle(string $title): void { $this->title = $title; }
    public function setMessage(string $message): void { $this->message = $message; }
    public function setLink(string $link): void { $this->link = $link; }
    public function setRead(bool $read): void { $this->read = $read; }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }

    /** Icon of the notification (sprite id). */
    public function icon(): string { return self::TYPES[$this->type][0] ?? 'i-bell'; }

    public static function fromArray(array $row): self
    {
        $n = new self();
        $n->setId((int) ($row['id'] ?? 0));
        $n->setUserId((int) ($row['user_id'] ?? 0));
        $n->setType((string) ($row['type'] ?? ''));
        $n->setTitle((string) ($row['title'] ?? ''));
        $n->setMessage((string) ($row['message'] ?? ''));
        $n->setLink((string) ($row['link'] ?? ''));
        $n->setRead((bool) ($row['is_read'] ?? false));
        $n->setCreatedAt((string) ($row['created_at'] ?? ''));
        return $n;
    }
}
