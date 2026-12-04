<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Auth;
use Dayakesht\Services\AuditService;

final class UserController extends Controller
{
    public function index(): void
    {
        $users = $this->db()->select('SELECT u.*, GROUP_CONCAT(r.name) roles FROM users u LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id GROUP BY u.id ORDER BY u.id');
        $this->view('users/index', ['title' => 'کاربران و نقش‌ها', 'users' => $users]);
    }

    public function create(): void
    {
        $this->view('users/form', ['title' => 'کاربر جدید', 'user' => null, 'roles' => $this->allRoles(), 'userRoles' => []]);
    }

    public function store(): void
    {
        $data = $this->userData();
        if (strlen((string) ($_POST['password'] ?? '')) < 12) $this->fail('رمز عبور باید دست‌کم ۱۲ نویسه باشد.', 'users/create');
        $data['password_hash'] = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $data['created_at'] = now();
        $id = $this->db()->transaction(function ($db) use ($data) {
            $id = $db->insert('users', array_diff_key($data, ['roles' => 1]));
            $this->syncRoles($id, $data['roles']);
            return $id;
        });
        (new AuditService())->log('create', 'user', $id, null, ['username' => $data['username'], 'roles' => $data['roles']], 'ایجاد کاربر');
        $this->success('کاربر ایجاد شد.', 'users');
    }

    public function edit(int $id): void
    {
        $user = $this->db()->one('SELECT * FROM users WHERE id=?', [$id]);
        if (!$user) redirect('users');
        $this->view('users/form', ['title' => 'ویرایش کاربر', 'user' => $user, 'roles' => $this->allRoles(), 'userRoles' => array_column($this->db()->select('SELECT role_id FROM user_roles WHERE user_id=?', [$id]), 'role_id')]);
    }

    public function update(int $id): void
    {
        $data = $this->userData();
        $password = (string) ($_POST['password'] ?? '');
        if ($password !== '') {
            if (strlen($password) < 12) $this->fail('رمز عبور باید دست‌کم ۱۲ نویسه باشد.', 'users/' . $id . '/edit');
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        $data['updated_at'] = now();
        $this->db()->transaction(function ($db) use ($id, $data) {
            $db->update('users', array_diff_key($data, ['roles' => 1]), 'id=?', [$id]);
            $this->syncRoles($id, $data['roles']);
        });
        (new AuditService())->log('update', 'user', $id, null, ['username' => $data['username'], 'roles' => $data['roles']], 'ویرایش کاربر و دسترسی');
        $this->success('کاربر و نقش‌ها به‌روزرسانی شد.', 'users');
    }

    public function toggle(int $id): void
    {
        if ($id === Auth::id()) $this->fail('نمی‌توانید حساب خودتان را غیرفعال کنید.', 'users');
        $user = $this->db()->one('SELECT * FROM users WHERE id=?', [$id]);
        $this->db()->update('users', ['is_active' => $user['is_active'] ? 0 : 1], 'id=?', [$id]);
        (new AuditService())->log('toggle', 'user', $id, null, null, 'تغییر وضعیت کاربر');
        $this->success('وضعیت کاربر تغییر کرد.', 'users');
    }

    public function roles(): void
    {
        $roles = $this->db()->select('SELECT * FROM roles ORDER BY id');
        $permissions = $this->db()->select('SELECT * FROM permissions ORDER BY module,id');
        $matrix = [];
        foreach ($this->db()->select('SELECT * FROM role_permissions') as $row) $matrix[$row['role_id']][] = $row['permission_id'];
        $this->view('users/roles', ['title' => 'نقش‌ها و سطح دسترسی', 'roles' => $roles, 'permissions' => $permissions, 'matrix' => $matrix]);
    }

    public function updateRole(int $id): void
    {
        $role = $this->db()->one('SELECT * FROM roles WHERE id=?', [$id]);
        if (!$role) redirect('roles');
        $permissions = array_map('intval', $_POST['permissions'] ?? []);
        if ($role['code'] === 'admin') {
            $wildcard = $this->db()->value("SELECT id FROM permissions WHERE code='*'");
            $permissions = $wildcard ? [(int) $wildcard] : [];
        }
        $this->db()->transaction(function ($db) use ($id, $permissions) {
            $db->execute('DELETE FROM role_permissions WHERE role_id=?', [$id]);
            foreach ($permissions as $permissionId) $db->execute('INSERT INTO role_permissions (role_id,permission_id) VALUES (?,?)', [$id, $permissionId]);
        });
        unset($_SESSION['permissions']);
        (new AuditService())->log('update', 'role', $id, null, ['permissions' => $permissions], 'تغییر سطح دسترسی نقش');
        $this->success('دسترسی‌های نقش به‌روزرسانی شد.', 'roles');
    }

    private function userData(): array
    {
        $username = trim((string) ($_POST['username'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $roles = array_map('intval', $_POST['roles'] ?? []);
        if ($username === '' || $name === '' || !$roles) $this->fail('نام، نام کاربری و حداقل یک نقش الزامی است.', 'users/create');
        return ['name' => $name, 'username' => $username, 'email' => trim((string) ($_POST['email'] ?? '')) ?: null, 'is_active' => isset($_POST['is_active']) ? 1 : 0, 'roles' => $roles];
    }

    private function syncRoles(int $userId, array $roles): void
    {
        $this->db()->execute('DELETE FROM user_roles WHERE user_id=?', [$userId]);
        foreach ($roles as $roleId) $this->db()->execute('INSERT INTO user_roles (user_id,role_id) VALUES (?,?)', [$userId, $roleId]);
    }

    private function allRoles(): array
    {
        return $this->db()->select('SELECT * FROM roles ORDER BY id');
    }
}
