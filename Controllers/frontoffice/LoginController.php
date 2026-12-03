<?php
/**
 * Controllers/frontoffice/LoginController.php — one login page for every role, and logout.
 * After login, the role read from the database decides where the user goes
 * (ADMIN / AGENT → dashboard, CLIENT → website).
 */
require_once __DIR__ . '/../Controller.php';

class LoginController extends Controller
{
    protected string $page = 'login';
    protected string $title = 'Log in';

    public function index(): void
    {
        if (AuthController::isAuthenticated()) {
            $this->redirect(AuthController::homeFor(AuthController::currentRole()));
        }
        $errors = [];
        $old = [];
        if ($this->isPost()) {
            $errors = $this->auth()->login($_POST);
            $old = ['email' => $_POST['email'] ?? ''];
            if (!$errors) {
                // a back-office page asked before the login (AdminController) — only for staff accounts
                [$action, $params] = $_SESSION['after_login'] ?? ['', []];
                unset($_SESSION['after_login']);
                $routes = require __DIR__ . '/../../routes.php';
                if (str_starts_with($action, 'admin') && isset($routes[$action])
                    && in_array($_SESSION['role'] ?? '', AuthController::STAFF_ROLES, true)) {
                    $this->redirect($action, $params);
                }
                $this->redirect(AuthController::homeFor($_SESSION['role'] ?? null));
            }
        }
        $this->render('login', [
            'errors'    => $errors,
            'old'       => $old,
            'csrfToken' => $this->auth()->getCsrfToken(),
        ]);
    }

    public function logout(): void
    {
        $this->auth()->logout();
        session_start();
        flash('success', 'You have been logged out.');
        $this->redirect('login');
    }
}
