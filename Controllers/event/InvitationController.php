<?php
/**
 * Controllers/event/InvitationController.php — Win Event: a citizen invites someone (by email) to an event.
 * Business logic + data access (PDO, prepared statements only). Never renders a page itself.
 *
 * An invitation does not reserve a place: the invited person sees it on the Win Event page when logged in
 * with this email, then registers with his own form (→ invitation ACCEPTED) or declines it.
 * The invited person also receives the invitation by mail (Services/event/EventNotifier.php).
 *
 * Business rules:
 *  R16  valid email (≤ 150), message ≤ 300 characters
 *  R17  only for a scheduled event whose registrations are still open
 *  R18  you cannot invite yourself, nor someone already registered to the event
 *  R19  one invitation per email and per event (UNIQUE event_id + invitee_email)
 *  R20  anti-spam: at most 10 invitations per citizen and per event
 *  R21  only the invited person can decline his invitation
 */
require_once __DIR__ . '/../../Config/database.php';
require_once __DIR__ . '/../../Models/event/InvitationModel.php';
require_once __DIR__ . '/ParticipationController.php';

class InvitationController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnexion();
    }

    private function baseSelect(): string
    {
        return 'SELECT i.*, e.title AS event_title, e.event_date, e.place AS event_place, e.status AS event_status,
                       u.full_name AS inviter_name
                FROM event_invitations i
                JOIN events e ON e.id = i.event_id
                JOIN users u ON u.id = i.inviter_id';
    }

    /** Invitations received by an email (newest first). @return InvitationModel[] */
    public function getReceived(string $email): array
    {
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE LOWER(i.invitee_email) = :m ORDER BY i.status = "PENDING" DESC, e.event_date ASC');
        $stmt->execute(['m' => mb_strtolower($email)]);
        return array_map([InvitationModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Invitations sent by a citizen for one event. @return InvitationModel[] */
    public function getSent(int $inviterId, int $eventId): array
    {
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE i.inviter_id = :u AND i.event_id = :e ORDER BY i.created_at DESC');
        $stmt->execute(['u' => $inviterId, 'e' => $eventId]);
        return array_map([InvitationModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Number of invitations per event (back office). @return array event_id => count */
    public function countByEvent(): array
    {
        return $this->db->query('SELECT event_id, COUNT(*) FROM event_invitations GROUP BY event_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    // ==============================================================
    // CREATE — invite someone
    // ==============================================================
    /** @return array errors (field => message), empty = success */
    public function invite(int $eventId, UserModel $inviter, array $post): array
    {
        $email = mb_strtolower(trim((string) ($post['invitee_email'] ?? '')));
        $message = trim((string) ($post['message'] ?? ''));

        // R16
        $errors = [];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            $errors['invitee_email'] = 'Enter a valid email address.';
        }
        if (mb_strlen($message) > 300) {
            $errors['message'] = 'The message cannot exceed 300 characters.';
        }
        if ($errors) {
            return $errors;
        }

        // R17
        $stmt = $this->db->prepare('SELECT title, place, status, event_date FROM events WHERE id = :id');
        $stmt->execute(['id' => $eventId]);
        $event = $stmt->fetch();
        if (!$event) {
            return ['form' => 'This event does not exist.'];
        }
        if ($event['status'] !== 'SCHEDULED' || strtotime($event['event_date']) - time() < ParticipationController::CLOSE_HOURS_BEFORE * 3600) {
            return ['form' => 'Registrations for this event are closed: invitations are no longer possible.'];
        }

        // R18
        if ($email === mb_strtolower($inviter->getEmail())) {
            return ['invitee_email' => 'You cannot invite yourself.'];
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM participations p JOIN users u ON u.id = p.user_id
                                    WHERE p.event_id = :e AND p.status IN ('ACTIVE', 'WAITLIST') AND LOWER(u.email) = :m");
        $stmt->execute(['e' => $eventId, 'm' => $email]);
        if ((int) $stmt->fetchColumn() > 0) {
            return ['invitee_email' => 'This person is already registered to the event.'];
        }

        // R19
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM event_invitations WHERE event_id = :e AND LOWER(invitee_email) = :m');
        $stmt->execute(['e' => $eventId, 'm' => $email]);
        if ((int) $stmt->fetchColumn() > 0) {
            return ['invitee_email' => 'This person has already been invited to this event.'];
        }

        // R20
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM event_invitations WHERE event_id = :e AND inviter_id = :u');
        $stmt->execute(['e' => $eventId, 'u' => $inviter->getId()]);
        if ((int) $stmt->fetchColumn() >= InvitationModel::MAX_PER_EVENT) {
            return ['form' => 'You already sent ' . InvitationModel::MAX_PER_EVENT . ' invitations for this event (maximum).'];
        }

        $stmt = $this->db->prepare('INSERT INTO event_invitations (event_id, inviter_id, invitee_email, message) VALUES (:e, :u, :m, :msg)');
        $stmt->execute(['e' => $eventId, 'u' => $inviter->getId(), 'm' => $email, 'msg' => $message !== '' ? $message : null]);
        (new EventNotifier())->invited($email, $inviter->getFullName(), $eventId, $event['title'], $event['event_date'], $event['place'], $message);
        return [];
    }

    // ==============================================================
    // UPDATE — the invited person declines (R21)
    // ==============================================================
    public function decline(int $invitationId, UserModel $user): array
    {
        $stmt = $this->db->prepare('SELECT invitee_email, status FROM event_invitations WHERE id = :id');
        $stmt->execute(['id' => $invitationId]);
        $row = $stmt->fetch();
        if (!$row || mb_strtolower($row['invitee_email']) !== mb_strtolower($user->getEmail())) {
            return ['form' => 'This invitation was not found.'];
        }
        if ($row['status'] !== 'PENDING') {
            return ['form' => 'You already answered this invitation.'];
        }
        $this->db->prepare("UPDATE event_invitations SET status = 'DECLINED' WHERE id = :id")->execute(['id' => $invitationId]);
        return [];
    }
}
