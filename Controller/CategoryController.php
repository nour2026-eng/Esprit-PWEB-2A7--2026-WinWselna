<?php
/**
 * Controller/CategoryController.php — Win News, entity 1 (categories): CRUD + search/filter/sort.
 *
 * Business rules:
 *  - name: 3 to 60 characters (letters, digits, spaces, ' - & .), UNIQUE whatever the case ("Works" = "works")
 *  - description: optional, 255 characters maximum
 *  - a category that still classifies articles cannot be deleted (FK RESTRICT): move or delete its articles first
 *  - the website only lists categories that have at least one visible article
 * All SQL = prepared statements. Only ADMIN reaches the write methods (checked in index.php).
 */
require_once __DIR__ . '/AuthController.php';
require_once dirname(__DIR__) . '/Model/CategoryModel.php';

class CategoryController extends AuthController
{
    /** Sort options: key in the URL => [label, ORDER BY] (whitelist: never SQL coming from the URL) */
    public const SORTS = [
        'name'       => ['Name A → Z',            'c.name ASC'],
        'name_d'     => ['Name Z → A',            'c.name DESC'],
        'articles_d' => ['Most articles first',   'articles_total DESC, c.name ASC'],
        'newest'     => ['Newest first',          'c.created_at DESC, c.id DESC'],
        'oldest'     => ['Oldest first',          'c.created_at ASC, c.id ASC'],
    ];
    public const USAGES = ['used' => 'With articles', 'empty' => 'Without article'];

    /** Visible on the site = published and publication date reached (same rule as ArticleController). */
    public const VISIBLE_SQL = "a.status = 'PUBLISHED' AND a.published_at <= NOW()";

    private const SELECT = "SELECT c.*,
        (SELECT COUNT(*) FROM articles a WHERE a.category_id = c.id) AS articles_total,
        (SELECT COUNT(*) FROM articles a WHERE a.category_id = c.id AND " . self::VISIBLE_SQL . ") AS articles_published
        FROM categories c";

    // ==============================================================
    // READ
    // ==============================================================
    public static function readFilters(array $get): array
    {
        $f = [
            'q'     => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'usage' => (string) ($get['usage'] ?? ''),
            'sort'  => (string) ($get['sort'] ?? 'name'),
        ];
        if (!isset(self::USAGES[$f['usage']])) $f['usage'] = '';
        if (!isset(self::SORTS[$f['sort']])) $f['sort'] = 'name';
        return $f;
    }

    /** @return CategoryModel[] */
    public function getCategories(array $f): array
    {
        $sql = 'SELECT * FROM (' . self::SELECT . ') c WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (c.name LIKE :q1 OR c.description LIKE :q2)';
            $params['q1'] = $params['q2'] = '%' . $f['q'] . '%';
        }
        if ($f['usage'] === 'used') {
            $sql .= ' AND c.articles_total > 0';
        } elseif ($f['usage'] === 'empty') {
            $sql .= ' AND c.articles_total = 0';
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY ' . self::SORTS[$f['sort']][1]);
        $stmt->execute($params);
        return array_map(fn($r) => CategoryModel::fromArray($r), $stmt->fetchAll());
    }

    public function getCategory(int $id): ?CategoryModel
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE c.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? CategoryModel::fromArray($row) : null;
    }

    /** Every category (id, name) for the <select> of the article form and the filters. */
    public function getForSelect(): array
    {
        return $this->db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    }

    /** Categories having at least one visible article, with the count (website filter). */
    public function getPublicList(): array
    {
        return $this->db->query('SELECT c.id, c.name, COUNT(a.id) AS n FROM categories c
                                 JOIN articles a ON a.category_id = c.id AND ' . self::VISIBLE_SQL . '
                                 GROUP BY c.id, c.name ORDER BY c.name')->fetchAll();
    }

    // ==============================================================
    // VALIDATION (server side: the browser checks can be bypassed)
    // ==============================================================
    private function validate(array $post, ?CategoryModel $current): array
    {
        $errors = [];
        $c = [
            'name'        => preg_replace('/\s+/u', ' ', trim((string) ($post['name'] ?? ''))),
            'description' => trim((string) ($post['description'] ?? '')),
        ];
        $len = mb_strlen($c['name']);
        if ($len < 3 || $len > 60) {
            $errors['name'] = 'Name: 3 to 60 characters.';
        } elseif (!preg_match("/^[\p{L}\p{N}][\p{L}\p{N} '&.\-]*$/u", $c['name'])) {
            $errors['name'] = "Name: letters, digits, spaces and ' - & . only (starting with a letter or a digit).";
        } else {
            // unique, whatever the case (the column collation is case-insensitive)
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM categories WHERE name = :n AND id <> :id');
            $stmt->execute(['n' => $c['name'], 'id' => $current ? $current->getId() : 0]);
            if ((int) $stmt->fetchColumn() > 0) {
                $errors['name'] = 'A category with this name already exists.';
            }
        }
        if (mb_strlen($c['description']) > 255) {
            $errors['description'] = 'Description: 255 characters maximum.';
        }
        return [$errors, $c];
    }

    // ==============================================================
    // CREATE / UPDATE / DELETE (ADMIN)
    // ==============================================================
    public function create(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$errors, $c] = $this->validate($post, null);
        if ($errors) {
            return $errors;
        }
        $this->db->prepare('INSERT INTO categories (name, description) VALUES (:n, :d)')
                 ->execute(['n' => $c['name'], 'd' => $c['description'] !== '' ? $c['description'] : null]);
        return [];
    }

    public function update(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getCategory($id);
        if (!$current) {
            return ['form' => 'This category no longer exists.'];
        }
        [$errors, $c] = $this->validate($post, $current);
        if ($errors) {
            return $errors;
        }
        $this->db->prepare('UPDATE categories SET name = :n, description = :d WHERE id = :id')
                 ->execute(['n' => $c['name'], 'd' => $c['description'] !== '' ? $c['description'] : null, 'id' => $id]);
        return [];
    }

    public function delete(int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $current = $this->getCategory($id);
        if (!$current) {
            return ['form' => 'This category no longer exists.'];
        }
        // business rule (also guaranteed by the FK RESTRICT): no article may lose its category
        if (!$current->isDeletable()) {
            $n = $current->getArticlesTotal();
            return ['form' => 'The category "' . $current->getName() . '" still classifies ' . $n . ' article' . ($n > 1 ? 's' : '')
                            . ': move ' . ($n > 1 ? 'them' : 'it') . ' to another category or delete ' . ($n > 1 ? 'them' : 'it') . ' first.'];
        }
        try {
            $this->db->prepare('DELETE FROM categories WHERE id = :id')->execute(['id' => $id]);
        } catch (PDOException $e) {
            return ['form' => 'This category is still used by an article: it cannot be deleted.'];   // article added meanwhile
        }
        return [];
    }
}
