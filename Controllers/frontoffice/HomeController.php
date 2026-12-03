<?php
/**
 * Controllers/frontoffice/HomeController.php — home page (public).
 * Every figure and list comes from the database (StatsController).
 */
require_once __DIR__ . '/../Controller.php';
require_once __DIR__ . '/../StatsController.php';

class HomeController extends Controller
{
    protected string $page = 'home';
    protected string $title = 'Home';

    public function index(): void
    {
        $home = (new StatsController())->home();
        $this->render('home', compact('home'));
    }
}
