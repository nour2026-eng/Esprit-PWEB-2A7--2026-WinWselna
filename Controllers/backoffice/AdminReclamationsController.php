<?php
/**
 * Controllers/backoffice/AdminReclamationsController.php — page "Reclamations" (Views/backoffice/pages/reclamations.php).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminReclamationsController extends AdminController
{
    protected string $page = 'reclamations';
    protected string $title = 'Reclamations';

    public function index(): void
    {
        $this->render('reclamations');
    }
}
