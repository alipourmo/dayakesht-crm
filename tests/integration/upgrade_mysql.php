<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('TEST_DB_NAME') !== 'dayakesht_test_upgrade' || count($argv) !== 2 || !in_array($argv[1], ['fixture', 'verify'], true)) exit(2);
$_SESSION = [];
if ($argv[1] === 'fixture') {
    if ((int) $db->value('SELECT COUNT(*) FROM migrations') !== 1 || $db->value('SELECT migration FROM migrations') !== '001_initial.sql') throw new RuntimeException('Unexpected starting migration history');
    require __DIR__ . '/../../database/seeds/seed.php';
    seed_base($db);
    $party = $db->insert('parties', ['name' => 'Isolated upgrade fixture', 'created_at' => now()]);
    $db->insert('party_roles', ['party_id' => $party, 'role_code' => 'customer', 'created_at' => now()]);
    $user = $db->insert('users', ['name' => 'Upgrade user', 'username' => 'isolated-upgrade-user', 'password_hash' => 'not-a-login-password', 'created_at' => now()]);
    $role = $db->insert('roles', ['code' => 'isolated-upgrade-role', 'name' => 'Upgrade role', 'created_at' => now()]);
    $db->insert('user_roles', ['user_id' => $user, 'role_id' => $role]);
    $permission = (int) $db->value('SELECT id FROM permissions WHERE code = ?', ['invoices.view']);
    $db->insert('role_permissions', ['role_id' => $role, 'permission_id' => $permission]);
    $invoices = new \Dayakesht\Services\InvoiceService();
    $invoice = $invoices->createDraft(['party_id' => $party, 'channel' => 'direct', 'partner_id' => null, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Upgrade invoice fixture', 'quantity' => '1', 'unit_price' => 100000]]);
    $invoices->issue($invoice, 1);
    $payments = new \Dayakesht\Services\PaymentService();
    $receipt = $payments->createReceipt(['party_id' => $party, 'amount' => 40000, 'method' => 'cash', 'payment_date' => '2026-01-01 12:00:00', 'tracking_number' => 'isolated-upgrade-receipt'], [$invoice => 40000]);
    $payments->post($receipt);
    echo "PASS: seeded synthetic financial and RBAC records before upgrade\n";
    exit;
}
$party = (int) $db->value('SELECT id FROM parties WHERE name = ?', ['Isolated upgrade fixture']);
$invoice = $db->one('SELECT * FROM invoices WHERE party_id = ?', [$party]);
$payment = $db->one('SELECT * FROM payments WHERE party_id = ? AND tracking_number = ?', [$party, 'isolated-upgrade-receipt']);
if (!$party || !$invoice || !$payment || $invoice['status'] !== 'partial' || (int) $invoice['grand_total'] !== 100000 || $payment['status'] !== 'posted' || (int) $payment['amount'] !== 40000) throw new RuntimeException('Upgrade changed financial records');
if ((int) $db->value('SELECT amount FROM payment_allocations WHERE invoice_id = ? AND payment_id = ?', [(int) $invoice['id'], (int) $payment['id']]) !== 40000) throw new RuntimeException('Upgrade changed payment allocation');
$amounts = (new \Dayakesht\Services\InvoiceService())->amounts((int) $invoice['id']);
if ($amounts['due'] !== 60000 || (new \Dayakesht\Services\LedgerService())->partyBalance($party, '1201') !== 60000) throw new RuntimeException('Upgrade changed invoice due or ledger balance');
foreach ([$invoice['journal_entry_id'], $payment['journal_entry_id']] as $journalId) {
    $line = $db->one('SELECT SUM(debit) debit, SUM(credit) credit FROM journal_lines WHERE journal_entry_id = ?', [(int) $journalId]);
    if (!$line || (int) $line['debit'] !== (int) $line['credit'] || (int) $line['debit'] <= 0) throw new RuntimeException('Upgrade damaged journal');
}
if ((int) $db->value("SELECT COUNT(*) FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id JOIN role_permissions rp ON rp.role_id=r.id JOIN permissions p ON p.id=rp.permission_id WHERE u.username=? AND r.code=? AND p.code=?", ['isolated-upgrade-user', 'isolated-upgrade-role', 'invoices.view']) !== 1) throw new RuntimeException('Upgrade changed existing role permissions');
$files = glob(__DIR__ . '/../../database/migrations/*.sql') ?: [];
if ((int) $db->value('SELECT COUNT(*) FROM migrations') !== count($files)) throw new RuntimeException('Upgrade migration history incomplete or duplicated');
foreach ($files as $file) if (!$db->value('SELECT migration FROM migrations WHERE migration = ?', [basename($file)])) throw new RuntimeException('Missing upgrade migration ' . basename($file));
foreach (['consultations', 'consultation_samples', 'laboratory_requests', 'laboratory_results', 'laboratory_deliveries', 'laboratory_delivery_corrections', 'laboratory_result_reviews'] as $table) {
    if (!(int) $db->value('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])) throw new RuntimeException('Missing upgraded table ' . $table);
}
if ((int) $db->value('SELECT COUNT(*) FROM permissions WHERE code = ?', ['lab_results.review']) !== 1) throw new RuntimeException('Upgrade permission missing');
echo "PASS: upgraded synthetic records, balances, journals, roles and schema preserved\n";
