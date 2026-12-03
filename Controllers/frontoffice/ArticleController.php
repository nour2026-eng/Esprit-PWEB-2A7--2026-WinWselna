<?php
/**
 * Controllers/frontoffice/ArticleController.php — page "Article" (Views/frontoffice/pages/article.php).
 */
require_once __DIR__ . '/../Controller.php';

class ArticleController extends Controller
{
    protected string $page = 'article';
    protected string $title = 'Article';

    public function index(): void
    {
        $this->render('article');
    }
}
