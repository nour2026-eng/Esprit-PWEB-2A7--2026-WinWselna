<?php
/**
 * Model/CategoryModel.php — Win News, entity 1: a news category (e.g. "Works", "Transport", "Culture").
 * One category classifies 0..N articles (articles.category_id, FK RESTRICT).
 * Only private attributes + getters/setters + fromArray(). No SQL here.
 */
class CategoryModel
{
    private int $id = 0;
    private string $name = '';
    private string $description = '';
    private string $createdAt = '';
    // read-only values filled by counts (not columns of the table)
    private int $articlesTotal = 0;
    private int $articlesPublished = 0;       // visible on the site (published and publication date reached)

    public function getId(): int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getDescription(): string { return $this->description; }
    public function getCreatedAt(): string { return $this->createdAt; }
    public function getArticlesTotal(): int { return $this->articlesTotal; }
    public function getArticlesPublished(): int { return $this->articlesPublished; }

    /** A category that still classifies articles cannot be deleted (FK RESTRICT). */
    public function isDeletable(): bool { return $this->articlesTotal === 0; }

    public function setId(int $id): void { $this->id = $id; }
    public function setName(string $name): void { $this->name = $name; }
    public function setDescription(string $description): void { $this->description = $description; }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }
    public function setArticlesTotal(int $n): void { $this->articlesTotal = $n; }
    public function setArticlesPublished(int $n): void { $this->articlesPublished = $n; }

    public static function fromArray(array $row): self
    {
        $c = new self();
        $c->setId((int) ($row['id'] ?? 0));
        $c->setName((string) ($row['name'] ?? ''));
        $c->setDescription((string) ($row['description'] ?? ''));
        $c->setCreatedAt((string) ($row['created_at'] ?? ''));
        $c->setArticlesTotal((int) ($row['articles_total'] ?? 0));
        $c->setArticlesPublished((int) ($row['articles_published'] ?? 0));
        return $c;
    }
}
