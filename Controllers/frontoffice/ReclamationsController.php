<?php
/**
 * Controllers/frontoffice/ReclamationsController.php — page "Win Safe · Reclamations" (Views/frontoffice/pages/reclamations.php).
 */
require_once __DIR__ . '/../Controller.php';

class ReclamationsController extends Controller
{
    protected string $page = 'reclamations';
    protected string $title = 'Win Safe · Reclamations';

    public function index(): void
    {
        $this->render('reclamations');
    }
}
