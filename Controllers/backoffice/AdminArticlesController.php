<?php
/**
 * Controllers/backoffice/AdminArticlesController.php — page "Articles" (Views/backoffice/pages/articles.php).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminArticlesController extends AdminController
{
    protected string $page = 'articles';
    protected string $title = 'Articles';
    protected array $roles = ['ADMIN'];

    public function index(): void
    {
        $this->render('articles');
    }
}
