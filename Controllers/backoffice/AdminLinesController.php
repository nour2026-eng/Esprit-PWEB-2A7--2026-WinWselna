<?php
/**
 * Controllers/backoffice/AdminLinesController.php — page "Transport lines" (Views/backoffice/pages/lines.php).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminLinesController extends AdminController
{
    protected string $page = 'lines';
    protected string $title = 'Transport lines';
    protected array $roles = ['ADMIN'];

    public function index(): void
    {
        $this->render('lines');
    }
}
