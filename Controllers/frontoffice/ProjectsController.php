<?php
/**
 * Controllers/frontoffice/ProjectsController.php — page "Win Projects" (Views/frontoffice/pages/projects.php).
 */
require_once __DIR__ . '/../Controller.php';

class ProjectsController extends Controller
{
    protected string $page = 'projects';
    protected string $title = 'Win Projects';

    public function index(): void
    {
        $this->render('projects');
    }
}
