<?php
/**
 * Controllers/backoffice/AdminJobOffersController.php — page "Job offers" (Views/backoffice/pages/job-offers.php).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminJobOffersController extends AdminController
{
    protected string $page = 'job-offers';
    protected string $title = 'Job offers';
    protected array $roles = ['ADMIN'];

    public function index(): void
    {
        $this->render('job-offers');
    }
}
