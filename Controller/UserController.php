<?php
/**
 * Controller/UserController.php
 * User management for administrators: list / search / create / update / delete accounts.
 * Reuses the validation, CSRF and DB connection of AuthController.
 *
 * Business rules:
 *  - only ADMIN can manage accounts (checked by requireRole() in index.php on every route)
 *  - passwords are always hashed with password_hash()
 *  - an admin cannot change their own role nor delete their own account from this screen
 *  - the platform always keeps at least one ADMIN (cannot demote / delete the last one)
 *  - an admin can ban / unban an account (is_banned); a banned user cannot log in. No self-ban,
 *    and the last active admin cannot be banned
 */
require_once __DIR__ . '/AuthController.php';

class UserController extends AuthController
{
    /** @return UserModel[] */
    /** Sort options of the users list: key in the URL => [label, SQL ORDER BY] (whitelist: never SQL from the URL) */
    public const SORTS = [
        'newest'   => ['Newest first',        'created_at DESC, id DESC'],
        'oldest'   => ['Oldest first',        'created_at ASC, id ASC'],
        'name'     => ['Name A → Z',          'full_name ASC, id ASC'],
        'name_d'   => ['Name Z → A',          'full_name DESC, id DESC'],
        'email'    => ['Email A → Z',         'email ASC'],
        'gov'      => ['Governorate A → Z',   'governorate ASC, full_name ASC'],
        'role'     => ['Role (admins first)', "FIELD(role, 'ADMIN', 'AGENT', 'CLIENT'), full_name ASC"],
    ];

    /** Reads and cleans the filters of the users list from $_GET (used by the page AND the PDF export). */
    public static function readFilters(array $get): array
    {
        $f = [
            'q'        => mb_substr(trim((string) ($get['q'] ?? '')), 0, 100),
            'role'     => (string) ($get['role'] ?? ''),
            'status'   => (string) ($get['status'] ?? ''),
            'gov'      => (string) ($get['gov'] ?? ''),
            'verified' => (string) ($get['verified'] ?? ''),
            'sort'     => (string) ($get['sort'] ?? 'newest'),
        ];
        if (!in_array($f['role'], UserModel::ROLES, true)) $f['role'] = '';
        if (!in_array($f['status'], ['active', 'banned'], true)) $f['status'] = '';
        if (!in_array($f['gov'], self::GOVERNORATES, true)) $f['gov'] = '';
        if (!in_array($f['verified'], ['yes', 'no'], true)) $f['verified'] = '';
        if (!isset(self::SORTS[$f['sort']])) $f['sort'] = 'newest';
        return $f;
    }

    /** @return UserModel[] users matching the filters of readFilters() */
    public function getUsers(array $f): array
    {
        $sql = 'SELECT * FROM users WHERE 1=1';
        $params = [];
        if ($f['q'] !== '') {
            $sql .= ' AND (full_name LIKE :q1 OR email LIKE :q2 OR phone LIKE :q3 OR governorate LIKE :q4)';
            $params['q1'] = $params['q2'] = $params['q3'] = $params['q4'] = '%' . $f['q'] . '%';
        }
        if ($f['role'] !== '') {
            $sql .= ' AND role = :role';
            $params['role'] = $f['role'];
        }
        if ($f['status'] !== '') {
            $sql .= ' AND is_banned = :banned';
            $params['banned'] = $f['status'] === 'banned' ? 1 : 0;
        }
        if ($f['gov'] !== '') {
            $sql .= ' AND governorate = :gov';
            $params['gov'] = $f['gov'];
        }
        if ($f['verified'] !== '') {
            $sql .= ' AND is_verified = :ver';
            $params['ver'] = $f['verified'] === 'yes' ? 1 : 0;
        }
        $sql .= ' ORDER BY ' . self::SORTS[$f['sort']][1];
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $row) => UserModel::fromArray($row), $stmt->fetchAll());
    }

    public function countAllUsers(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    public function countBanned(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM users WHERE is_banned = 1')->fetchColumn();
    }

    /** Administrators who can still log in (not banned). */
    private function countActiveAdmins(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM users WHERE role = 'ADMIN' AND is_banned = 0")->fetchColumn();
    }

    // ==============================================================
    // BAN / UNBAN (is_banned = 1 / 0, decided by an admin)
    // ==============================================================
    public function setBanned(int $id, array $post, int $currentAdminId): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $ban = (string) ($post['ban'] ?? '');
        if ($ban !== '0' && $ban !== '1') {
            return ['form' => 'Invalid action.'];
        }
        if ($id === $currentAdminId) {
            return ['form' => 'You cannot ban your own account.'];
        }
        $target = $this->findById($id);
        if (!$target) {
            return ['form' => 'This account no longer exists.'];
        }
        if ($ban === '1' && $target->getRole() === 'ADMIN' && !$target->isBanned() && $this->countActiveAdmins() <= 1) {
            return ['form' => 'The last active administrator cannot be banned.'];
        }
        $stmt = $this->db->prepare('UPDATE users SET is_banned = :b WHERE id = :id');
        $stmt->execute(['b' => (int) $ban, 'id' => $id]);
        return [];
    }

    // ==============================================================
    // CREATE (admin can choose the role; password hashed)
    // ==============================================================
    public function create(array $post): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        [$errors, $clean] = $this->validateUserFields($post, 'required');
        $role = (string) ($post['role'] ?? '');
        if (!in_array($role, UserModel::ROLES, true)) {
            $errors['role'] = 'Choose a valid role.';
        }
        if ($errors) {
            return $errors;
        }
        $user = new UserModel();
        $user->setFullName($clean['full_name']);
        $user->setEmail($clean['email']);
        $user->setPassword(password_hash($clean['password'], PASSWORD_DEFAULT));
        $user->setPhone($clean['phone']);
        $user->setGovernorate($clean['governorate']);
        $user->setRole($role);
        $user->setIsVerified(!empty($post['is_verified']));
        return $this->insertUser($user) ? [] : ['form' => 'The account could not be created.'];
    }

    // ==============================================================
    // UPDATE (password optional: empty = unchanged)
    // ==============================================================
    public function update(int $id, array $post, int $currentAdminId): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        $target = $this->findById($id);
        if (!$target) {
            return ['form' => 'This account no longer exists.'];
        }
        [$errors, $clean] = $this->validateUserFields($post, 'optional', $id);
        $role = (string) ($post['role'] ?? '');
        if (!in_array($role, UserModel::ROLES, true)) {
            $errors['role'] = 'Choose a valid role.';
        } elseif ($id === $currentAdminId && $role !== $target->getRole()) {
            $errors['role'] = 'You cannot change your own role.';
        } elseif ($target->getRole() === 'ADMIN' && $role !== 'ADMIN' && $this->countByRole('ADMIN') <= 1) {
            $errors['role'] = 'This is the last administrator: the platform needs at least one.';
        }
        if ($errors) {
            return $errors;
        }

        $sql = 'UPDATE users SET full_name = :full_name, email = :email, phone = :phone, governorate = :governorate,
                role = :role, is_verified = :is_verified';
        $params = [
            'full_name' => $clean['full_name'], 'email' => $clean['email'], 'phone' => $clean['phone'],
            'governorate' => $clean['governorate'], 'role' => $role,
            'is_verified' => !empty($post['is_verified']) ? 1 : 0, 'id' => $id,
        ];
        if ($clean['password'] !== '') {
            $sql .= ', password = :password';
            $params['password'] = password_hash($clean['password'], PASSWORD_DEFAULT);
        }
        $stmt = $this->db->prepare($sql . ' WHERE id = :id');
        $stmt->execute($params);
        if ($id === $currentAdminId) {
            $_SESSION['full_name'] = $clean['full_name'];
        }
        return [];
    }

    // ==============================================================
    // DELETE
    // ==============================================================
    public function delete(int $id, array $post, int $currentAdminId): array
    {
        if (!$this->verifyCsrfToken($post['csrf_token'] ?? null)) {
            return ['form' => 'Invalid security token. Please try again.'];
        }
        if ($id === $currentAdminId) {
            return ['form' => 'You cannot delete your own account from this list (use "My profile").'];
        }
        $target = $this->findById($id);
        if (!$target) {
            return ['form' => 'This account no longer exists.'];
        }
        if ($target->getRole() === 'ADMIN' && $this->countByRole('ADMIN') <= 1) {
            return ['form' => 'The last administrator cannot be deleted.'];
        }
        $stmt = $this->db->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return [];
    }
}
