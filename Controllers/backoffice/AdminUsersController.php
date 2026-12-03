<?php
/**
 * Controllers/backoffice/AdminUsersController.php — Users & roles (ADMIN only):
 * Read / search (index), Create / Update (save), Delete (delete).
 */
require_once __DIR__ . '/../AdminController.php';
require_once __DIR__ . '/../UserController.php';

class AdminUsersController extends AdminController
{
    protected string $page = 'users';
    protected string $title = 'Users';
    protected array $roles = ['ADMIN'];

    public function index(): void
    {
        $users = new UserController();
        $search = trim((string) ($_GET['q'] ?? ''));
        $roleFilter = (string) ($_GET['role'] ?? '');
        [$errors, $old] = $this->pullFormState();
        $this->render('users', [
            'user'         => $this->user,
            'users'        => $users->getUsers($search, $roleFilter),
            'counts'       => ['ALL' => $users->countAllUsers(), 'CLIENT' => $users->countByRole('CLIENT'),
                               'AGENT' => $users->countByRole('AGENT'), 'ADMIN' => $users->countByRole('ADMIN')],
            'search'       => $search,
            'roleFilter'   => $roleFilter,
            'errors'       => $errors,
            'old'          => $old,
            'csrfToken'    => $this->auth()->getCsrfToken(),
            'governorates' => AuthController::GOVERNORATES,
        ]);
    }

    /** POST index.php?action=admin_user_save — Create (no id) or Update (id > 0) */
    public function save(): void
    {
        if (!$this->isPost()) {
            $this->redirect('admin_users');
        }
        $users = new UserController();
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $this->pushFormResult($users->update($id, $_POST, $this->user->getId()), 'The account has been updated.');
        } else {
            $this->pushFormResult($users->create($_POST), 'The account has been created.');
        }
        $this->redirect('admin_users');
    }

    /** POST index.php?action=admin_user_delete */
    public function delete(): void
    {
        if (!$this->isPost()) {
            $this->redirect('admin_users');
        }
        $errors = (new UserController())->delete((int) ($_POST['id'] ?? 0), $_POST, $this->user->getId());
        $this->pushFormResult($errors, 'The account has been deleted.');
        $this->redirect('admin_users');
    }
}
