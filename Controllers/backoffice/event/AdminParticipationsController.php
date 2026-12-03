<?php
/**
 * Controllers/backoffice/event/AdminParticipationsController.php — Participations (Win Event), ADMIN only.
 * Use cases of the Admin: List participants (index, filter by event) · Confirm attendance (attendance)
 * · export the sign-in sheet of an event as CSV (export).
 *
 * HOW A PAGE CONTROLLER WORKS (the same pattern in every file of Controllers/frontoffice and Controllers/backoffice):
 *   GET  action → read the data through the "service" controllers of Controllers/event/ (they hold the SQL and
 *                 the business rules) → $this->render('event/xxx', [...]) shows Views/.../pages/event/xxx.php
 *   POST action → check the login + the CSRF token → call the service → flash() a message → redirect()
 *                 (Post/Redirect/Get: refreshing the page never sends the form a second time)
 */
require_once __DIR__ . '/../../AdminController.php';
require_once __DIR__ . '/../../event/EventController.php';
require_once __DIR__ . '/../../event/ParticipationController.php';

class AdminParticipationsController extends AdminController
{
    protected string $page = 'participations';
    protected string $title = 'Participations';
    protected array $roles = ['ADMIN'];

    /** GET index.php?action=admin_participations[&event=&status=&q=] */
    public function index(): void
    {
        $events = new EventController();
        $filters = [
            'event_id' => (int) ($_GET['event'] ?? 0),
            'status'   => (string) ($_GET['status'] ?? ''),
            'q'        => trim((string) ($_GET['q'] ?? '')),
        ];
        // one event chosen in the filter → its summary (places taken, waiting, fill rate) above the table
        $selected = $filters['event_id'] ? $events->findById($filters['event_id']) : null;
        $this->render('event/participations', [
            'participations' => (new ParticipationController())->getParticipations($filters),
            'events'         => $events->getEvents(),
            'selected'       => $selected,
            'stats'          => $events->getStats(),
            'filters'        => $filters,
            'csrfToken'      => $this->auth()->getCsrfToken(),
        ]);
    }

    /** POST index.php?action=admin_participation_attendance — Update: present / absent */
    public function attendance(): void
    {
        $back = ['event' => (int) ($_POST['event'] ?? 0) ?: null];   // to come back to the same filtered list
        if (!$this->validPost()) {
            flash('error', 'Invalid security token. Please try again.');
            $this->redirect('admin_participations', array_filter($back));
        }
        $attended = ($_POST['attended'] ?? '') === '1';
        // R14: the service refuses it before « 2 hours before the start » (same rule as the QR check-in)
        $errors = (new ParticipationController())->setAttendance((int) ($_POST['id'] ?? 0), $attended);
        flash($errors ? 'error' : 'success', $errors ? reset($errors) : ($attended ? 'Attendance confirmed.' : 'Marked as absent.'));
        $this->redirect('admin_participations', array_filter($back));
    }

    /** GET index.php?action=admin_participations_export&event=N — CSV sign-in sheet */
    public function export(): void
    {
        $event = (new EventController())->findById((int) ($_GET['event'] ?? 0));
        if (!$event) {
            flash('error', 'Choose an event to export its participant list.');
            $this->redirect('admin_participations');
        }
        $name = 'participants-event-' . $event->getId() . '-' . date('Ymd', strtotime($event->getEventDate())) . '.csv';
        // these 2 headers make the browser DOWNLOAD the answer as a .csv file instead of showing it
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");                       // UTF-8 BOM: accents shown correctly in Excel
        fputcsv($out, [$event->getTitle() . ' — ' . date('d/m/Y H:i', strtotime($event->getEventDate())) . ' — ' . $event->getPlace()], ';');
        foreach ((new ParticipationController())->exportRows($event->getId()) as $row) {
            // a cell starting with = + - @ would be read as a formula by Excel (CSV injection): prefix it
            fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v, $row), ';');
        }
        fclose($out);
        exit;
    }
}
