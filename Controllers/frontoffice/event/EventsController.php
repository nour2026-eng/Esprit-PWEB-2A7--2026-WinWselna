<?php
/**
 * Controllers/frontoffice/event/EventsController.php — Win Event on the website ("Can I have my say?").
 *
 * Use cases of the Client:
 *   Browse events (index, show) · Register for an event with a FORM (join → register, includes Check capacity:
 *   a place, or the waiting list) · Cancel my registration (cancel) · View my registrations (index)
 *   · Invite someone to an event (invite) · Decline an invitation (decline)
 *   · Download my TICKET with its QR code (ticket, PDF) · Download my CERTIFICATE of participation (certificate, PDF)
 *   · Read my notifications (index) and mark them as read (readNotifications).
 * Browsing is public; every other action requires a CLIENT account (« Authenticate ») and a CSRF token.
 *
 * HOW A PAGE CONTROLLER WORKS (the same pattern in every file of Controllers/frontoffice and Controllers/backoffice):
 *   GET  action → read the data through the "service" controllers of Controllers/event/ (they hold the SQL and
 *                 the business rules) → $this->render('event/xxx', [...]) shows Views/.../pages/event/xxx.php
 *   POST action → check the login + the CSRF token → call the service → flash() a message → redirect()
 *                 (Post/Redirect/Get: refreshing the page never sends the form a second time)
 */
require_once __DIR__ . '/../../Controller.php';
require_once __DIR__ . '/../../event/EventController.php';
require_once __DIR__ . '/../../event/ParticipationController.php';
require_once __DIR__ . '/../../event/InvitationController.php';
require_once __DIR__ . '/../../event/NotificationController.php';
require_once __DIR__ . '/../../../Services/event/EventDocuments.php';

class EventsController extends Controller
{
    protected string $page = 'events';
    protected string $title = 'Win Event';

    /** GET index.php?action=events[&q=&type=&period=] — list + my registrations + my invitations */
    public function index(): void
    {
        // 1. filters of the search bar (GET), with safe default values
        $filters = [
            'q'      => trim((string) ($_GET['q'] ?? '')),
            'type'   => (string) ($_GET['type'] ?? ''),
            'period' => ($_GET['period'] ?? '') === 'past' ? 'past' : 'upcoming',
        ];
        // 2. who is looking? ($user = null for a visitor) + his registrations ($myMap[eventId] → to show
        //    « Registered / Cancel » instead of « Register » on the cards)
        [$user, $myMap, $mine] = $this->viewerData();
        $isClient = $user && $user->getRole() === 'CLIENT';
        // 3. invitations received by email that can still be answered
        $invitations = $isClient
            ? array_values(array_filter((new InvitationController())->getReceived($user->getEmail()), fn($i) => $i->isOpen()))
            : [];
        // 4. notifications (registration, place from the waiting list, reminder…) — only for a citizen
        $notifications = new NotificationController();
        // 5. everything goes to the view Views/frontoffice/pages/event/events.php
        $this->render('event/events', [
            'events'      => (new EventController())->getEvents($filters),
            'filters'     => $filters,
            'user'        => $user,
            'myMap'       => $myMap,
            'mine'        => $mine,
            'invitations' => $invitations,
            'notifications' => $isClient ? $notifications->getForUser($user->getId()) : [],
            'unread'      => $isClient ? $notifications->unreadCount($user->getId()) : 0,
            'csrfToken'   => $this->auth()->getCsrfToken(),
        ]);
    }

    /** GET index.php?action=event&id=N — details of one event + invite form */
    public function show(): void
    {
        $event = (new EventController())->findById((int) ($_GET['id'] ?? 0));
        if (!$event) {                                   // unknown id in the URL → 404 page
            (new ErrorController())->notFound();
            return;
        }
        [$user, $myMap] = $this->viewerData();
        [$errors, $old] = $this->pullFormState();        // errors of the invite form, if it failed just before
        $isClient = $user && $user->getRole() === 'CLIENT';
        $service = new InvitationController();
        $received = $isClient ? array_values(array_filter($service->getReceived($user->getEmail()), fn($i) => $i->getEventId() === $event->getId())) : [];
        $this->title = $event->getTitle();
        $mine = $myMap[$event->getId()] ?? null;
        $this->render('event/event', [
            'event'       => $event,
            'user'        => $user,
            'mine'        => $mine,
            // A9 — the QR code of my ticket, drawn in SVG by the server (no JavaScript, no external service)
            'ticketQr'    => $mine && $mine->hasTicket() ? QrCode::svg(EventDocuments::ticketUrl($mine), 168) : '',
            'sent'        => $isClient ? $service->getSent($user->getId(), $event->getId()) : [],
            'invitation'  => $received[0] ?? null,
            'errors'      => $errors,
            'old'         => $old,
            'csrfToken'   => $this->auth()->getCsrfToken(),
        ]);
    }

    /** GET index.php?action=event_join&id=N — the registration form (a place or the waiting list) */
    public function join(): void
    {
        $eventId = (int) ($_GET['id'] ?? 0);
        $user = $this->requireClient($eventId, false);   // only a logged-in citizen sees the form (false = GET, no CSRF)
        $event = (new EventController())->findById($eventId);
        if (!$event) {
            (new ErrorController())->notFound();
            return;
        }
        [, $myMap] = $this->viewerData();
        if (isset($myMap[$eventId])) {                   // already registered → no second form
            flash('error', 'You are already registered to this event.');
            $this->redirect('event', ['id' => $eventId]);
        }
        [$errors, $old] = $this->pullFormState();
        $this->title = 'Register · ' . $event->getTitle();
        $this->render('event/event-join', [
            'event'     => $event,
            'user'      => $user,
            'errors'    => $errors,
            'old'       => $old,
            'csrfToken' => $this->auth()->getCsrfToken(),
        ]);
    }

    /** POST index.php?action=event_register — Create a participation from the form (Check capacity → ACTIVE or WAITLIST) */
    public function register(): void
    {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $user = $this->requireClient($eventId);
        // every rule is in ParticipationController::register(): validation of the form (R15), Check capacity
        // (a place → ACTIVE, full → WAITLIST), ticket code, then confirmation mail + SMS (EventNotifier)
        [$errors, $status] = (new ParticipationController())->register($eventId, $user, $_POST);
        if ($errors) {
            // back to the form, with the error messages AND the values already typed (pushFormResult → session)
            $this->pushFormResult($errors, '');
            $this->redirect('event_join', ['id' => $eventId]);
        }
        flash('success', $status === 'WAITLIST'
            ? 'The event is full: you are on the waiting list. You will get your place(s) automatically when they are freed.'
            : 'You are registered! See you there.');
        $this->redirect('event', ['id' => $eventId]);
    }

    /** POST index.php?action=event_cancel — the citizen cancels HIS registration (and his guests') */
    public function cancel(): void
    {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $user = $this->requireClient($eventId);
        // cancel() also gives the freed places to the first of the waiting list (A8) and notifies him
        [$errors] = (new ParticipationController())->cancel((int) ($_POST['participation_id'] ?? 0), $user->getId());
        flash($errors ? 'error' : 'success', $errors ? reset($errors) : 'Your registration has been canceled.');
        $this->back($eventId);
    }

    /** POST index.php?action=event_invite — invite someone by email */
    public function invite(): void
    {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $user = $this->requireClient($eventId);
        $errors = (new InvitationController())->invite($eventId, $user, $_POST);
        $this->pushFormResult($errors, 'Invitation saved: ' . trim((string) ($_POST['invitee_email'] ?? '')) . ' received it by mail and will see it on the Win Event page.');
        $this->redirect('event', ['id' => $eventId]);
    }

    /** POST index.php?action=event_invitation_decline */
    public function decline(): void
    {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $user = $this->requireClient($eventId);
        $errors = (new InvitationController())->decline((int) ($_POST['invitation_id'] ?? 0), $user);
        flash($errors ? 'error' : 'success', $errors ? reset($errors) : 'Invitation declined.');
        $this->back($eventId);
    }

    /** GET index.php?action=event_ticket&id=PARTICIPATION — A9: my ticket (PDF with the QR code) */
    public function ticket(): void
    {
        $p = $this->myParticipation();
        if (!$p->hasTicket()) {
            flash('error', $p->getStatus() === 'WAITLIST'
                ? 'You are on the waiting list: your ticket will be sent as soon as you get a place.'
                : 'This registration has no valid ticket (canceled registration or canceled event).');
            $this->redirect('event', ['id' => $p->getEventId()]);
        }
        // the PDF is built in memory (Services/event/EventDocuments.php) and sent to the browser;
        // ?view=1 opens it in the tab, otherwise it is downloaded
        EventDocuments::ticket($p)->output('ticket-' . $p->getEventId() . '-' . $p->getId() . '.pdf', isset($_GET['view']));
    }

    /** GET index.php?action=event_certificate&id=PARTICIPATION — A10: certificate, ONLY if my attendance was confirmed */
    public function certificate(): void
    {
        $p = $this->myParticipation();
        if (!$p->canGetCertificate()) {
            flash('error', 'The certificate of participation is delivered only once your attendance has been confirmed at the event.');
            $this->redirect('event', ['id' => $p->getEventId()]);
        }
        $event = (new EventController())->findById($p->getEventId());
        EventDocuments::certificate($p, $event ? $event->getType() : '')->output('certificate-' . $p->getEventId() . '-' . $p->getId() . '.pdf');
    }

    /** POST index.php?action=notifications_read — mark all my notifications as read */
    public function readNotifications(): void
    {
        $user = $this->requireClient(0);
        (new NotificationController())->markAllRead($user->getId());
        $this->redirect('events');
    }

    // --------------------------------------------------------------
    /** The registration ?id= of the logged-in citizen (a citizen only downloads HIS documents). */
    private function myParticipation(): ParticipationModel
    {
        $user = $this->requireClient(0, false);
        $p = (new ParticipationController())->findById((int) ($_GET['id'] ?? 0));
        if (!$p || $p->getUserId() !== $user->getId()) {
            (new ErrorController())->notFound();
            exit;
        }
        return $p;
    }

    /** Logged-in viewer (or null) + his registrations. */
    private function viewerData(): array
    {
        if (!AuthController::isAuthenticated()) {
            return [null, [], []];
        }
        $user = $this->auth()->currentUser();
        $mine = $user->getRole() === 'CLIENT' ? (new ParticipationController())->getForUser($user->getId()) : [];
        $map = [];
        foreach ($mine as $p) {
            if ($p->getStatus() !== 'CANCELED') {
                $map[$p->getEventId()] = $p;
            }
        }
        return [$user, $map, $mine];
    }

    /** Every action of a citizen: logged in (« Authenticate »), CLIENT role, and for a POST a valid CSRF token. */
    private function requireClient(int $eventId, bool $post = true): UserModel
    {
        if (!AuthController::isAuthenticated()) {
            flash('error', 'Please log in to take part in an event.');
            $this->redirect('login');
        }
        $user = $this->auth()->currentUser();
        if ($user->getRole() !== 'CLIENT') {
            flash('error', 'Registrations and invitations are reserved to citizen (client) accounts.');
            $this->back($eventId);
        }
        if ($post && !$this->validPost()) {
            flash('error', 'Invalid security token. Please try again.');
            $this->back($eventId);
        }
        return $user;
    }

    /** Back to the page the form came from (details page or list). */
    private function back(int $eventId): never
    {
        if (($_POST['from'] ?? $_GET['from'] ?? 'event') === 'event' && $eventId > 0) {
            $this->redirect('event', ['id' => $eventId]);
        }
        $this->redirect('events');
    }
}
