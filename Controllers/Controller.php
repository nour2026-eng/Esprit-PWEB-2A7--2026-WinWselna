<?php
/**
 * Controllers/Controller.php — base controller (atelier "Intégration Template", Partie 2 étape 8).
 *
 * Every page controller extends this class and only declares:
 *   protected string $page  = 'news';      key of the page (active link of the navbar / sidebar)
 *   protected string $title = 'Win News';  text of the <title> tab
 *   public function index(): void { $this->render('news'); }
 *
 * render() captures the content of the page (Views/{$folder}{$view}.php) in $content,
 * then includes the matching layout, which assembles every shared block around it:
 *   - front office pages + error pages → Views/layout.php        (includes/)
 *   - back office pages                → Views/layout_admin.php  (partials/)
 */
require_once __DIR__ . '/../Config/database.php';
require_once __DIR__ . '/AuthController.php';

abstract class Controller
{
    /** Key of the current page, used by the navbar / sidebar for the active link */
    protected string $page = '';

    /** Text displayed in <title> */
    protected string $title = '';

    /** Folder of the pages inside Views/ (AdminController switches it to the back office) */
    protected string $folder = 'frontoffice/pages/';

    private ?AuthController $authService = null;

    /**
     * Renders a content page inside the common layout.
     *
     * @param string $view  name of the page file without .php (e.g. 'news' → Views/frontoffice/pages/news.php)
     * @param array  $data  variables given to the page (e.g. ['home' => $home])
     */
    protected function render(string $view, array $data = []): void
    {
        $data['title']       = $this->title;
        $data['currentPage'] = $this->page;
        self::display($this->folder . $view, $data);
    }

    /**
     * Low-level rendering: Views/{$view}.php captured in $content, then the layout.
     * Variables the page sets itself ($bareLayout, $mainClass, $mainStyle, $modals) reach the layout too.
     */
    private static function display(string $view, array $data): void
    {
        $__page   = __DIR__ . '/../Views/' . $view . '.php';
        $__layout = __DIR__ . '/../Views/' . (str_starts_with($view, 'backoffice/') ? 'layout_admin' : 'layout') . '.php';
        unset($view);
        extract($data, EXTR_SKIP);
        unset($data);

        ob_start();
        require $__page;
        $content = ob_get_clean();

        require $__layout;
    }

    // ==============================================================
    // Small helpers shared by every controller
    // ==============================================================
    /** Authentication service (sessions, CSRF, profile…) — created once, when first needed. */
    protected function auth(): AuthController
    {
        return $this->authService ??= new AuthController();
    }

    protected function isPost(): bool
    {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    /** A real POST carrying the CSRF token of the session (anti CSRF). */
    protected function validPost(): bool
    {
        return $this->isPost() && $this->auth()->verifyCsrfToken($_POST['csrf_token'] ?? null);
    }

    /** Redirects to another route of the router and stops: redirect('login') → index.php?action=login */
    protected function redirect(string $action, array $params = []): never
    {
        header('Location: ' . url($action, $params));
        exit;
    }

    /**
     * Reads (and clears) what a previous POST left in the session after a redirect:
     * [errors, old values, tab to reopen].
     */
    protected function pullFormState(): array
    {
        $state = [$_SESSION['form_errors'] ?? [], $_SESSION['form_old'] ?? [], $_SESSION['open_tab'] ?? ''];
        unset($_SESSION['form_errors'], $_SESSION['form_old'], $_SESSION['open_tab']);
        return $state;
    }

    /** Stores the result of a POST in the session (errors + old values, or a success message). */
    protected function pushFormResult(array $errors, string $ok, string $openTab = ''): void
    {
        if ($errors) {
            $_SESSION['form_errors'] = $errors;
            $_SESSION['form_old'] = array_diff_key($_POST, array_flip(['password', 'password_confirm', 'current_password', 'new_password', 'new_password_confirm', 'delete_password', 'csrf_token']));
            if ($openTab !== '') {
                $_SESSION['open_tab'] = $openTab;
            }
            flash('error', reset($errors));
        } elseif ($ok !== '') {
            flash('success', $ok);
        }
    }
}
