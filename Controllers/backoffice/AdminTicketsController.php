<?php
/**
 * Controllers/backoffice/AdminTicketsController.php — page "Tickets" (Views/backoffice/pages/tickets.php).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminTicketsController extends AdminController
{
    protected string $page = 'tickets';
    protected string $title = 'Tickets';

    public function index(): void
    {
        $this->render('tickets');
    }
}
