<?php
declare(strict_types=1);
// Only a marked, explicitly permitted loopback test DB is accepted.
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true') { fwrite(STDERR, "HTTP fixture is restricted to disposable CI.\n"); exit(2); }
$tag = bin2hex(random_bytes(8));
$password = bin2hex(random_bytes(16));
$users = [];
$userIds = [];
$roleIds = [];
$db->execute('INSERT IGNORE INTO permissions (code, name, module) VALUES (?, ?, ?)', ['notifications.view', 'Notifications', 'notifications']);
foreach (['allowed' => ['consultations.view', 'consultations.upload'], 'denied' => ['consultations.upload', 'notifications.view'], 'internal' => ['consultations.view', 'consultations.view_internal_notes'], 'sample' => ['consultations.view', 'samples.view', 'samples.create', 'lab_requests.view', 'lab_requests.create', 'lab_results.view', 'lab_results.create', 'lab_results.upload', 'lab_results.review', 'lab_deliveries.view', 'lab_deliveries.create', 'lab_deliveries.correct'], 'lab_only' => ['consultations.view', 'samples.view', 'lab_requests.view'], 'followup_manager' => ['consultations.view', 'consultations.manage_followups'], 'backup_manager' => ['backups.manage'], 'finance' => ['invoices.view', 'invoices.create', 'invoices.issue', 'payments.view', 'payments.create', 'payments.post', 'checks.view', 'checks.manage', 'expenses.view', 'expenses.manage'], 'checks_only' => ['checks.view', 'checks.manage'], 'payment_create_only' => ['payments.create']] as $name => $permissions) {
    $user = $db->insert('users', ['name' => 'HTTP test', 'username' => 'http_' . $name . '_' . $tag, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'created_at' => now()]);
    $role = $db->insert('roles', ['code' => 'http_' . $name . '_' . $tag, 'name' => 'HTTP test', 'created_at' => now()]);
    $db->insert('user_roles', ['user_id' => $user, 'role_id' => $role]);
    foreach ($permissions as $permission) {
        $permissionId = $db->value('SELECT id FROM permissions WHERE code = ?', [$permission]);
        if (!$permissionId) throw new RuntimeException('Missing permission ' . $permission);
        $db->insert('role_permissions', ['role_id' => $role, 'permission_id' => $permissionId]);
    }
    $users[$name] = 'http_' . $name . '_' . $tag;
    $userIds[$name] = $user;
    $roleIds[$name] = $role;
}
$party = $db->insert('parties', ['name' => 'HTTP test party', 'created_at' => now()]);
$db->insert('party_roles', ['party_id' => $party, 'role_code' => 'customer', 'created_at' => now()]);
$expenseCategory = $db->insert('expense_categories', ['name' => 'HTTP expense category ' . $tag, 'is_active' => 1]);
$inactiveExpenseCategory = $db->insert('expense_categories', ['name' => 'HTTP inactive category ' . $tag, 'is_active' => 0]);
$cases = [];
foreach (['new', 'closed'] as $status) {
    $cases[$status] = $db->insert('consultations', [
        'code' => 'HTTP-' . $status . '-' . $tag, 'party_id' => $party, 'title' => 'HTTP case',
        'request_type' => 'other', 'source' => 'phone', 'description' => 'Test', 'priority' => 'normal',
        'status' => $status, 'created_at' => now(),
    ]);
}
$db->insert('consultation_notes', ['consultation_id' => $cases['new'], 'note_type' => 'note', 'body' => 'INTERNAL-HTTP-MARKER-' . $tag, 'is_internal' => 1, 'created_at' => now()]);
$laboratory = $db->insert('parties', ['name' => 'HTTP test laboratory', 'created_at' => now()]);
$db->insert('party_roles', ['party_id' => $laboratory, 'role_code' => 'laboratory', 'created_at' => now()]);
$invoice = (new \Dayakesht\Services\InvoiceService())->createDraft(['party_id' => $party, 'channel' => 'direct', 'partner_id' => null, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'HTTP invoice precision', 'quantity' => '0.1234', 'unit_price' => 10000]]);
// Simulate a legacy draft with a stale amount; never create a posted invoice here.
$db->update('invoices', ['subtotal' => 1233, 'grand_total' => 1233], 'id = ?', [$invoice]);
echo json_encode(['users' => $users, 'user_ids' => $userIds, 'role_ids' => $roleIds, 'password' => $password, 'cases' => $cases, 'party' => $party, 'expense_category' => $expenseCategory, 'inactive_expense_category' => $inactiveExpenseCategory, 'invoice' => $invoice, 'laboratory' => $laboratory, 'internal_marker' => 'INTERNAL-HTTP-MARKER-' . $tag], JSON_THROW_ON_ERROR);
