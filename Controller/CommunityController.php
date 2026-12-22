<?php
/**
 * Controller/CommunityController.php — the community of Win News.
 *
 * - a CITIZEN writes a post (text + topic + optional photo) → status PENDING, seen only by its author and the staff
 * - an AGENT or an ADMINISTRATOR approves it (it becomes public) or refuses it with a reason (the author is told why)
 * - every logged-in account reacts (one reaction per post) and comments / replies; staff comments carry a badge
 * - bad words (English, French, Arabic, Darija): ModerationController. A refused text is never stored. When the automatic
 *   check cannot run, the comment waits for the staff instead of being published blindly.
 * All SQL = prepared statements; every change checks the CSRF token, the role and the owner on the server.
 */
require_once __DIR__ . '/AuthController.php';
require_once __DIR__ . '/NotificationController.php';
require_once __DIR__ . '/ModerationController.php';
require_once __DIR__ . '/TranslationController.php';
require_once __DIR__ . '/../Config/schema-news.php';
require_once __DIR__ . '/../Model/CommunityPostModel.php';

class CommunityController extends AuthController
{
    public const POST_MIN = 15;
    public const POST_MAX = 1500;
    public const COMMENT_MAX = 600;
    public const PER_PAGE = 8;
    private const MAX_WAITING = 5;                // posts of one person waiting for approval at the same time
    private const COMMENTS_PER_MINUTE = 6;

    private const POST_SQL = "SELECT p.*, u.full_name, u.governorate, r.full_name AS reviewer,
            (SELECT COUNT(*) FROM community_comments c WHERE c.post_id = p.id AND c.status = 'PUBLISHED') AS comments
            FROM community_posts p JOIN users u ON u.id = p.user_id LEFT JOIN users r ON r.id = p.reviewed_by";

    public function __construct()
    {
        parent::__construct();
        ensureNewsSchema($this->db);
    }

    // ==============================================================
    // READ
    // ==============================================================
    public static function readFilters(array $get): array
    {
        $topic = is_string($get['topic'] ?? null) ? $get['topic'] : '';
        $sort = is_string($get['sort'] ?? null) ? $get['sort'] : '';
        return ['topic' => isset(CommunityPostModel::TOPICS[$topic]) ? $topic : '', 'sort' => $sort === 'popular' ? 'popular' : 'latest',
                'page' => max(1, min(500, (int) ($get['page'] ?? 1)))];
    }

    /** Approved posts. Returns [posts of the page, is there a next page?]. @return array{0: CommunityPostModel[], 1: bool} */
    public function getFeed(array $f, int $viewerId, int $perPage = self::PER_PAGE): array
    {
        $order = $f['sort'] === 'popular'
            ? '((SELECT COUNT(*) FROM community_reactions x WHERE x.post_id = p.id) + 2 * (SELECT COUNT(*) FROM community_comments y WHERE y.post_id = p.id)) DESC, p.reviewed_at DESC'
            : 'p.reviewed_at DESC';
        $stmt = $this->db->prepare(self::POST_SQL . " WHERE p.status = 'APPROVED' AND u.is_banned = 0" . ($f['topic'] !== '' ? ' AND p.topic = :t' : '')
            . " ORDER BY $order, p.id DESC LIMIT " . ($perPage + 1) . ' OFFSET ' . (($f['page'] - 1) * $perPage));
        $stmt->execute($f['topic'] !== '' ? ['t' => $f['topic']] : []);
        $rows = $stmt->fetchAll();
        return [$this->hydrate(array_slice($rows, 0, $perPage), $viewerId), count($rows) > $perPage];
    }

    /** Posts of one citizen, whatever their status. @return CommunityPostModel[] */
    public function getMine(int $userId, int $limit = 6): array
    {
        $stmt = $this->db->prepare(self::POST_SQL . ' WHERE p.user_id = :u ORDER BY p.created_at DESC, p.id DESC LIMIT ' . $limit);
        $stmt->execute(['u' => $userId]);
        return $this->hydrate($stmt->fetchAll(), $userId);
    }

    public function getPost(int $id, int $viewerId = 0): ?CommunityPostModel
    {
        $stmt = $this->db->prepare(self::POST_SQL . ' WHERE p.id = :id');
        $stmt->execute(['id' => $id]);
        return $this->hydrate($stmt->fetchAll(), $viewerId)[0] ?? null;
    }

    /** topic => number of approved posts */
    public function countByTopic(): array
    {
        return $this->db->query("SELECT topic, COUNT(*) FROM community_posts WHERE status = 'APPROVED' GROUP BY topic")->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Adds the reactions to the posts (one query for all of them). @return CommunityPostModel[] */
    private function hydrate(array $rows, int $viewerId): array
    {
        if (!$rows) {
            return [];
        }
        $ids = array_map('intval', array_column($rows, 'id'));
        $counts = $mine = [];
        foreach ($this->db->query('SELECT post_id, type, COUNT(*) n, MAX(user_id = ' . $viewerId . ') me FROM community_reactions WHERE post_id IN (' . implode(',', $ids) . ') GROUP BY post_id, type ORDER BY n DESC') as $r) {
            $counts[$r['post_id']][$r['type']] = (int) $r['n'];
            if ($r['me']) {
                $mine[$r['post_id']] = $r['type'];
            }
        }
        return array_map(function (array $row) use ($counts, $mine): CommunityPostModel {
            $p = new CommunityPostModel($row);
            $p->setReactions($counts[$row['id']] ?? [], $mine[$row['id']] ?? null);
            return $p;
        }, $rows);
    }

    /**
     * Comments of posts, oldest first, replies placed under the comment they answer. $latest > 0 = only the last ones.
     * A comment still being checked is visible to its author and to the staff only. @return array<int, array> post id => rows
     */
    public function getComments(array $postIds, int $viewerId, int $latest = 0): array
    {
        $postIds = array_filter(array_map('intval', $postIds));
        if (!$postIds) {
            return [];
        }
        $see = self::isStaff() ? '' : " AND (c.status = 'PUBLISHED' OR c.user_id = " . $viewerId . ')';
        $rows = $this->db->query('SELECT c.*, u.full_name, u.role FROM community_comments c JOIN users u ON u.id = c.user_id
                                  WHERE u.is_banned = 0 AND c.post_id IN (' . implode(',', $postIds) . ")$see ORDER BY c.created_at, c.id")->fetchAll();
        $out = [];
        foreach ($rows as $c) {
            if (!$c['parent_id']) {
                $out[$c['post_id']][$c['id']] = $c + ['replies' => []];
            }
        }
        foreach ($rows as $c) {
            if ($c['parent_id'] && isset($out[$c['post_id']][$c['parent_id']])) {
                $out[$c['post_id']][$c['parent_id']]['replies'][] = $c;
            }
        }
        return $latest > 0 ? array_map(fn($list) => array_slice($list, -$latest, null, true), $out) : $out;
    }

    // ==============================================================
    // CITIZEN: write / delete a post
    // ==============================================================
    public function create(UserModel $user, array $post, array $files): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        if ($user->getRole() !== 'CLIENT') {
            return ['form' => 'Community posts are written by citizens. You can react to them and comment.'];
        }
        $errors = [];
        $content = self::clean((string) ($post['content'] ?? ''));
        $topic = (string) ($post['topic'] ?? '');
        if (mb_strlen($content) < self::POST_MIN || mb_strlen($content) > self::POST_MAX) {
            $errors['content'] = 'Write between ' . self::POST_MIN . ' and ' . self::POST_MAX . ' characters.';
        }
        if (!isset(CommunityPostModel::TOPICS[$topic])) {
            $errors['topic'] = 'Choose a topic.';
        }
        [$photoError, $bytes, $ext] = $this->checkPhoto($files);
        if ($photoError !== '') {
            $errors['photo'] = $photoError;
        }
        if ($errors) {
            return $errors;
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM community_posts WHERE user_id = :u AND status = 'PENDING'");
        $stmt->execute(['u' => $user->getId()]);
        if ((int) $stmt->fetchColumn() >= self::MAX_WAITING) {
            return ['form' => 'You already have ' . self::MAX_WAITING . ' posts waiting for approval. Please wait for the answer of the team.'];
        }
        $check = (new ModerationController())->check($content);
        if ($check['verdict'] === 'blocked') {
            return ['content' => ModerationController::refusal($check['category'])];
        }
        $image = $bytes !== '' ? $this->storePhoto($bytes, $ext) : null;
        $this->db->prepare('INSERT INTO community_posts (user_id, topic, content, image, lang, flag) VALUES (:u, :t, :c, :i, :l, :f)')
                 ->execute(['u' => $user->getId(), 't' => $topic, 'c' => $content, 'i' => $image, 'l' => TranslationController::detect($content), 'f' => $check['verdict']]);
        $id = (int) $this->db->lastInsertId();
        foreach ($this->db->query("SELECT id, role FROM users WHERE role IN ('ADMIN','AGENT') AND is_banned = 0") as $s) {
            (new NotificationController())->add((int) $s['id'], 'COMMUNITY_NEW', 'New community post to review',
                CommunityPostModel::publicName($user->getFullName()) . ': ' . mb_strimwidth(preg_replace('/\s+/u', ' ', $content), 0, 120, '…'),
                $s['role'] === 'ADMIN' ? 'index.php?action=admin_community#post-' . $id : 'index.php?action=agent#t-news');
        }
        return [];
    }

    /** Deleted by its author, or by the staff. */
    public function delete(UserModel $user, int $id, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $p = $this->getPost($id);
        if (!$p || ($p->getUserId() !== $user->getId() && !self::isStaff())) {
            return ['form' => 'This post no longer exists.'];
        }
        $this->db->prepare('DELETE FROM community_posts WHERE id = :id')->execute(['id' => $id]);
        $this->removePhoto($p->getImage());
        return [];
    }

    // ==============================================================
    // EVERY LOGGED-IN ACCOUNT: reactions and comments (JSON)
    // ==============================================================
    /** One reaction per person: the same one again removes it, another one replaces it. */
    public function react(int $userId, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['error' => 'Invalid security token. Please reload the page.'];
        }
        $type = (string) ($post['type'] ?? '');
        $p = $this->getPost((int) ($post['id'] ?? 0), $userId);
        if (!$p || $p->getStatus() !== 'APPROVED' || !isset(CommunityPostModel::REACTIONS[$type])) {
            return ['error' => 'This post no longer exists.'];
        }
        if ($p->getMyReaction() === $type) {
            $this->db->prepare('DELETE FROM community_reactions WHERE post_id = :p AND user_id = :u')->execute(['p' => $p->getId(), 'u' => $userId]);
        } else {
            $this->db->prepare('INSERT INTO community_reactions (post_id, user_id, type) VALUES (:p, :u, :t) ON DUPLICATE KEY UPDATE type = VALUES(type)')
                     ->execute(['p' => $p->getId(), 'u' => $userId, 't' => $type]);
        }
        $p = $this->getPost($p->getId(), $userId);
        return ['ok' => true, 'mine' => $p->getMyReaction(), 'total' => $p->getReactionsTotal(), 'types' => array_slice(array_keys($p->getReactions()), 0, 3)];
    }

    /** Returns ['ok', 'postId', 'pending'] or ['error']. */
    public function comment(UserModel $user, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['error' => 'Invalid security token. Please reload the page.'];
        }
        $p = $this->getPost((int) ($post['id'] ?? 0));
        if (!$p || $p->getStatus() !== 'APPROVED') {
            return ['error' => 'This post no longer exists.'];
        }
        $content = self::clean((string) ($post['content'] ?? ''));
        if (mb_strlen($content) < 2 || mb_strlen($content) > self::COMMENT_MAX) {
            return ['error' => 'A comment has between 2 and ' . self::COMMENT_MAX . ' characters.'];
        }
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM community_comments WHERE user_id = :u AND created_at > :d');
        $stmt->execute(['u' => $user->getId(), 'd' => date('Y-m-d H:i:s', time() - 60)]);
        if ((int) $stmt->fetchColumn() >= self::COMMENTS_PER_MINUTE) {
            return ['error' => 'You are writing very fast! Wait a minute before the next comment.'];
        }
        // a reply to a reply is attached to the first comment (one level only)
        $parent = null;
        if (!empty($post['parent'])) {
            $stmt = $this->db->prepare("SELECT id, parent_id, user_id FROM community_comments WHERE id = :id AND post_id = :p AND status = 'PUBLISHED'");
            $stmt->execute(['id' => (int) $post['parent'], 'p' => $p->getId()]);
            $answered = $stmt->fetch();
            if (!$answered) {
                return ['error' => 'The comment you are answering was deleted.'];
            }
            $parent = (int) ($answered['parent_id'] ?: $answered['id']);
        }
        $check = (new ModerationController())->check($content);
        if ($check['verdict'] === 'blocked') {
            return ['error' => ModerationController::refusal($check['category']), 'blocked' => true];
        }
        $pending = $check['verdict'] !== 'clean';
        $this->db->prepare('INSERT INTO community_comments (post_id, user_id, parent_id, content, lang, status) VALUES (:p, :u, :pa, :c, :l, :s)')
                 ->execute(['p' => $p->getId(), 'u' => $user->getId(), 'pa' => $parent, 'c' => $content,
                            'l' => TranslationController::detect($content), 's' => $pending ? 'PENDING' : 'PUBLISHED']);
        if (!$pending) {
            $name = $user->getRole() === 'CLIENT' ? CommunityPostModel::publicName($user->getFullName()) : 'The municipality';
            $this->tell($p->getUserId(), $user->getId(), 'COMMUNITY_REPLY', $name . ' commented on your post', $content, $p->getId());
            if (isset($answered) && (int) $answered['user_id'] !== $p->getUserId()) {
                $this->tell((int) $answered['user_id'], $user->getId(), 'COMMUNITY_REPLY', $name . ' replied to your comment', $content, $p->getId());
            }
        }
        return ['ok' => true, 'postId' => $p->getId(), 'pending' => $pending];
    }

    /** Deleted by its author, by the author of the post, or by the staff. */
    public function deleteComment(int $userId, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['error' => 'Invalid security token. Please reload the page.'];
        }
        $stmt = $this->db->prepare('SELECT c.id, c.user_id, c.post_id, p.user_id AS owner FROM community_comments c JOIN community_posts p ON p.id = c.post_id WHERE c.id = :id');
        $stmt->execute(['id' => (int) ($post['id'] ?? 0)]);
        $c = $stmt->fetch();
        if (!$c || (!self::isStaff() && !in_array($userId, [(int) $c['user_id'], (int) $c['owner']], true))) {
            return ['error' => 'This comment no longer exists.'];
        }
        $this->db->prepare('DELETE FROM community_comments WHERE id = :id')->execute(['id' => $c['id']]);
        return ['ok' => true, 'postId' => (int) $c['post_id']];
    }

    // ==============================================================
    // STAFF: approval
    // ==============================================================
    /** Everything that waits for a person: ['posts' => CommunityPostModel[], 'comments' => rows]. */
    public function getQueue(): array
    {
        $posts = $this->db->query(self::POST_SQL . " WHERE p.status = 'PENDING' ORDER BY p.created_at, p.id LIMIT 50")->fetchAll();
        $comments = $this->db->query("SELECT c.*, u.full_name, p.content AS post FROM community_comments c JOIN users u ON u.id = c.user_id
                                      JOIN community_posts p ON p.id = c.post_id WHERE c.status = 'PENDING' ORDER BY c.created_at LIMIT 50")->fetchAll();
        return ['posts' => $this->hydrate($posts, 0), 'comments' => $comments];
    }

    /** Last decisions, for the back office. @return CommunityPostModel[] */
    public function getReviewed(int $limit = 30): array
    {
        return $this->hydrate($this->db->query(self::POST_SQL . " WHERE p.status <> 'PENDING' ORDER BY p.reviewed_at DESC, p.id DESC LIMIT " . $limit)->fetchAll(), 0);
    }

    public function getStats(): array
    {
        return $this->db->query("SELECT (SELECT COUNT(*) FROM community_posts WHERE status = 'PENDING') AS pending,
            (SELECT COUNT(*) FROM community_posts WHERE status = 'APPROVED') AS approved, (SELECT COUNT(*) FROM community_posts WHERE status = 'REJECTED') AS rejected,
            (SELECT COUNT(*) FROM community_comments) AS comments, (SELECT COUNT(*) FROM community_reactions) AS reactions")->fetch();
    }

    /** decision: approve | reject (reason required) | comment_approve | comment_delete. Returns [errors, message]. */
    public function moderate(UserModel $staff, array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return [['form' => 'Invalid security token. Please try again.'], ''];
        }
        $id = (int) ($post['id'] ?? 0);
        $decision = (string) ($post['decision'] ?? '');
        if ($decision === 'comment_approve') {
            $this->db->prepare("UPDATE community_comments SET status = 'PUBLISHED' WHERE id = :id")->execute(['id' => $id]);
            return [[], 'The comment is now visible.'];
        }
        if ($decision === 'comment_delete') {
            $this->db->prepare('DELETE FROM community_comments WHERE id = :id')->execute(['id' => $id]);
            return [[], 'The comment has been deleted.'];
        }
        $p = $this->getPost($id);
        if (!$p || !in_array($decision, ['approve', 'reject'], true)) {
            return [['form' => 'This post no longer exists.'], ''];
        }
        $reason = self::clean((string) ($post['reason'] ?? ''));
        if ($decision === 'reject' && (mb_strlen($reason) < 5 || mb_strlen($reason) > 300)) {
            return [['reason' => 'Tell the citizen why, in 5 to 300 characters.'], ''];
        }
        $ok = $decision === 'approve';
        // "status <> new status": two members of the staff clicking at the same time do not notify twice
        $stmt = $this->db->prepare('UPDATE community_posts SET status = :s, reject_reason = :r, reviewed_by = :b, reviewed_at = :d WHERE id = :id AND status <> :s2');
        $stmt->execute(['s' => $ok ? 'APPROVED' : 'REJECTED', 's2' => $ok ? 'APPROVED' : 'REJECTED', 'r' => $ok ? null : $reason,
                        'b' => $staff->getId(), 'd' => date('Y-m-d H:i:s'), 'id' => $id]);
        if ($stmt->rowCount()) {
            $this->tell($p->getUserId(), $staff->getId(), $ok ? 'COMMUNITY_OK' : 'COMMUNITY_NO',
                $ok ? 'Your post is published' : 'Your post was not published', $ok ? $p->getContent() : $reason, $p->getId());
        }
        return [[], $ok ? 'The post is published in the community.' : 'The post was refused and its author told why.'];
    }

    /** Notification to a citizen (nothing for his own actions; one unread notification per post and per type). */
    private function tell(int $to, int $from, string $type, string $title, string $text, int $postId): void
    {
        if ($to === $from) {
            return;
        }
        $link = 'index.php?action=community&post=' . $postId;
        $this->db->prepare('DELETE FROM notifications WHERE user_id = :u AND type = :t AND link = :l AND is_read = 0')->execute(['u' => $to, 't' => $type, 'l' => $link]);
        (new NotificationController())->add($to, $type, $title, mb_strimwidth(preg_replace('/\s+/u', ' ', $text), 0, 160, '…'), $link);
    }

    // ==============================================================
    // PHOTO (same rules as the other photos of the site: 2 MB, real JPG / PNG / WEBP, random name)
    // ==============================================================
    private function checkPhoto(array $files): array
    {
        $f = $files['photo'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['', '', ''];
        }
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > PHOTO_MAX_BYTES) {
            return ['The photo must be smaller than 2 MB.', '', ''];
        }
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return ['The upload failed, please try again.', '', ''];
        }
        $bytes = (string) file_get_contents($f['tmp_name']);
        $info = @getimagesizefromstring($bytes);
        $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? '';
        return $ext === '' ? ['Only JPG, PNG or WEBP photos are accepted.', '', ''] : ['', $bytes, $ext];
    }

    private function storePhoto(string $bytes, string $ext): ?string
    {
        if (!is_dir(UPLOAD_COMMUNITY_DIR) && !mkdir(UPLOAD_COMMUNITY_DIR, 0755, true)) {
            return null;
        }
        $name = 'c_' . bin2hex(random_bytes(12)) . '.' . $ext;
        return file_put_contents(UPLOAD_COMMUNITY_DIR . '/' . $name, $bytes) === false ? null : $name;
    }

    private function removePhoto(?string $name): void
    {
        if ($name && preg_match('/^c_[a-f0-9]{24}\.(jpg|png|webp)$/', $name) && is_file(UPLOAD_COMMUNITY_DIR . '/' . $name)) {
            @unlink(UPLOAD_COMMUNITY_DIR . '/' . $name);
        }
    }

    /** Photo of an approved post: everyone. Waiting or refused: its author and the staff only. */
    public function streamPhoto(int $id): void
    {
        $p = $this->getPost($id);
        $allowed = $p && ($p->getStatus() === 'APPROVED' || $p->getUserId() === (int) ($_SESSION['user_id'] ?? 0) || self::isStaff());
        $path = $p && $p->getImage() ? UPLOAD_COMMUNITY_DIR . '/' . basename($p->getImage()) : '';
        if (!$allowed || $path === '' || !is_file($path)) {
            http_response_code(404);
            require __DIR__ . '/../View/errors/404.php';
            exit;
        }
        header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($path, PATHINFO_EXTENSION)]);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;
    }

    /** Plain text: same line breaks everywhere, no invisible characters, at most one empty line in a row. */
    private static function clean(string $t): string
    {
        $t = str_replace(["\r\n", "\r"], "\n", mb_scrub($t, 'UTF-8'));
        $t = preg_replace('/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $t);
        return trim(preg_replace("/\n{3,}/", "\n\n", $t) ?? '');
    }
}
