<?php
/**
 * Controllers/frontoffice/RegisterController.php — sign up (Create of the User entity).
 */
require_once __DIR__ . '/../Controller.php';

class RegisterController extends Controller
{
    protected string $page = 'register';
    protected string $title = 'Create an account';

    public function index(): void
    {
        if (AuthController::isAuthenticated()) {
            $this->redirect(AuthController::homeFor(AuthController::currentRole()));
        }
        $errors = [];
        $old = [];
        if ($this->isPost()) {
            $errors = $this->auth()->register($_POST);
            $old = ['full_name' => $_POST['full_name'] ?? '', 'email' => $_POST['email'] ?? '',
                    'phone' => $_POST['phone'] ?? '', 'governorate' => $_POST['governorate'] ?? ''];
            if (!$errors) {
                flash('success', 'Account created successfully, you can now log in.');
                $this->redirect('login', ['registered' => 1]);
            }
        }
        $this->render('register', [
            'errors'       => $errors,
            'old'          => $old,
            'csrfToken'    => $this->auth()->getCsrfToken(),
            'governorates' => AuthController::GOVERNORATES,
        ]);
    }
}
