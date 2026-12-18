<?php
namespace Dayakesht\Core;

final class Auth
{
    private static ?array $user = null;

    public static function attempt(string $username, string $password, string $ip): bool
    {
        $db = App::db();
        $user = $db->one('SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1 LIMIT 1', [$username, $username]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $db->update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['last_activity'] = time();
        unset($_SESSION['permissions']);
        self::$user = $user;
        $db->update('users', ['last_login_at' => now(), 'last_login_ip' => $ip], 'id = ?', [$user['id']]);
        return true;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $id = (int) ($_SESSION['user_id'] ?? 0);
        if ($id < 1) {
            return null;
        }
        self::$user = App::db()->one('SELECT id, name, username, email, is_active FROM users WHERE id = ? AND is_active = 1', [$id]);
        return self::$user;
    }

    public static function id(): ?int
    {
        return self::user() ? (int) self::user()['id'] : null;
    }

    public static function can(string $permission): bool
    {
        if (!self::check()) {
            return false;
        }
        // Never trust permissions stored in a session: an administrator may have
        // changed this user's roles or a role's grants since the previous request.
        $rows = App::db()->select(
            'SELECT DISTINCT p.code FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             JOIN user_roles ur ON ur.role_id = rp.role_id
             WHERE ur.user_id = ?',
            [self::id()]
        );
        $permissions = array_column($rows, 'code');
        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        self::$user = null;
    }
}
