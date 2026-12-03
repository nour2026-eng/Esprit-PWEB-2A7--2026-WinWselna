<?php
/**
 * Controllers/backoffice/AdminMilestonesController.php — page "Milestones" (Views/backoffice/pages/milestones.php).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminMilestonesController extends AdminController
{
    protected string $page = 'milestones';
    protected string $title = 'Milestones';

    public function index(): void
    {
        $this->render('milestones');
    }
}
