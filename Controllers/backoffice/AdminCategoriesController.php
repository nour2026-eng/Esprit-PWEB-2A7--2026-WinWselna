<?php
/**
 * Controllers/backoffice/AdminCategoriesController.php — page "Categories" (Views/backoffice/pages/categories.php).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminCategoriesController extends AdminController
{
    protected string $page = 'categories';
    protected string $title = 'Categories';
    protected array $roles = ['ADMIN'];

    public function index(): void
    {
        $this->render('categories');
    }
}
