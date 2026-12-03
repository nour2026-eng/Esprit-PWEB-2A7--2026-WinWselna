<?php
/**
 * Controllers/backoffice/event/AdminEventStatsController.php — Win Event statistics dashboard (ADMIN only).
 * A13: fill rate, attendance rate (present / registered), cancellation rate, most popular events,
 * charts per month; plus a button that sends the reminders of the day before now (A11).
 */
require_once __DIR__ . '/../../AdminController.php';
require_once __DIR__ . '/../../event/EventController.php';
require_once __DIR__ . '/../../../Services/event/EventNotifier.php';

class AdminEventStatsController extends AdminController
{
    protected string $page = 'event-stats';
    protected string $title = 'Event statistics';
    protected array $roles = ['ADMIN'];

    /** GET index.php?action=admin_event_stats */
    public function index(): void
    {
        $this->render('event/statistics', [
            // all the figures are computed in SQL by EventController::getDashboard() (6 = number of months in the chart)
            'dash'      => (new EventController())->getDashboard(6),
            'csrfToken' => $this->auth()->getCsrfToken(),
        ]);
    }

    /** POST index.php?action=admin_reminders_send — send the due reminders now (they are also sent automatically) */
    public function sendReminders(): void
    {
        if (!$this->validPost()) {
            flash('error', 'Invalid security token. Please try again.');
            $this->redirect('admin_event_stats');
        }
        // same function as the automatic sending (index.php) and the cron script: a reminder is never sent twice
        $count = (new EventNotifier())->sendDueReminders();
        flash('success', $count > 0 ? "$count reminder(s) sent (site + mail)." : 'No reminder to send: every citizen of the next 24 hours was already reminded.');
        $this->redirect('admin_event_stats');
    }
}
