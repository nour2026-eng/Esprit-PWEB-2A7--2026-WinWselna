<?php
/**
 * Controllers/backoffice/AdminProfileController.php — profile of a staff member (ADMIN + AGENT).
 * The forms post to AccountController (profile_update, password_update, account_delete).
 */
require_once __DIR__ . '/../AdminController.php';

class AdminProfileController extends AdminController
{
    protected string $page = 'profile';
    protected string $title = 'My profile';

    public function index(): void
    {
        [$errors, $old, $openTab] = $this->pullFormState();
        $this->render('profile', [
            'user'         => $this->user,
            'errors'       => $errors,
            'old'          => $old,
            'openTab'      => $openTab,
            'csrfToken'    => $this->auth()->getCsrfToken(),
            'governorates' => AuthController::GOVERNORATES,
        ]);
    }
}
