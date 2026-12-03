<?php
/**
 * Controllers/frontoffice/AccountController.php — "My space" of a client (Read own account + activity),
 * and the Update / change password / Delete of one's own account (POST, every role:
 * staff members come from their back-office profile and are sent back there).
 */
require_once __DIR__ . '/../Controller.php';
require_once __DIR__ . '/../StatsController.php';

class AccountController extends Controller
{
    protected string $page = 'account';
    protected string $title = 'My space';

    public function index(): void
    {
        AuthController::requireAuth();
        if (AuthController::isStaff()) {
            $this->redirect('admin_profile');
        }
        $user = $this->auth()->currentUser();
        [$errors, $old, $openTab] = $this->pullFormState();
        $this->render('account', [
            'user'         => $user,
            'activity'     => (new StatsController())->mySpace($user->getId()),
            'errors'       => $errors,
            'old'          => $old,
            'openTab'      => $openTab,
            'csrfToken'    => $this->auth()->getCsrfToken(),
            'governorates' => AuthController::GOVERNORATES,
        ]);
    }

    /** POST index.php?action=profile_update */
    public function updateProfile(): void
    {
        $user = $this->startPost();
        $this->pushFormResult($this->auth()->updateProfile($user, $_POST), 'Your profile has been updated.', 'profile_update');
        $this->redirect($this->backRoute());
    }

    /** POST index.php?action=password_update */
    public function updatePassword(): void
    {
        $user = $this->startPost();
        $this->pushFormResult($this->auth()->changePassword($user, $_POST), 'Your password has been changed.', 'password_update');
        $this->redirect($this->backRoute());
    }

    /** POST index.php?action=account_delete */
    public function delete(): void
    {
        $back = $this->backRoute();
        $user = $this->startPost();
        $errors = $this->auth()->deleteAccount($user, $_POST);
        if (!$errors) {
            session_start();
            flash('success', 'Your account has been deleted. Goodbye!');
            $this->redirect('home');
        }
        $this->pushFormResult($errors, '', 'account_delete');
        $this->redirect($back);
    }

    /** Common start of the 3 POST actions: logged in, and really a POST. */
    private function startPost(): UserModel
    {
        AuthController::requireAuth();
        $user = $this->auth()->currentUser();
        if (!$this->isPost()) {
            $this->redirect($this->backRoute());
        }
        return $user;
    }

    /** Staff members manage their account from the back office, clients from "My space". */
    private function backRoute(): string
    {
        return AuthController::isStaff() ? 'admin_profile' : 'account';
    }
}
