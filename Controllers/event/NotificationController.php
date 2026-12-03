<?php
/**
 * Controllers/event/NotificationController.php — in-app notifications of a citizen (Win Event).
 * Business logic + data access (PDO, prepared statements only). Never renders a page itself.
 * The notifications are created by Services/event/EventNotifier.php (which also sends the same message by mail).
 */
require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/../../Models/event/NotificationModel.php';

class NotificationController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnexion();
    }

    /**
     * Creates one notification for a citizen.
     * $type = a key of NotificationModel::TYPES (REGISTERED, WAITLIST, PROMOTED, REMINDER…) → chooses the icon.
     * $link = page opened when the citizen clicks it (e.g. index.php?action=event&id=3).
     * Texts are cut to the size of the columns so that a long event title never breaks the INSERT.
     */
    public function add(int $userId, string $type, string $title, string $message, string $link = ''): void
    {
        $stmt = $this->db->prepare('INSERT INTO notifications (user_id, type, title, message, link) VALUES (:u, :t, :ti, :m, :l)');
        $stmt->execute(['u' => $userId, 't' => $type, 'ti' => mb_substr($title, 0, 150), 'm' => mb_substr($message, 0, 500),
                        'l' => $link !== '' ? mb_substr($link, 0, 255) : null]);
    }

    /** Latest notifications of a citizen (unread first). @return NotificationModel[] */
    public function getForUser(int $userId, int $limit = 6): array
    {
        $stmt = $this->db->prepare('SELECT * FROM notifications WHERE user_id = :u ORDER BY is_read ASC, created_at DESC, id DESC LIMIT ' . max(1, $limit));
        $stmt->execute(['u' => $userId]);
        return array_map([NotificationModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Number shown in the red badge « N new ». */
    public function unreadCount(int $userId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :u AND is_read = 0');
        $stmt->execute(['u' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    /** A citizen marks HIS notifications as read. */
    public function markAllRead(int $userId): void
    {
        $this->db->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :u AND is_read = 0')->execute(['u' => $userId]);
    }
}
