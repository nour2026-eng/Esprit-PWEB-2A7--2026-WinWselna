<?php
/**
 * Controllers/backoffice/event/AdminCheckinController.php — Win Event: CHECK-IN at the entrance (ADMIN only).
 * The admin scans the QR code of the ticket (webcam on this page, or the camera of a phone that opens
 * the link written in the QR code): it fills the « Confirm attendance » use case automatically.
 * The code can also be typed by hand.
 *
 * Flow: the scanner (Views/assets/js/admin.js) reads the QR code → puts the code in the form → POST confirm()
 *       → ParticipationController::checkIn() applies the rules C1–C6 → result shown once on index().
 */
require_once __DIR__ . '/../../AdminController.php';
require_once __DIR__ . '/../../event/EventController.php';
require_once __DIR__ . '/../../event/ParticipationController.php';

class AdminCheckinController extends AdminController
{
    protected string $page = 'checkin';
    protected string $title = 'Check-in';
    protected array $roles = ['ADMIN'];

    /** GET index.php?action=admin_checkin[&event=N][&code=TICKET] — scanner page (+ the ticket of a scanned link) */
    public function index(): void
    {
        $service = new ParticipationController();
        $eventId = (int) ($_GET['event'] ?? 0);
        $code = trim((string) ($_GET['code'] ?? ''));

        // events that can be checked in: from 12 h ago to the next 7 days (not canceled)
        $events = array_values(array_filter((new EventController())->getEvents(['status' => 'SCHEDULED']), function ($e) {
            $t = strtotime($e->getEventDate());
            return $t >= time() - ParticipationModel::CHECKIN_CLOSES_HOURS_AFTER * 3600 && $t <= time() + 7 * 86400;
        }));
        usort($events, fn($a, $b) => strcmp($a->getEventDate(), $b->getEventDate()));

        // a ticket opened from its QR code link: shown first, confirmed with one click (no change on a GET)
        $scanned = $code !== '' ? $service->findByTicket($code) : null;
        if ($scanned && !$eventId) {
            $eventId = $scanned->getEventId();
        }
        $selected = null;
        $arrivals = [];
        if ($eventId) {
            $selected = (new EventController())->findById($eventId);
            $all = $service->getParticipations(['event_id' => $eventId, 'status' => 'ACTIVE']);
            $arrivals = array_values(array_filter($all, fn($p) => $p->isAttended()));
            usort($arrivals, fn($a, $b) => strcmp((string) $b->getCheckedInAt(), (string) $a->getCheckedInAt()));
        }
        // result of the last scan, left by confirm(): shown ONCE (read then deleted, like a flash message)
        $result = $_SESSION['checkin_result'] ?? null;
        unset($_SESSION['checkin_result']);
        $this->render('event/checkin', [
            'events'    => $events,
            'selected'  => $selected,
            'arrivals'  => array_slice($arrivals, 0, 10),
            'present'   => array_sum(array_map(fn($p) => $p->getSeats(), $arrivals)),
            'code'      => $code,
            'scanned'   => $scanned,
            'result'    => $result,
            'csrfToken' => $this->auth()->getCsrfToken(),
        ]);
    }

    /** POST index.php?action=admin_checkin_confirm — A9: the scan confirms the attendance (checkIn: rules C1–C6) */
    public function confirm(): void
    {
        $eventId = (int) ($_POST['event'] ?? 0);
        if (!$this->validPost()) {
            flash('error', 'Invalid security token. Please try again.');
            $this->redirect('admin_checkin', array_filter(['event' => $eventId]));
        }
        // $type = 'ok' (attendance confirmed) | 'already' (ticket already used) | 'error' (unknown, too early…)
        // $p    = the registration found (name, guests, accessibility shown to the agent at the door)
        [$type, $message, $p] = (new ParticipationController())->checkIn((string) ($_POST['code'] ?? ''), $eventId);
        $_SESSION['checkin_result'] = [
            'type'    => $type,
            'message' => $message,
            'name'    => $p ? $p->getUserName() : '',
            'event'   => $p ? $p->getEventTitle() : '',
            'seats'   => $p ? $p->getSeats() : 0,
            'guests'  => $p ? array_map(fn($g) => $g->getFullName(), $p->getGuests()) : [],
            'access'  => $p ? $p->needsAccess() : false,
        ];
        $this->redirect('admin_checkin', array_filter(['event' => $eventId]));
    }
}
