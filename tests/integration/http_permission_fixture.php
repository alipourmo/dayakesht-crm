<?php
declare(strict_types=1);
// Strictly limited to the marked, disposable local CI database and generated fixtures.
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || count($argv) !== 4 || !ctype_digit($argv[2])) exit(2);
[$script, $operation, $id, $permission] = $argv;
if (!in_array($operation, ['grant', 'revoke', 'disable'], true) || !in_array($permission, ['lab_results.view', 'samples.view'], true)) exit(2);
if ($operation === 'disable') {
    $username = $db->value('SELECT username FROM users WHERE id = ?', [(int) $id]);
    if (!is_string($username) || !preg_match('/^http_sample_[a-f0-9]{16}$/D', $username)) throw new RuntimeException('Unexpected HTTP fixture user');
    if ($db->update('users', ['is_active' => 0], 'id = ?', [(int) $id]) !== 1) throw new RuntimeException('Fixture user was not disabled');
} else {
    $code = $db->value('SELECT code FROM roles WHERE id = ?', [(int) $id]);
    if (!is_string($code) || !preg_match('/^http_sample_[a-f0-9]{16}$/D', $code)) throw new RuntimeException('Unexpected HTTP fixture role');
    $permissionId = (int) $db->value('SELECT id FROM permissions WHERE code = ?', [$permission]);
    if (!$permissionId) throw new RuntimeException('Missing permission');
    if ($operation === 'revoke') {
        if ($db->execute('DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?', [(int) $id, $permissionId]) !== 1) throw new RuntimeException('Fixture permission was not revoked');
    } else {
        $db->insert('role_permissions', ['role_id' => (int) $id, 'permission_id' => $permissionId]);
    }
}
