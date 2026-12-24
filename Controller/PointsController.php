<?php
/**
 * Controller/PointsController.php — Win Event: points and badges of the citizens (A5). Only ACTIONS give points:
 *   proposal accepted +30 · attendance confirmed +10 · vote for a proposal that is accepted +5
 *   registered with a place and never came −5 (once the check-in is closed) · cancellation less than 24 h before −2
 *  A5.1 the same action never counts twice (UNIQUE user + action + reference)
 *  A5.2 the total never goes below 0: a penalty only takes the points that exist
 *  A5.3 a badge is never lost · A5.4 a new badge is announced on the website
 *  A5.5 leaderboard: top 10 of the month, national or of one governorate
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/../Model/ParticipationModel.php';
require_once __DIR__ . '/NotificationController.php';

class PointsController
{
    /** action => [points, label] */
    public const ACTIONS = [
        'PROPOSAL_ACCEPTED' => [30, 'Your proposal was accepted'],
        'ATTENDED'          => [10, 'You attended the event'],
        'VOTE_ACCEPTED'     => [5, 'You voted for an accepted proposal'],
        'NO_SHOW'           => [-5, 'You had a place and did not come'],
        'LATE_CANCEL'       => [-2, 'You canceled less than 24 h before'],
    ];
    private const LATE_HOURS = 24;
    private const ABSENT_LOOKBACK_DAYS = 30;

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnexion();
    }

    // ---------------- what gives or takes points ----------------
    public function attended(ParticipationModel $p): void
    {
        $this->remove($p->getUserId(), 'NO_SHOW', $p->getEventId());          // marked present by hand afterwards
        $this->award($p->getUserId(), 'ATTENDED', $p->getEventId(), $p->getEventTitle());
        $this->checkBadges($p->getUserId());
    }

    /** The administrator corrects a mistake ("absent"): the points go, the badges stay (A5.3). */
    public function notAttended(ParticipationModel $p): void
    {
        $this->remove($p->getUserId(), 'ATTENDED', $p->getEventId());
    }

    public function lateCancel(ParticipationModel $p): void
    {
        if (strtotime($p->getEventDate()) - time() < self::LATE_HOURS * 3600) {
            $this->award($p->getUserId(), 'LATE_CANCEL', $p->getEventId(), $p->getEventTitle());
        }
    }

    public function proposalAccepted(int $proposalId, string $title, int $authorId, array $voterIds): void
    {
        $this->award($authorId, 'PROPOSAL_ACCEPTED', $proposalId, $title);
        $this->checkBadges($authorId);
        foreach ($voterIds as $id) {
            $this->award((int) $id, 'VOTE_ACCEPTED', $proposalId, $title);
        }
    }

    /** Task: citizens who had a place, never came, and whose check-in is closed. @return int number of penalties */
    public function penalizeAbsent(): int
    {
        $rows = $this->db->query("SELECT p.user_id, p.event_id, e.title FROM participations p JOIN events e ON e.id = p.event_id
            WHERE p.status = 'ACTIVE' AND p.attended = 0 AND e.status = 'SCHEDULED'
              AND e.event_date < NOW() - INTERVAL " . ParticipationModel::CHECKIN_CLOSES_HOURS_AFTER . " HOUR
              AND e.event_date > NOW() - INTERVAL " . self::ABSENT_LOOKBACK_DAYS . " DAY
              AND NOT EXISTS (SELECT 1 FROM point_history h WHERE h.user_id = p.user_id AND h.action = 'NO_SHOW' AND h.reference_id = p.event_id)")->fetchAll();
        foreach ($rows as $r) {
            $this->award((int) $r['user_id'], 'NO_SHOW', (int) $r['event_id'], $r['title']);
        }
        return count($rows);
    }

    private function award(int $userId, string $action, int $reference, string $label): void
    {
        $points = self::ACTIONS[$action][0];
        if ($points < 0) {
            $points = -min(-$points, $this->total($userId));                  // A5.2
        }
        $this->db->prepare('INSERT IGNORE INTO point_history (user_id, action, reference_id, points, label) VALUES (:u, :a, :r, :p, :l)')
            ->execute(['u' => $userId, 'a' => $action, 'r' => $reference, 'p' => $points, 'l' => mb_substr($label, 0, 150)]);
    }

    private function remove(int $userId, string $action, int $reference): void
    {
        $this->db->prepare('DELETE FROM point_history WHERE user_id = :u AND action = :a AND reference_id = :r')
            ->execute(['u' => $userId, 'a' => $action, 'r' => $reference]);
    }

    // ---------------- badges ----------------
    /** Progress of a citizen: ATTENDANCES, PROPOSALS, GOVERNORATES. */
    private function metrics(int $userId): array
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) AS ATTENDANCES, COUNT(DISTINCT e.governorate) AS GOVERNORATES,
                (SELECT COUNT(*) FROM event_proposals WHERE user_id = :u1 AND status = 'ACCEPTED') AS PROPOSALS
            FROM participations p JOIN events e ON e.id = p.event_id WHERE p.user_id = :u2 AND p.attended = 1");
        $stmt->execute(['u1' => $userId, 'u2' => $userId]);
        return array_map('intval', $stmt->fetch());
    }

    private function checkBadges(int $userId): void
    {
        $m = $this->metrics($userId);
        $add = $this->db->prepare('INSERT IGNORE INTO user_badges (user_id, badge_id) VALUES (:u, :b)');
        foreach ($this->db->query('SELECT * FROM badges')->fetchAll() as $b) {
            if ($m[$b['metric']] < (int) $b['threshold']) {
                continue;
            }
            $add->execute(['u' => $userId, 'b' => $b['id']]);
            if ($add->rowCount() === 1) {
                (new NotificationController())->add($userId, 'BADGE', 'New badge: ' . $b['name'], $b['description'] . '. It is now on your profile.',
                    'index.php?action=account#t-points');
            }
        }
    }

    // ---------------- READ ----------------
    public function total(int $userId): int
    {
        $stmt = $this->db->prepare('SELECT GREATEST(0, COALESCE(SUM(points), 0)) FROM point_history WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    /** A5.6 — profile: total, badges (earned_at null = not yet, with the progress), history. */
    public function profile(int $userId): array
    {
        $m = $this->metrics($userId);
        $stmt = $this->db->prepare('SELECT b.*, ub.earned_at FROM badges b LEFT JOIN user_badges ub ON ub.badge_id = b.id AND ub.user_id = :u ORDER BY b.id');
        $stmt->execute(['u' => $userId]);
        $badges = array_map(fn($b) => $b + ['progress' => min((int) $b['threshold'], $m[$b['metric']])], $stmt->fetchAll());
        $stmt = $this->db->prepare('SELECT action, points, label, created_at FROM point_history WHERE user_id = :u ORDER BY created_at DESC, id DESC LIMIT 30');
        $stmt->execute(['u' => $userId]);
        return ['total' => $this->total($userId), 'badges' => $badges, 'history' => $stmt->fetchAll()];
    }

    /** A5.5 — best citizens of the month; '' = the whole country. Badges as a string of icons. */
    public function leaderboard(string $governorate = '', int $limit = 10): array
    {
        $stmt = $this->db->prepare("SELECT u.id, u.full_name, u.governorate, SUM(h.points) AS points, SUM(h.action = 'ATTENDED') AS attended,
                (SELECT GROUP_CONCAT(b.icon ORDER BY b.id SEPARATOR ' ') FROM user_badges ub JOIN badges b ON b.id = ub.badge_id WHERE ub.user_id = u.id) AS badges
            FROM point_history h JOIN users u ON u.id = h.user_id
            WHERE h.created_at >= DATE_FORMAT(NOW(), '%Y-%m-01') AND u.is_banned = 0" . ($governorate !== '' ? ' AND u.governorate = :g' : '') . '
            GROUP BY u.id HAVING points > 0 ORDER BY points DESC, MIN(h.created_at) ASC LIMIT ' . max(1, $limit));
        $stmt->execute($governorate !== '' ? ['g' => $governorate] : []);
        return $stmt->fetchAll();
    }

    /** Back office statistics: best citizens since the beginning. */
    public function topAllTime(int $limit = 5): array
    {
        return $this->db->query("SELECT u.full_name, u.governorate, GREATEST(0, SUM(h.points)) AS points, SUM(h.action = 'ATTENDED') AS attended
            FROM point_history h JOIN users u ON u.id = h.user_id GROUP BY u.id HAVING points > 0 ORDER BY points DESC LIMIT " . max(1, $limit))->fetchAll();
    }
}
