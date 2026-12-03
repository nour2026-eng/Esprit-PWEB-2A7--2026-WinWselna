<?php
/**
 * Controllers/frontoffice/NewsController.php — page "Win News" (Views/frontoffice/pages/news.php).
 */
require_once __DIR__ . '/../Controller.php';

class NewsController extends Controller
{
    protected string $page = 'news';
    protected string $title = 'Win News';

    public function index(): void
    {
        $this->render('news');
    }
}
