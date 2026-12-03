<?php
/**
 * Controllers/backoffice/AdminProjectsController.php — page "Projects" (Views/backoffice/pages/projects.php).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminProjectsController extends AdminController
{
    protected string $page = 'projects';
    protected string $title = 'Projects';
    protected array $roles = ['ADMIN'];

    public function index(): void
    {
        $this->render('projects');
    }
}
