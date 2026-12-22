<?php
/** Model/CommunityPostModel.php — a post of the community (Win News), with its author, reactions and comments count. */
class CommunityPostModel
{
    /** topic => [label, colour class of the badge] */
    public const TOPICS = [
        'NEIGHBOURHOOD' => 'My neighbourhood',
        'IDEA'          => 'Idea for the city',
        'QUESTION'      => 'Question',
        'GOOD_NEWS'     => 'Good news',
        'MUTUAL_AID'    => 'Mutual aid',
    ];
    /** reaction => [emoji, label] */
    public const REACTIONS = [
        'LIKE'  => ['👍', 'Like'],
        'LOVE'  => ['❤️', 'Love'],
        'BRAVO' => ['👏', 'Bravo'],
        'WOW'   => ['😮', 'Wow'],
        'SAD'   => ['😢', 'Sad'],
    ];
    public const STATUSES = ['PENDING' => ['b-warn', 'Waiting for approval'], 'APPROVED' => ['b-ok', 'Published'], 'REJECTED' => ['b-bad', 'Refused']];

    private array $row;
    /** @var array<string,int> */
    private array $reactions = [];
    private ?string $myReaction = null;

    public function __construct(array $row)
    {
        $this->row = $row;
    }

    public function getId(): int { return (int) $this->row['id']; }
    public function getUserId(): int { return (int) $this->row['user_id']; }
    public function getTopic(): string { return (string) $this->row['topic']; }
    public function getTopicLabel(): string { return self::TOPICS[$this->getTopic()] ?? $this->getTopic(); }
    public function getContent(): string { return (string) $this->row['content']; }
    public function getLang(): string { return (string) $this->row['lang']; }
    public function getImage(): ?string { return $this->row['image'] ?: null; }
    public function getStatus(): string { return (string) $this->row['status']; }
    public function getFlag(): string { return (string) ($this->row['flag'] ?? ''); }
    public function getRejectReason(): string { return (string) ($this->row['reject_reason'] ?? ''); }
    public function getCreatedAt(): string { return (string) $this->row['created_at']; }
    /** Date shown on the website: when the post became visible. */
    public function getDate(): string { return (string) ($this->row['reviewed_at'] ?? $this->row['created_at']); }
    public function getAuthorFullName(): string { return (string) ($this->row['full_name'] ?? ''); }
    public function getAuthorName(): string { return self::publicName($this->getAuthorFullName()); }
    public function getAuthorGovernorate(): string { return (string) ($this->row['governorate'] ?? ''); }
    public function getReviewer(): string { return (string) ($this->row['reviewer'] ?? ''); }
    public function getCommentsCount(): int { return (int) ($this->row['comments'] ?? 0); }

    public function setReactions(array $counts, ?string $mine): void { $this->reactions = $counts; $this->myReaction = $mine; }
    public function getReactions(): array { return $this->reactions; }
    public function getReactionsTotal(): int { return array_sum($this->reactions); }
    public function getMyReaction(): ?string { return $this->myReaction; }

    /** On the website a citizen is shown as "Nour H.": the full name stays private. */
    public static function publicName(string $full): string
    {
        $p = preg_split('/\s+/u', trim($full), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        return $p[0] . (count($p) > 1 ? ' ' . mb_strtoupper(mb_substr(end($p), 0, 1)) . '.' : '');
    }

    public static function initials(string $full): string
    {
        $p = preg_split('/\s+/u', trim($full), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        return mb_strtoupper(mb_substr($p[0], 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
    }
}
