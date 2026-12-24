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
 *   eventChanged()  new date or place: the citizens are told and the event moves in their calendar (.ics, SEQUENCE + 1)
 *   selfCanceled()  the citizen canceled: the event leaves the calendar (.ics CANCEL)
 *   weatherRisk()   bad forecast for an outdoor event: the administrators choose (keep / postpone / cancel)
 *   proposal…()     citizen proposals: enough votes / accepted / refused / expired
 *   checkedIn()     the ticket was scanned at the entrance
 *   sendDueReminders()  REMINDER the day before (24 h before the start), once per registration
 *
 * A citizen who HAS a place also receives the calendar file invite.ics (IcsBuilder); the waiting list does not.
 * Messages are sent AFTER the database transaction is committed, and an error while sending never cancels a registration.
 */
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/SmsSender.php';
require_once __DIR__ . '/EventDocuments.php';
require_once __DIR__ . '/IcsBuilder.php';
require_once __DIR__ . '/../NotificationController.php';
require_once __DIR__ . '/../ParticipationController.php';

class EventNotifier
{
    public const REMINDER_HOURS_BEFORE = 24;

    private const ICS_NOTE = '<p>The event is also attached for your calendar (invite.ics), with an alert the day before.</p>';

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
            . $this->eventFacts($p) . '<p><b>Your ticket is attached (PDF).</b> Show its QR code at the entrance: it confirms your attendance.</p>' . self::ICS_NOTE, true, null, null, 'REQUEST');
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
                . $this->eventFacts($p) . '<p><b>Your ticket is attached (PDF).</b> If you cannot come any more, please cancel on the website so the next citizen gets the place.</p>' . self::ICS_NOTE, true, null, null, 'REQUEST');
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
                false, 'See the other events', absoluteUrl('events'), $p->getStatus() === 'ACTIVE' ? 'CANCEL' : '');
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
            // A4.5 — no extra message: the forecast checked again just before is part of the reminder
            $event = $this->event($p->getEventId());
            $weather = $event && $event->isWeatherRisk() ? 'Bad weather is expected (' . $event->weatherText() . '): dress accordingly and check the page before leaving.' : '';
            $this->notifications->add($p->getUserId(), 'REMINDER', 'Reminder: ' . $when . ' at ' . date('H:i', $ts),
                '"' . $p->getEventTitle() . '" takes place ' . $when . ' at ' . date('H:i', $ts) . ', ' . $p->getEventPlace() . '. Do not forget your ticket.' . ($weather !== '' ? ' ' . $weather : ''),
                self::link('event', ['id' => $p->getEventId()]));
            $this->mail($p, 'Reminder: "' . $p->getEventTitle() . '" is ' . $when, 'See you ' . $when . '!',
                '<p>Hello ' . e($p->getUserName()) . ',</p><p>This is a reminder: <b>' . e($p->getEventTitle()) . '</b> takes place <b>' . $when
                . ' at ' . date('H:i', $ts) . '</b>.</p>' . $this->eventFacts($p)
                . ($weather !== '' ? '<p style="border-left:3px solid #D99A00;padding-left:10px">' . e($weather) . '</p>' : '')
                . '<p>Your ticket is attached again: show its QR code at the entrance. You cannot come? Cancel on the website so that the next citizen of the waiting list gets your place.</p>', true);
            $this->sms($p, 'reminder: "' . $this->short($p) . '" is ' . $when . ' at ' . date('H:i', $ts) . ', ' . $p->getEventPlace()
                . '. Show your ticket QR code at the entrance. Cannot come? Cancel on the website.');
            $sent++;
        }
        return $sent;
    }

    // ==============================================================
    // AGENDA — changes and cancellations (A2)
    // ==============================================================
    /** New date, duration or place. $old = the event before the change. */
    public function eventChanged(EventModel $new, EventModel $old): void
    {
        $when = fn(EventModel $e) => date('d/m/Y H:i', $e->startsAt()) . ' (' . $e->durationLabel() . ')';
        foreach ($this->participations->getParticipations(['event_id' => $new->getId()]) as $p) {
            if ($p->getStatus() === 'CANCELED') {
                continue;
            }
            $this->notifications->add($p->getUserId(), 'EVENT_CHANGED', 'An event changed',
                '"' . $new->getTitle() . '" now takes place on ' . $when($new) . ', ' . $new->getPlace() . '.', self::link('event', ['id' => $new->getId()]));
            $active = $p->getStatus() === 'ACTIVE';
            $this->mail($p, 'New date or place — ' . $new->getTitle(), 'This event changed',
                '<p>Hello ' . e($p->getUserName()) . ',</p><p><b>' . e($new->getTitle()) . '</b> was changed by the organiser.</p>'
                . '<p><s style="color:#8A97A8">' . e($when($old) . ' — ' . $old->getPlace()) . '</s><br><b>' . e($when($new) . ' — ' . $new->getPlace()) . '</b></p>'
                . ($active ? '<p>Your registration is still valid. The new ticket and the new calendar file are attached: your calendar moves the event by itself.</p>'
                             . '<p>The new date does not suit you? Cancel on the website so that the next citizen gets your place.</p>'
                           : '<p>You are still on the waiting list.</p>'), $active, null, null, $active ? 'REQUEST' : '');
        }
    }

    /** $p = the registration as it was before the cancellation (it had a place). */
    public function selfCanceled(ParticipationModel $p): void
    {
        $this->mail($p, 'Registration canceled — ' . $p->getEventTitle(), 'Your registration is canceled',
            '<p>Hello ' . e($p->getUserName()) . ',</p><p>You canceled your registration to <b>' . e($p->getEventTitle()) . '</b>. Your ticket is no longer valid '
            . 'and the attached file removes the event from your calendar.</p>', false, 'See the other events', absoluteUrl('events'), 'CANCEL');
    }

    // ==============================================================
    // WEATHER (A4.4)
    // ==============================================================
    public function weatherRisk(EventModel $event): void
    {
        $this->tellAdmins('WEATHER', 'Bad weather for an outdoor event',
            '"' . $event->getTitle() . '" on ' . date('d/m/Y H:i', $event->startsAt()) . ': ' . $event->weatherText() . '. Keep it, postpone it or cancel it.',
            self::link('admin_events') . '#event-' . $event->getId());
    }

    // ==============================================================
    // CITIZEN PROPOSALS (A3)
    // ==============================================================
    /** Enough votes: the administrators must decide. */
    public function proposalReady(string $title, int $votes, int $id): void
    {
        $this->tellAdmins('PROPOSAL_READY', 'A citizen proposal is ready', '"' . $title . '" reached ' . $votes . ' votes: accept it or refuse it.',
            self::link('admin_proposals') . '#proposal-' . $id);
    }

    /** Website notifications of an accepted proposal; called in the transaction that publishes the event: these citizens know first. */
    public function proposalAccepted(EventModel $event, int $authorId, array $voterIds): void
    {
        $where = date('d/m/Y H:i', $event->startsAt()) . ', ' . $event->getPlace();
        $link = self::link('event', ['id' => $event->getId()]);
        $this->notifications->add($authorId, 'PROPOSAL_OK', 'Your proposal becomes an event!', '"' . $event->getTitle() . '" was accepted: ' . $where . '. You are the first to know, register now.', $link);
        foreach ($voterIds as $id) {
            $this->notifications->add($id, 'PROPOSAL_OK', 'A proposal you voted for becomes an event', '"' . $event->getTitle() . '": ' . $where . '. Register before everybody else.', $link);
        }
    }

    /** @param array $people rows full_name, email, author (bool) */
    public function proposalAcceptedMails(EventModel $event, array $people): void
    {
        foreach ($people as $u) {
            $this->plainMail($u, 'It becomes an event — ' . $event->getTitle(), $u['author'] ? 'Your proposal is accepted!' : 'The proposal you supported is accepted!',
                '<p><b>' . e($event->getTitle()) . '</b> takes place on <b>' . e(date('l d F Y \a\t H:i', $event->startsAt())) . '</b>, ' . e($event->getPlace())
                . '.</p><p>Places are limited (' . $event->getCapacity() . '): you are told first, so register now.</p>', 'Register', absoluteUrl('event', ['id' => $event->getId()]));
        }
    }

    /** $reason: refused by an administrator · '' = not enough votes in time. */
    public function proposalClosed(array $author, string $title, int $id, string $reason): void
    {
        $refused = $reason !== '';
        $text = $refused ? '"' . $title . '" was refused: ' . $reason : '"' . $title . '" did not get enough votes in time. You can propose it again.';
        $this->notifications->add((int) $author['id'], 'PROPOSAL_NO', $refused ? 'Your proposal was refused' : 'Your proposal expired', $text, self::link('proposals') . '#proposal-' . $id);
        $this->plainMail($author, ($refused ? 'Proposal refused — ' : 'Proposal expired — ') . $title, $refused ? 'Your proposal was refused' : 'Your proposal expired',
            '<p>' . e($text) . '</p>', 'See the proposals', absoluteUrl('proposals'));
    }

    // ==============================================================
    private function tellAdmins(string $type, string $title, string $message, string $link): void
    {
        foreach (Database::getConnexion()->query("SELECT id FROM users WHERE role = 'ADMIN' AND is_banned = 0")->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $this->notifications->add((int) $id, $type, $title, $message, $link);
        }
    }

    private function plainMail(array $user, string $subject, string $title, string $body, string $button, string $url): void
    {
        try {
            Mailer::send($user['email'], $user['full_name'], $subject, Mailer::layout($title, '<p>Hello ' . e($user['full_name']) . ',</p>' . $body, $button, $url));
        } catch (Throwable $e) {
            error_log('[EventNotifier] ' . $e->getMessage());
        }
    }

    private function event(int $id): ?EventModel
    {
        require_once __DIR__ . '/../EventController.php';
        return (new EventController())->findById($id);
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

    private function mail(ParticipationModel $p, string $subject, string $title, string $body, bool $withTicket, ?string $button = null, ?string $buttonUrl = null, string $ics = ''): void
    {
        try {
            $attachments = [];
            if ($withTicket && $p->hasTicket()) {
                $attachments[] = ['name' => 'ticket-' . $p->getEventId() . '-' . $p->getId() . '.pdf', 'type' => 'application/pdf',
                                  'data' => EventDocuments::ticket($p)->render()];
            }
            // A2 — invite.ics: 'REQUEST' adds or moves the event in the calendar, 'CANCEL' removes it
            if ($ics !== '' && ($event = $this->event($p->getEventId()))) {
                $attachments[] = ['name' => $ics === 'CANCEL' ? 'cancel.ics' : 'invite.ics', 'type' => 'text/calendar; charset=UTF-8; method=' . $ics,
                                  'data' => IcsBuilder::build($event, $p, $ics, $event->getIcsSequence() + ($ics === 'CANCEL' ? 1 : 0))];
            }
            Mailer::send($p->getUserEmail(), $p->getUserName(), $subject,
                Mailer::layout($title, $body, $button ?? 'See my registration', $buttonUrl ?? absoluteUrl('event', ['id' => $p->getEventId()])), $attachments);
        } catch (Throwable $e) {
            error_log('[EventNotifier] ' . $e->getMessage());
        }
    }
}
