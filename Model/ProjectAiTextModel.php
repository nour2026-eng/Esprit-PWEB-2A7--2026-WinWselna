<?php
/**
 * Model/ProjectAiTextModel.php — Win Projects AI: one text written by the Groq AI for a project
 * (a citizen SUMMARY or a full REPORT, in one language). Only attributes + getters/setters + fromArray(). No SQL.
 */
class ProjectAiTextModel
{
    private int $id = 0;
    private int $projectId = 0;
    private string $kind = 'SUMMARY';        // SUMMARY | REPORT
    private string $lang = 'en';             // en | fr | ar | tn
    private string $content = '';
    private string $model = '';
    private string $dataHash = '';
    private string $createdAt = '';

    public function getId(): int { return $this->id; }
    public function getProjectId(): int { return $this->projectId; }
    public function getKind(): string { return $this->kind; }
    public function getLang(): string { return $this->lang; }
    public function getContent(): string { return $this->content; }
    public function getModel(): string { return $this->model; }
    public function getDataHash(): string { return $this->dataHash; }
    public function getCreatedAt(): string { return $this->createdAt; }

    public function setId(int $id): void { $this->id = $id; }
    public function setProjectId(int $id): void { $this->projectId = $id; }
    public function setKind(string $kind): void { $this->kind = $kind; }
    public function setLang(string $lang): void { $this->lang = $lang; }
    public function setContent(string $content): void { $this->content = $content; }
    public function setModel(string $model): void { $this->model = $model; }
    public function setDataHash(string $hash): void { $this->dataHash = $hash; }
    public function setCreatedAt(string $createdAt): void { $this->createdAt = $createdAt; }

    public static function fromArray(array $row): self
    {
        $t = new self();
        $t->setId((int) ($row['id'] ?? 0));
        $t->setProjectId((int) ($row['project_id'] ?? 0));
        $t->setKind((string) ($row['kind'] ?? 'SUMMARY'));
        $t->setLang((string) ($row['lang'] ?? 'en'));
        $t->setContent((string) ($row['content'] ?? ''));
        $t->setModel((string) ($row['model'] ?? ''));
        $t->setDataHash((string) ($row['data_hash'] ?? ''));
        $t->setCreatedAt((string) ($row['created_at'] ?? ''));
        return $t;
    }
}
