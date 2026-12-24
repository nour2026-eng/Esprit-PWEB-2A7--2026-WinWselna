<?php
/**
 * Controller/event/EventNotifier.php — every message Win Event sends to a citizen: a notification on the website
 * (NotificationController) + the same message by mail (Mailer), the PDF ticket attached when he has a place,
 * + a short SMS (SmsSender) to the phone typed in the registration form (or the phone of the account).
 *
 *   registered()    after the registration form: "You are registered" + ticket, or "You are on the waiting list (#N)"
 *   promoted()      a place was freed (cancellation, bigger capacity): the first of the waiting list gets it + ticket
 *   eventCanceled() the admin canceled the event
 *   invited()       a citizen invites someone by email
 *   checkedIn()     the ticket was scanned at the entrance
 *   sendDueReminders()  REMINDER the day before (24 h before the start), once per registration
 *
 * Messages are sent AFTER the database transaction is committed, and an error while sending never cancels a registration.
 */
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/SmsSender.php';
require_once __DIR__ . '/EventDocuments.php';
require_once __DIR__ . '/../NotificationController.php';
require_once __DIR__ . '/../ParticipationController.php';

class EventNotifier
{
    public const REMINDER_HOURS_BEFORE = 24;
    private const REMINDER_THROTTLE_FILE = __DIR__ . '/../../storage/reminders.last';
    private const REMINDER_THROTTLE_SECONDS = 600;

    private ParticipationController $participations;
    private NotificationController $notifications;

    public function __construct()
    {
        $this->participations = new ParticipationController();
        $this->notifications = new NotificationController();
    }

    // ==============================================================
    public function registered(int $participationId): void
    {
        $p = $this->participations->findById($participationId);
        if (!$p) {
            return;
        }
        $link = self::link('event', ['id' => $p->getEventId()]);
        if ($p->getStatus() === 'WAITLIST') {
            $this->notifications->add($p->getUserId(), 'WAITLIST', 'You are on the waiting list (#' . $p->getWaitPosition() . ')',
                '"' . $p->getEventTitle() . '" is full. You will get your place(s) automatically, and be notified, as soon as they are freed.', $link);
            $this->mail($p, 'Waiting list — ' . $p->getEventTitle(), 'You are on the waiting list',
                '<p>Hello ' . e($p->getUserName()) . ',</p><p><b>' . e($p->getEventTitle()) . '</b> is full for now: your registration'
                . ($p->getSeats() > 1 ? ' (' . $p->getSeats() . ' places)' : '') . ' is on the <b>waiting list, position #' . $p->getWaitPosition() . '</b>.</p>'
                . '<p>If somebody cancels, the places go automatically to the first citizen of the list: you will receive your ticket by mail at that moment.</p>'
                . $this->eventFacts($p), false);
            $this->sms($p, 'you are on the waiting list (#' . $p->getWaitPosition() . ') for "' . $this->short($p) . '" (' . $this->when($p)
                . '). If a place is freed you get it automatically and receive your ticket.');
            return;
        }
        $this->notifications->add($p->getUserId(), 'REGISTERED', 'Registration confirmed',
            'You are registered to "' . $p->getEventTitle() . '". Your ticket with its QR code is ready on the event page.', $link);
        $this->mail($p, 'Your ticket — ' . $p->getEventTitle(), 'Your registration is confirmed',
            '<p>Hello ' . e($p->getUserName()) . ',</p><p>You are registered to <b>' . e($p->getEventTitle()) . '</b>'
            . ($p->getSeats() > 1 ? ' with ' . ($p->getSeats() - 1) . ' guest(s)' : '') . '. See you there!</p>'
            . $this->eventFacts($p) . '<p><b>Your ticket is attached (PDF).</b> Show its QR code at the entrance: it confirms your attendance.</p>', true);
        $this->sms($p, 'registration confirmed for "' . $this->short($p) . '", ' . $this->when($p) . ', ' . $p->getEventPlace()
            . '. ' . $this->seatsText($p) . 'Ticket ' . EventDocuments::prettyCode((string) $p->getTicketCode()) . ' (QR code on the event page).');
    }

    /** @param int[] $participationIds groups that just got their places from the waiting list */
    public function promoted(array $participationIds): void
    {
        foreach ($participationIds as $id) {
            $p = $this->participations->findById((int) $id);
            if (!$p || $p->getStatus() !== 'ACTIVE') {
                continue;
            }
            $this->notifications->add($p->getUserId(), 'PROMOTED', 'Good news: you have a place!',
                'A place was freed for "' . $p->getEventTitle() . '": you left the waiting list and you are now registered. Your ticket is ready.',
                self::link('event', ['id' => $p->getEventId()]));
            $this->mail($p, 'Good news: you have a place — ' . $p->getEventTitle(), 'You have a place!',
                '<p>Hello ' . e($p->getUserName()) . ',</p><p>A place was freed for <b>' . e($p->getEventTitle()) . '</b>: you were the first on the waiting list, '
                . 'so you are now <b>registered</b>' . ($p->getSeats() > 1 ? ' with your ' . ($p->getSeats() - 1) . ' guest(s)' : '') . '.</p>'
                . $this->eventFacts($p) . '<p><b>Your ticket is attached (PDF).</b> If you cannot come any more, please cancel on the website so the next citizen gets the place.</p>', true);
            $this->sms($p, 'good news! A place was freed: you are now registered to "' . $this->short($p) . '", ' . $this->when($p) . ', '
                . $p->getEventPlace() . '. Ticket ' . EventDocuments::prettyCode((string) $p->getTicketCode()) . ' (QR code on the event page).');
        }
    }

    /** @param ParticipationModel[] $registrations the registrations that were active / waiting before the cancellation */
    public function eventCanceled(array $registrations): void
    {
        foreach ($registrations as $p) {
            $this->notifications->add($p->getUserId(), 'EVENT_CANCELED', 'Event canceled',
                '"' . $p->getEventTitle() . '" (' . date('d/m/Y H:i', strtotime($p->getEventDate())) . ') was canceled by the organiser. Your registration is canceled.',
                self::link('events'));
            $this->mail($p, 'Event canceled — ' . $p->getEventTitle(), 'This event is canceled',
                '<p>Hello ' . e($p->getUserName()) . ',</p><p>We are sorry: <b>' . e($p->getEventTitle()) . '</b> planned on '
                . e(date('l d F Y \a\t H:i', strtotime($p->getEventDate()))) . ' was <b>canceled</b> by the organiser. Your registration'
                . ($p->getStatus() === 'ACTIVE' ? ' and your ticket are' : ' is') . ' canceled.</p><p>Other consultations and meetings are waiting for you on the website.</p>',
                false, 'See the other events', absoluteUrl('events'));
            $this->sms($p, 'sorry, "' . $this->short($p) . '" planned ' . $this->when($p) . ' is CANCELED by the organiser. Your registration is canceled.');
        }
    }

    public function invited(string $email, string $inviterName, int $eventId, string $eventTitle, string $eventDate, string $place, string $message): void
    {
        $body = '<p>Hello,</p><p><b>' . e($inviterName) . '</b> invites you to <b>' . e($eventTitle) . '</b>, on '
              . e(date('l d F Y \a\t H:i', strtotime($eventDate))) . ' — ' . e($place) . '.</p>'
              . ($message !== '' ? '<p style="border-left:3px solid #E4572E;padding-left:10px;color:#555">“' . e($message) . '”</p>' : '')
              . '<p>Log in (or create your citizen account) with this email address to register with the form, or decline the invitation.</p>'
              . '<p style="font-size:13px;color:#8A97A8">This invitation does not reserve a place.</p>';
        Mailer::send($email, $email, $inviterName . ' invites you to "' . $eventTitle . '"',
            Mailer::layout('You are invited', $body, 'See the event', absoluteUrl('event', ['id' => $eventId])));
    }

    public function checkedIn(ParticipationModel $p): void
    {
        $this->notifications->add($p->getUserId(), 'CHECKED_IN', 'Welcome!',
            'Your attendance to "' . $p->getEventTitle() . '" is confirmed. Your certificate of participation can be downloaded after the start of the event.',
            self::link('event', ['id' => $p->getEventId()]));
    }

    /**
     * The ADMIN sends the certificate of participation (PDF attached) to a citizen whose attendance was confirmed.
     * @return bool true when the mail was sent (the website notification and the SMS are sent anyway)
     */
    public function certificate(ParticipationModel $p, string $eventType = ''): bool
    {
        $this->notifications->add($p->getUserId(), 'CERTIFICATE', 'Your certificate of participation',
            'Thank you for attending "' . $p->getEventTitle() . '". Your certificate of participation was sent to you by mail; you can also download it from the event page.',
            self::link('event', ['id' => $p->getEventId()]));
        $sent = false;
        try {
            $body = '<p>Hello ' . e($p->getUserName()) . ',</p><p>Thank you for taking part in <b>' . e($p->getEventTitle()) . '</b> on '
                  . e(date('l d F Y', strtotime($p->getEventDate()))) . '.</p>'
                  . '<p><b>Your certificate of participation is attached (PDF).</b> You can also download it again from the event page.</p>';
            $sent = Mailer::send($p->getUserEmail(), $p->getUserName(), 'Your certificate of participation — ' . $p->getEventTitle(),
                Mailer::layout('Certificate of participation', $body, 'See the event', absoluteUrl('event', ['id' => $p->getEventId()])),
                [['name' => 'certificate-' . $p->getEventId() . '-' . $p->getId() . '.pdf', 'type' => 'application/pdf',
                  'data' => EventDocuments::certificate($p, $eventType)->render()]]);
        } catch (Throwable $e) {
            error_log('[EventNotifier] certificate ' . $e->getMessage());
        }
        $this->sms($p, 'thank you for attending "' . $this->short($p) . '". Your certificate of participation was sent to '
            . $p->getUserEmail() . ' (also on the event page).');
        return $sent;
    }

    // ==============================================================
    // REMINDER the day before
    // ==============================================================
    /** Sends the reminders that are due (event in less than 24 h). @return int number of reminders sent */
    public function sendDueReminders(): int
    {
        $sent = 0;
        foreach ($this->participations->dueReminderIds(self::REMINDER_HOURS_BEFORE) as $id) {
            if (!$this->participations->markReminderSent($id)) {
                continue;                                  // already sent by another request
            }
            $p = $this->participations->findById($id);
            if (!$p) {
                continue;
            }
            $ts = strtotime($p->getEventDate());
            $when = date('Y-m-d', $ts) === date('Y-m-d') ? 'today' : 'tomorrow';
            $this->notifications->add($p->getUserId(), 'REMINDER', 'Reminder: ' . $when . ' at ' . date('H:i', $ts),
                '"' . $p->getEventTitle() . '" takes place ' . $when . ' at ' . date('H:i', $ts) . ', ' . $p->getEventPlace() . '. Do not forget your ticket.',
                self::link('event', ['id' => $p->getEventId()]));
            $this->mail($p, 'Reminder: "' . $p->getEventTitle() . '" is ' . $when, 'See you ' . $when . '!',
                '<p>Hello ' . e($p->getUserName()) . ',</p><p>This is a reminder: <b>' . e($p->getEventTitle()) . '</b> takes place <b>' . $when
                . ' at ' . date('H:i', $ts) . '</b>.</p>' . $this->eventFacts($p)
                . '<p>Your ticket is attached again: show its QR code at the entrance. You cannot come? Cancel on the website so that the next citizen of the waiting list gets your place.</p>', true);
            $this->sms($p, 'reminder: "' . $this->short($p) . '" is ' . $when . ' at ' . date('H:i', $ts) . ', ' . $p->getEventPlace()
                . '. Show your ticket QR code at the entrance. Cannot come? Cancel on the website.');
            $sent++;
        }
        return $sent;
    }

    /** Called on every page (index.php): runs the reminders at most once every 10 minutes ("automatic" without a cron job). */
    public static function remindersIfDue(): void
    {
        $file = self::REMINDER_THROTTLE_FILE;
        if (is_file($file) && filemtime($file) > time() - self::REMINDER_THROTTLE_SECONDS) {
            return;
        }
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        @touch($file);
        try {
            (new self())->sendDueReminders();
        } catch (Throwable $e) {
            error_log('[Reminders] ' . $e->getMessage());
        }
    }

    // ==============================================================
    /** Link saved with a notification, relative to BASE_URL (the same from the website and from the cron script). */
    private static function link(string $action, array $params = []): string
    {
        return 'index.php?' . http_build_query(array_merge(['action' => $action], $params));
    }

    private function eventFacts(ParticipationModel $p): string
    {
        $ts = strtotime($p->getEventDate());
        return '<table style="background:#F4F1EA;border-radius:10px;padding:12px 16px;margin:14px 0;font-size:14px;width:100%">'
             . '<tr><td style="color:#8A97A8;width:90px">Date</td><td><b>' . e(date('l d F Y', $ts)) . '</b></td></tr>'
             . '<tr><td style="color:#8A97A8">Time</td><td><b>' . e(date('H:i', $ts)) . '</b></td></tr>'
             . '<tr><td style="color:#8A97A8">Place</td><td>' . e($p->getEventPlace()) . '</td></tr>'
             . '<tr><td style="color:#8A97A8">Places</td><td>' . $p->getSeats() . '</td></tr></table>';
    }

    /** Short SMS "WinWselna: <text>" to the phone of the registration form, or of the account. */
    private function sms(ParticipationModel $p, string $text): void
    {
        try {
            SmsSender::send($p->getPhone() ?: $p->getUserPhone(), APP_NAME . ': ' . $text);
        } catch (Throwable $e) {
            error_log('[EventNotifier] SMS ' . $e->getMessage());
        }
    }

    private function short(ParticipationModel $p): string
    {
        return mb_strimwidth($p->getEventTitle(), 0, 45, '...');
    }

    private function when(ParticipationModel $p): string
    {
        return date('d/m/Y H:i', strtotime($p->getEventDate()));
    }

    private function seatsText(ParticipationModel $p): string
    {
        return $p->getSeats() > 1 ? $p->getSeats() . ' places. ' : '';
    }

    private function mail(ParticipationModel $p, string $subject, string $title, string $body, bool $withTicket, ?string $button = null, ?string $buttonUrl = null): void
    {
        try {
            $attachments = [];
            if ($withTicket && $p->hasTicket()) {
                $attachments[] = ['name' => 'ticket-' . $p->getEventId() . '-' . $p->getId() . '.pdf', 'type' => 'application/pdf',
                                  'data' => EventDocuments::ticket($p)->render()];
            }
            Mailer::send($p->getUserEmail(), $p->getUserName(), $subject,
                Mailer::layout($title, $body, $button ?? 'See my registration', $buttonUrl ?? absoluteUrl('event', ['id' => $p->getEventId()])), $attachments);
        } catch (Throwable $e) {
            error_log('[EventNotifier] ' . $e->getMessage());
        }
    }
}
