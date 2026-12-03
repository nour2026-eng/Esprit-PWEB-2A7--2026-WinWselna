<?php
/**
 * Controllers/backoffice/event/AdminEventsController.php — Events (Win Event), ADMIN only.
 * Use cases of the Admin: Create / Update an event (save), Delete an event (delete),
 * cancel an event without deleting it (cancel), List participants (link to admin_participations).
 * $roles = ['ADMIN']: the parent AdminController refuses every other role BEFORE any method runs.
 *
 * HOW A PAGE CONTROLLER WORKS (the same pattern in every file of Controllers/frontoffice and Controllers/backoffice):
 *   GET  action → read the data through the "service" controllers of Controllers/event/ (they hold the SQL and
 *                 the business rules) → $this->render('event/xxx', [...]) shows Views/.../pages/event/xxx.php
 *   POST action → check the login + the CSRF token → call the service → flash() a message → redirect()
 *                 (Post/Redirect/Get: refreshing the page never sends the form a second time)
 */
require_once __DIR__ . '/../../AdminController.php';
require_once __DIR__ . '/../../event/EventController.php';

class AdminEventsController extends AdminController
{
    protected string $page = 'events';
    protected string $title = 'Events';
    protected array $roles = ['ADMIN'];

    /** GET index.php?action=admin_events[&q=&type=&period=&status=] */
    public function index(): void
    {
        $service = new EventController();               // the "service": SQL + business rules of the events
        // filters of the search bar of the table
        $filters = [
            'q'      => trim((string) ($_GET['q'] ?? '')),
            'type'   => (string) ($_GET['type'] ?? ''),
            'period' => in_array($_GET['period'] ?? '', ['upcoming', 'past'], true) ? $_GET['period'] : '',
            'status' => (string) ($_GET['status'] ?? ''),
        ];
        // a save() that failed left its errors + typed values in the session: the modal form opens again with them
        [$errors, $old] = $this->pullFormState();
        $this->render('event/events', [
            'events'    => $service->getEvents($filters),
            'stats'     => $service->getStats(),
            'projects'  => $service->getProjects(),
            'filters'   => $filters,
            'errors'    => $errors,
            'old'       => $old,
            'csrfToken' => $this->auth()->getCsrfToken(),
        ]);
    }

    /** POST index.php?action=admin_event_save — Create (no id) or Update (id > 0) */
    public function save(): void
    {
        if (!$this->validPost()) {
            flash('error', 'Invalid security token. Please try again.');
            $this->redirect('admin_events');
        }
        $service = new EventController();
        $id = (int) ($_POST['id'] ?? 0);
        // ONE form for both: hidden id empty → Create, id filled → Update
        if ($id > 0) {
            // update() returns the errors + how many waiting citizens got a place (capacity increased → A8)
            [$errors, $promoted] = $service->update($id, $_POST);
            $ok = 'The event has been updated.' . ($promoted ? " $promoted citizen(s) of the waiting list got a place." : '');
        } else {
            $errors = $service->create($_POST);
            $ok = 'The event has been created.';
        }
        $this->pushFormResult($errors, $ok);              // errors → kept for the form, otherwise green message
        $this->redirect('admin_events');                  // Post/Redirect/Get
    }

    /** POST index.php?action=admin_event_delete */
    public function delete(): void
    {
        if (!$this->validPost()) {
            flash('error', 'Invalid security token. Please try again.');
            $this->redirect('admin_events');
        }
        $errors = (new EventController())->delete((int) ($_POST['id'] ?? 0));
        flash($errors ? 'error' : 'success', $errors ? reset($errors) : 'The event and its registrations have been deleted.');
        $this->redirect('admin_events');
    }

    /** POST index.php?action=admin_event_cancel — status CANCELED + every registration canceled */
    public function cancel(): void
    {
        if (!$this->validPost()) {
            flash('error', 'Invalid security token. Please try again.');
            $this->redirect('admin_events');
        }
        // the event is kept (history, statistics) but every registration is canceled and each citizen is
        // notified on the site, by mail and by SMS (EventNotifier::eventCanceled)
        [$errors, $count] = (new EventController())->cancel((int) ($_POST['id'] ?? 0));
        flash($errors ? 'error' : 'success', $errors ? reset($errors) : "The event has been canceled ($count registration(s) canceled).");
        $this->redirect('admin_events');
    }
}
