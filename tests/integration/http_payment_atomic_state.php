<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || !in_array(count($argv), [4, 5], true) || !ctype_digit($argv[1]) || !ctype_digit($argv[2]) || !preg_match('/^[a-f0-9]{40}$/D', $argv[3])) exit(2);
$route = $argv[4] ?? 'payments.store';
if (!in_array($route, ['payments.store', 'checks.store'], true)) exit(2);
$party = (int) $argv[1]; $user = (int) $argv[2]; $key = $argv[3];
if (!$db->value('SELECT id FROM parties WHERE id = ? AND name = ?', [$party, 'HTTP test party'])) throw new RuntimeException('Unexpected test party');
echo json_encode([
    'payments' => (int) $db->value('SELECT COUNT(*) FROM payments WHERE party_id = ?', [$party]),
    'allocations' => (int) $db->value('SELECT COUNT(*) FROM payment_allocations a JOIN payments p ON p.id = a.payment_id WHERE p.party_id = ?', [$party]),
    'checks' => (int) $db->value('SELECT COUNT(*) FROM checks WHERE party_id = ?', [$party]),
    'journals' => (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE source_type = ?', ['payment']),
    'keys' => (int) $db->value('SELECT COUNT(*) FROM idempotency_keys WHERE user_id = ? AND route = ? AND request_key = ?', [$user, $route, $key]),
    'check_audit' => (int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE user_id = ? AND action = ? AND entity_type = ?', [$user, 'create', 'check']),
    'sequence' => (int) $db->value('SELECT current_number FROM document_sequences WHERE name = ?', ['payment']),
    'audit' => (int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE user_id = ? AND action = ? AND entity_type = ?', [$user, 'post', 'receipt']),
], JSON_THROW_ON_ERROR);
