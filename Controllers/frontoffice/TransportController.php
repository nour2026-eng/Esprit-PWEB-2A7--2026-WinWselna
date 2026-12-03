<?php
/**
 * Controllers/frontoffice/TransportController.php — page "Win Transport" (Views/frontoffice/pages/transport.php).
 */
require_once __DIR__ . '/../Controller.php';

class TransportController extends Controller
{
    protected string $page = 'transport';
    protected string $title = 'Win Transport';

    public function index(): void
    {
        $this->render('transport');
    }
}
