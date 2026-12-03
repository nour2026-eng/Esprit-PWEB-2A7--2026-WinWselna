<?php
/**
 * Controllers/frontoffice/JobsController.php — page "Win Jobs" (Views/frontoffice/pages/jobs.php).
 */
require_once __DIR__ . '/../Controller.php';

class JobsController extends Controller
{
    protected string $page = 'jobs';
    protected string $title = 'Win Jobs';

    public function index(): void
    {
        $this->render('jobs');
    }
}
