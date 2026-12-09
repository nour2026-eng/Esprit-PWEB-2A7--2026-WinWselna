<?php
/**
 * Model/ArticleModel.php — Win News, entity 2: an official article, classified by ONE category
 * (category_id, required) and optionally about ONE public project (project_id, SET NULL).
 * Only private attributes + getters/setters + fromArray() + small display helpers. No SQL here.
 */
class ArticleModel
{
    private int $id = 0;
    private string $title = '';
    private string $content = '';
    private ?string $imageUrl = null;         // file name in uploads/articles/
    private string $status = 'DRAFT';         // DRAFT | PUBLISHED
    private ?string $publishedAt = null;      // Y-m-d H:i:s, set by the server when the article is published
    private int $categoryId = 0;
    private ?int $projectId = null;
    private string $createdAt = '';
    // read-only values filled by joins (not columns of the table)
    private string $categoryName = '';
    private ?string $projectTitle = null;

    public const STATUSES = ['DRAFT' => 'Draft', 'PUBLISHED' => 'Published'];
    /** States shown to the administrator: a published article whose date is not reached yet is "Scheduled". */
    public const STATES = ['DRAFT' => 'Draft', 'SCHEDULED' => 'Scheduled', 'PUBLISHED' => 'Published'];
    public const WORDS_PER_MINUTE = 200;

    public function getId(): int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function getContent(): string { return $this->content; }
    public function getImageUrl(): ?string { return $this->imageUrl; }
    public function getStatus(): string { return $this->status; }
    public function getPublishedAt(): ?string { return $this->publishedAt; }
    public function getCategoryId(): int { return $this->categoryId; }
    public function getProjectId(): ?int { return $this->projectId; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getCategoryName(): string { return $this->categoryName; }
    public function getProjectTitle(): ?string { return $this->projectTitle; }

    /** Published with a publication date in the future: not visible on the site yet. */
    public function isScheduled(): bool
    {
        return $this->status === 'PUBLISHED' && $this->publishedAt !== null && $this->publishedAt > date('Y-m-d H:i:s');
    }

    /** Visible on the website = published AND publication date reached. */
    public function isVisible(): bool
    {
        return $this->status === 'PUBLISHED' && !$this->isScheduled();
    }

    /** DRAFT | SCHEDULED | PUBLISHED (key of STATES). */
    public function getState(): string
    {
        return $this->status === 'DRAFT' ? 'DRAFT' : ($this->isScheduled() ? 'SCHEDULED' : 'PUBLISHED');
    }

    public function getStateLabel(): string { return self::STATES[$this->getState()]; }

    /** Reading time in minutes (200 words per minute, at least 1). */
    public function getReadingMinutes(): int
    {
        $words = count(preg_split('/\s+/u', trim($this->content), -1, PREG_SPLIT_NO_EMPTY));
        return max(1, (int) ceil($words / self::WORDS_PER_MINUTE));
    }

    /** "60-second summary": the first sentences of the article, cut at $max characters. */
    public function getSummary(int $max = 220): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $this->content));
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $dot = max(mb_strrpos($cut, '. ') ?: 0, mb_strrpos($cut, '! ') ?: 0, mb_strrpos($cut, '? ') ?: 0);
        return $dot > $max / 2 ? mb_substr($cut, 0, $dot + 1) : rtrim(mb_substr($cut, 0, mb_strrpos($cut, ' ') ?: $max)) . '…';
    }

    /** Paragraphs of the content (separated by empty lines or line breaks). */
    public function getParagraphs(): array
    {
        return preg_split('/\R+/u', trim($this->content), -1, PREG_SPLIT_NO_EMPTY);
    }

    public function setId(int $id): void { $this->id = $id; }
    public function setTitle(string $title): void { $this->title = $title; }
    public function setContent(string $content): void { $this->content = $content; }
    public function setImageUrl(?string $f): void { $this->imageUrl = ($f === '' ? null : $f); }
    public function setStatus(string $status): void { $this->status = $status; }
    public function setPublishedAt(?string $d): void { $this->publishedAt = ($d === '' ? null : $d); }
    public function setCategoryId(int $id): void { $this->categoryId = $id; }
    public function setProjectId(?int $id): void { $this->projectId = ($id ?: null); }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }
    public function setCategoryName(string $name): void { $this->categoryName = $name; }
    public function setProjectTitle(?string $title): void { $this->projectTitle = $title; }

    public static function fromArray(array $row): self
    {
        $a = new self();
        $a->setId((int) ($row['id'] ?? 0));
        $a->setTitle((string) ($row['title'] ?? ''));
        $a->setContent((string) ($row['content'] ?? ''));
        $a->setImageUrl(isset($row['image_url']) ? (string) $row['image_url'] : null);
        $a->setStatus((string) ($row['status'] ?? 'DRAFT'));
        $a->setPublishedAt(isset($row['published_at']) ? (string) $row['published_at'] : null);
        $a->setCategoryId((int) ($row['category_id'] ?? 0));
        $a->setProjectId(isset($row['project_id']) ? (int) $row['project_id'] : null);
        $a->setCreatedAt((string) ($row['created_at'] ?? ''));
        $a->setCategoryName((string) ($row['category_name'] ?? ''));
        $a->setProjectTitle(isset($row['project_title']) ? (string) $row['project_title'] : null);
        return $a;
    }
}
