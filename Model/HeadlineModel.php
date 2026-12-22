<?php
/** Model/HeadlineModel.php — one headline of a newspaper (Win News): title + link to the article on its own website. */
class HeadlineModel
{
    private int $id = 0;
    private string $scope = 'LOCAL';
    private string $source = '';
    private string $lang = 'fr';
    private string $title = '';
    private string $excerpt = '';
    private string $url = '';
    private ?string $imageUrl = null;
    private string $publishedAt = '';

    public function getId(): int { return $this->id; }
    public function getScope(): string { return $this->scope; }
    public function getSource(): string { return $this->source; }
    public function getSourceName(): string { return NewsFeedController::SOURCES[$this->source][0] ?? $this->source; }
    public function getLang(): string { return $this->lang; }
    public function getTitle(): string { return $this->title; }
    public function getExcerpt(): string { return $this->excerpt; }
    public function getUrl(): string { return $this->url; }
    public function getImageUrl(): ?string { return $this->imageUrl; }
    public function getPublishedAt(): string { return $this->publishedAt; }

    /** "5 min ago", "3 h ago", or the date. */
    public function getAge(): string
    {
        return NewsFeedController::ago($this->publishedAt);
    }

    public static function fromArray(array $row): self
    {
        $h = new self();
        $h->id = (int) ($row['id'] ?? 0);
        $h->scope = (string) ($row['scope'] ?? 'LOCAL');
        $h->source = (string) ($row['source'] ?? '');
        $h->lang = (string) ($row['lang'] ?? 'fr');
        $h->title = (string) ($row['title'] ?? '');
        $h->excerpt = (string) ($row['excerpt'] ?? '');
        $h->url = (string) ($row['url'] ?? '');
        $h->imageUrl = ($row['image_url'] ?? '') !== '' ? $row['image_url'] : null;
        $h->publishedAt = (string) ($row['published_at'] ?? '');
        return $h;
    }
}
