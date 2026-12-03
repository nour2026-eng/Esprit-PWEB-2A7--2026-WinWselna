<?php
/**
 * Controllers/backoffice/AdminDashboardController.php — dashboard (ADMIN + AGENT).
 * All figures come from the database (StatsController).
 */
require_once __DIR__ . '/../AdminController.php';
require_once __DIR__ . '/../StatsController.php';

class AdminDashboardController extends AdminController
{
    protected string $page = 'dashboard';
    protected string $title = 'Dashboard';

    public function index(): void
    {
        $this->render('dashboard', [
            'user'  => $this->user,
            'stats' => (new StatsController())->dashboard(),
        ]);
    }
}
