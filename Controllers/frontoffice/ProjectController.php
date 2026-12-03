<?php
/**
 * Controllers/frontoffice/ProjectController.php — page "Project details" (Views/frontoffice/pages/project.php).
 */
require_once __DIR__ . '/../Controller.php';

class ProjectController extends Controller
{
    protected string $page = 'project';
    protected string $title = 'Project details';

    public function index(): void
    {
        $this->render('project');
    }
}
