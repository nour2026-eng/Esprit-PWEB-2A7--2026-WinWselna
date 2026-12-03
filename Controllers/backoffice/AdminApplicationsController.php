<?php
/**
 * Controllers/backoffice/AdminApplicationsController.php — page "Applications" (Views/backoffice/pages/applications.php).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminApplicationsController extends AdminController
{
    protected string $page = 'applications';
    protected string $title = 'Applications';
    protected array $roles = ['ADMIN'];

    public function index(): void
    {
        $this->render('applications');
    }
}
