<?php
/**
 * Controllers/ErrorController.php — error pages (Views/errors/), shown with the front-office layout.
 */
require_once __DIR__ . '/Controller.php';

class ErrorController extends Controller
{
    protected string $folder = 'errors/';

    /** 404 — unknown route */
    public function notFound(): void
    {
        http_response_code(404);
        $this->title = 'Page not found';
        $this->render('404');
    }

    /** 403 — logged in, but the role is not allowed on this page */
    public function forbidden(): void
    {
        http_response_code(403);
        $this->title = 'Access denied';
        $this->render('403');
    }
}
