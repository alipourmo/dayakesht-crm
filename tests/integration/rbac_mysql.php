<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';

$checks = 0;
$check = function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new \RuntimeException($label);
    $checks++;
    echo "PASS: $label\n";
};
$pdo = $db->pdo();
$pdo->beginTransaction();
try {
    $tag = bin2hex(random_bytes(8));
    $userId = $db->insert('users', [
        'name' => 'RBAC test', 'username' => 'test_' . $tag,
        'password_hash' => 'not-a-login-password', 'is_active' => 1,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    $roleId = $db->insert('roles', ['code' => 'test_' . $tag, 'name' => 'RBAC test', 'created_at' => date('Y-m-d H:i:s')]);
    $permission = 'test.' . $tag;
    $permissionId = $db->insert('permissions', ['code' => $permission, 'name' => 'RBAC test', 'module' => 'test']);
    $db->insert('user_roles', ['user_id' => $userId, 'role_id' => $roleId]);
    $db->update('users', ['name' => 'Updated RBAC test'], 'id = ? AND username = ?', [$userId, 'test_' . $tag]);
    $check($db->value('SELECT name FROM users WHERE id = ?', [$userId]) === 'Updated RBAC test', 'update supports multiple positional WHERE parameters');
    $_SESSION = ['user_id' => $userId, 'permissions' => ['*']];

    $check(!\Dayakesht\Core\Auth::can($permission), 'old session wildcard cannot grant access');
    $db->insert('role_permissions', ['role_id' => $roleId, 'permission_id' => $permissionId]);
    $check(\Dayakesht\Core\Auth::can($permission), 'role grant is recognized');
    $db->execute('DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?', [$roleId, $permissionId]);
    $check(!\Dayakesht\Core\Auth::can($permission), 'role revocation applies without logout');
    $db->insert('role_permissions', ['role_id' => $roleId, 'permission_id' => $permissionId]);
    $db->execute('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?', [$userId, $roleId]);
    $check(!\Dayakesht\Core\Auth::can($permission), 'user role removal applies without logout');
    echo "$checks checks passed; rolling back fixtures.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
