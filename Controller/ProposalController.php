<?php
/**
 * Controller/ProposalController.php — Win Event: events proposed by the citizens, and their votes (A3).
 *  A3.1 title, description, type and place: same checks as an event (R1) · point on the map · date wanted at least 14 days ahead
 *  A3.2 at most 2 proposals open for votes per citizen
 *  A3.3 one vote per citizen and per proposal, never one's own, only while the votes are open; it can be withdrawn
 *  A3.4 PROPOSAL_VOTES votes (20): the votes close, the administrators are notified
 *  A3.5 not enough votes after 30 days: expired, the author is notified
 *  A3.6 accepted: the event is created with the rules of EventController (R1–R8); the author and the voters know first
 *  A3.7 refused: reason of 10 to 300 characters sent to the author; the same proposal cannot come back as it was
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Model/ProposalModel.php';
require_once __DIR__ . '/EventController.php';
require_once __DIR__ . '/ModerationController.php';
require_once __DIR__ . '/PointsController.php';

class ProposalController
{
    public const MAX_OPEN = 2;
    public const VOTE_DAYS = 30;
    public const MIN_DAYS_AHEAD = 14;
    private const MAX_DAYS_AHEAD = 365;

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnexion();
    }

    // ==============================================================
    // READ
    // ==============================================================
    private const SELECT = 'SELECT p.*, u.full_name, (SELECT COUNT(*) FROM proposal_votes v WHERE v.proposal_id = p.id) AS votes,
            EXISTS (SELECT 1 FROM proposal_votes v WHERE v.proposal_id = p.id AND v.user_id = :me) AS my_vote
        FROM event_proposals p JOIN users u ON u.id = p.user_id ';

    /** @return ProposalModel[] */
    private function select(string $where, int $me, array $params = []): array
    {
        $stmt = $this->db->prepare(self::SELECT . $where);
        $stmt->execute($params + ['me' => $me]);
        return array_map([ProposalModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Open for votes, closest to the goal first. */
    public function getVoting(int $me = 0, string $governorate = ''): array
    {
        return $this->select("WHERE p.status = 'VOTING'" . ($governorate !== '' ? ' AND p.governorate = :g' : '') . ' ORDER BY votes DESC, p.created_at ASC LIMIT 60',
            $me, $governorate !== '' ? ['g' => $governorate] : []);
    }

    /** Proposals that became events. */
    public function getAccepted(int $me = 0): array
    {
        return $this->select("WHERE p.status = 'ACCEPTED' AND p.event_id IS NOT NULL ORDER BY p.id DESC LIMIT 6", $me);
    }

    public function getMine(int $me): array
    {
        return $this->select('WHERE p.user_id = :u ORDER BY p.id DESC LIMIT 10', $me, ['u' => $me]);
    }

    /** Back office: to decide first. */
    public function getAll(): array
    {
        return $this->select("ORDER BY FIELD(p.status, 'PENDING', 'VOTING', 'ACCEPTED', 'REFUSED', 'EXPIRED'), votes DESC, p.id DESC LIMIT 300", 0);
    }

    public function find(int $id): ?ProposalModel
    {
        return $this->select('WHERE p.id = :id', 0, ['id' => $id])[0] ?? null;
    }

    // ==============================================================
    // PROPOSE (CLIENT)
    // ==============================================================
    /** @return array errors (field => message) */
    public function create(UserModel $user, array $post): array
    {
        [$errors, $c] = $this->validate($post);
        if ($errors) {
            return $errors;
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM event_proposals WHERE user_id = :u AND status = 'VOTING'");
        $stmt->execute(['u' => $user->getId()]);
        if ((int) $stmt->fetchColumn() >= self::MAX_OPEN) {
            return ['form' => 'You already have ' . self::MAX_OPEN . ' proposals open for votes: wait until one of them is closed.'];      // A3.2
        }
        $stmt = $this->db->prepare("SELECT status FROM event_proposals WHERE fingerprint = :f AND status IN ('VOTING', 'PENDING', 'REFUSED') ORDER BY status = 'REFUSED' DESC LIMIT 1");
        $stmt->execute(['f' => $c['fingerprint']]);
        if ($same = $stmt->fetchColumn()) {
            return ['form' => $same === 'REFUSED' ? 'This proposal was already refused: change it before proposing it again.'            // A3.7
                                                  : 'The same proposal is already open: vote for it instead.'];
        }
        $this->db->prepare('INSERT INTO event_proposals (user_id, title, description, type, place, latitude, longitude, governorate, wanted_date, is_outdoor, fingerprint)
                            VALUES (:user_id, :title, :description, :type, :place, :latitude, :longitude, :governorate, :wanted_date, :is_outdoor, :fingerprint)')
            ->execute($c + ['user_id' => $user->getId()]);
        return [];
    }

    private function validate(array $post): array
    {
        $c = ['title' => trim((string) ($post['title'] ?? '')), 'description' => trim((string) ($post['description'] ?? '')),
              'type' => (string) ($post['type'] ?? ''), 'place' => trim((string) ($post['place'] ?? '')),
              'wanted_date' => (string) ($post['wanted_date'] ?? ''), 'is_outdoor' => empty($post['is_outdoor']) ? 0 : 1];
        [$position, $errors] = EventController::readPosition($post);
        $c += $position;
        if (mb_strlen($c['title']) < 5 || mb_strlen($c['title']) > 150) {
            $errors['title'] = 'The title must contain 5 to 150 characters.';
        }
        if (mb_strlen($c['description']) > 2000) {
            $errors['description'] = 'The description cannot exceed 2000 characters.';
        }
        if (!isset(EventModel::TYPES[$c['type']])) {
            $errors['type'] = 'Choose a valid event type.';
        }
        if (mb_strlen($c['place']) < 3 || mb_strlen($c['place']) > 150) {
            $errors['place'] = 'The place must contain 3 to 150 characters.';
        }
        $date = DateTime::createFromFormat('!Y-m-d', $c['wanted_date']);
        if (!$date || $date->format('Y-m-d') !== $c['wanted_date']) {
            $errors['wanted_date'] = 'Choose a valid date.';
        } elseif ($c['wanted_date'] < self::firstDate()) {
            $errors['wanted_date'] = 'Choose a date at least ' . self::MIN_DAYS_AHEAD . ' days from today.';
        } elseif ($date->getTimestamp() > time() + self::MAX_DAYS_AHEAD * 86400) {
            $errors['wanted_date'] = 'Choose a date within one year.';
        }
        foreach (['title', 'description', 'place'] as $f) {                    // everybody reads a proposal: same word list as the community
            if (!isset($errors[$f]) && ModerationController::hasBadWord($c[$f])) {
                $errors[$f] = ModerationController::refusal('profanity');
            }
        }
        $plain = fn(string $s) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s));
        $c['fingerprint'] = sha1($plain($c['title']) . '|' . $plain($c['description']));
        return [$errors, $c];
    }

    public static function firstDate(): string
    {
        return date('Y-m-d', strtotime('+' . self::MIN_DAYS_AHEAD . ' days'));
    }

    // ==============================================================
    // VOTE / withdraw my vote (CLIENT)
    // ==============================================================
    /** @return array ['ok' => bool, 'error' => string, 'votes' => int, 'voted' => bool, 'closed' => bool] */
    public function vote(int $userId, int $proposalId, bool $on): array
    {
        $this->db->beginTransaction();
        try {
            // the row is locked: two last votes at the same time close the proposal only once
            $stmt = $this->db->prepare('SELECT user_id, title, status FROM event_proposals WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $proposalId]);
            $p = $stmt->fetch();
            $error = match (true) {
                !$p                            => 'This proposal does not exist any more.',
                (int) $p['user_id'] === $userId => 'You cannot vote for your own proposal.',
                $p['status'] !== 'VOTING'      => 'The votes are closed for this proposal.',
                default                        => '',
            };
            if ($error === '') {
                $this->db->prepare($on ? 'INSERT IGNORE INTO proposal_votes (proposal_id, user_id) VALUES (:p, :u)'
                                       : 'DELETE FROM proposal_votes WHERE proposal_id = :p AND user_id = :u')->execute(['p' => $proposalId, 'u' => $userId]);
            }
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM proposal_votes WHERE proposal_id = :p');
            $stmt->execute(['p' => $proposalId]);
            $votes = (int) $stmt->fetchColumn();
            $closed = $error === '' && $votes >= PROPOSAL_VOTES;
            if ($closed) {
                $this->db->prepare("UPDATE event_proposals SET status = 'PENDING' WHERE id = :id")->execute(['id' => $proposalId]);
            }
            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            error_log('[Proposals] ' . $e->getMessage());
            return ['ok' => false, 'error' => 'Your vote could not be saved. Please try again.'];
        }
        if ($closed) {
            (new EventNotifier())->proposalReady($p['title'], $votes, $proposalId);                                 // A3.4
        }
        return ['ok' => $error === '', 'error' => $error, 'votes' => $votes, 'voted' => $on, 'closed' => $closed];
    }

    // ==============================================================
    // DECIDE (ADMIN)
    // ==============================================================
    /** $post: event_date, capacity, duration_minutes (chosen by the administrator). @return array [errors, new event id] */
    public function accept(int $id, array $post): array
    {
        $this->db->beginTransaction();
        try {
            $p = $this->lockPending($id);
            if (!$p) {
                $this->db->rollBack();
                return [['form' => 'This proposal is not waiting for a decision any more.'], 0];
            }
            $events = new EventController();
            $errors = $events->create(['event_date' => $post['event_date'] ?? '', 'capacity' => $post['capacity'] ?? '', 'duration_minutes' => $post['duration_minutes'] ?? '120']
                + array_intersect_key($p, array_flip(['title', 'description', 'type', 'place', 'latitude', 'longitude', 'governorate', 'is_outdoor'])));
            if ($errors) {
                $this->db->rollBack();
                return [$errors, 0];
            }
            $this->db->prepare("UPDATE event_proposals SET status = 'ACCEPTED', event_id = :e WHERE id = :id")->execute(['e' => $events->lastId, 'id' => $id]);
            $stmt = $this->db->prepare('SELECT u.id, u.full_name, u.email FROM proposal_votes v JOIN users u ON u.id = v.user_id WHERE v.proposal_id = :p AND u.is_banned = 0');
            $stmt->execute(['p' => $id]);
            $voters = $stmt->fetchAll();
            $event = $events->findById($events->lastId);
            $voterIds = array_map('intval', array_column($voters, 'id'));
            $notifier = new EventNotifier();
            // notified in the same transaction as the publication: nobody can see the event before them
            $notifier->proposalAccepted($event, (int) $p['user_id'], $voterIds);
            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            error_log('[Proposals] ' . $e->getMessage());
            return [['form' => 'The proposal could not be accepted. Please try again.'], 0];
        }
        (new PointsController())->proposalAccepted($id, $p['title'], (int) $p['user_id'], $voterIds);
        $notifier->proposalAcceptedMails($event, array_merge([['author' => true] + $this->author((int) $p['user_id'])], array_map(fn($v) => $v + ['author' => false], $voters)));
        return [[], $event->getId()];
    }

    public function refuse(int $id, string $reason): array
    {
        $reason = trim(preg_replace('/\s+/u', ' ', $reason));
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 300) {
            return ['reason' => 'Give the reason of the refusal (10 to 300 characters): the author receives it.'];
        }
        $this->db->beginTransaction();
        $p = $this->lockPending($id);
        if ($p) {
            $this->db->prepare("UPDATE event_proposals SET status = 'REFUSED', refusal_reason = :r WHERE id = :id")->execute(['r' => $reason, 'id' => $id]);
        }
        $this->db->commit();
        if (!$p) {
            return ['form' => 'This proposal is not waiting for a decision any more.'];
        }
        (new EventNotifier())->proposalClosed($this->author((int) $p['user_id']), $p['title'], $id, $reason);
        return [];
    }

    private function lockPending(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM event_proposals WHERE id = :id AND status = 'PENDING' FOR UPDATE");
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    private function author(int $id): array
    {
        $stmt = $this->db->prepare('SELECT id, full_name, email FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch();
    }

    /** Task (A3.5). @return int number of proposals that expired */
    public function expireOld(): int
    {
        $up = $this->db->prepare("UPDATE event_proposals SET status = 'EXPIRED' WHERE id = :id AND status = 'VOTING'");
        $n = 0;
        foreach ($this->db->query("SELECT id, user_id, title FROM event_proposals WHERE status = 'VOTING' AND created_at < NOW() - INTERVAL " . self::VOTE_DAYS . ' DAY')->fetchAll() as $p) {
            $up->execute(['id' => $p['id']]);
            if ($up->rowCount() === 1) {
                (new EventNotifier())->proposalClosed($this->author((int) $p['user_id']), $p['title'], (int) $p['id'], '');
                $n++;
            }
        }
        return $n;
    }
}
