<?php
/**
 * Controllers/AdminController.php — base of every BACK OFFICE controller.
 *
 * Same idea as Controller, plus security: the constructor checks the session BEFORE any action runs.
 *   - nobody logged in       → login page with a message
 *   - role not in $roles     → 403 Access denied
 *   - otherwise              → $this->user holds the logged-in user (fresh from the database)
 * A child controller only narrows $roles when a page is reserved to administrators:
 *   protected array $roles = ['ADMIN'];
 */
require_once __DIR__ . '/Controller.php';

abstract class AdminController extends Controller
{
    protected string $folder = 'backoffice/pages/';

    /** Roles allowed on this page (default: every staff member) */
    protected array $roles = AuthController::STAFF_ROLES;

    protected UserModel $user;

    public function __construct()
    {
        if (!AuthController::isAuthenticated()) {
            // back to this page after the login (e.g. a ticket QR code scanned with a phone not logged in yet)
            if (!$this->isPost()) {
                $params = array_filter($_GET, fn($v, $k) => $k !== 'action' && is_scalar($v), ARRAY_FILTER_USE_BOTH);
                $_SESSION['after_login'] = [(string) ($_GET['action'] ?? 'admin'), array_map('strval', $params)];
            }
            flash('error', 'The back office is reserved to agents and administrators: please log in first.');
            $this->redirect('login');
        }
        AuthController::requireRole($this->roles);
        $this->user = $this->auth()->currentUser();
    }
}
