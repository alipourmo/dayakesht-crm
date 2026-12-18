<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || count($argv) !== 3 || !ctype_digit($argv[1]) || !ctype_digit($argv[2])) exit(2);
$check = $db->one('SELECT c.*, p.status payment_status, p.journal_entry_id FROM checks c JOIN payments p ON p.id=c.payment_id WHERE c.id=? AND c.party_id=?', [(int) $argv[1], (int) $argv[2]]);
if (!$check || $check['status'] !== 'registered' || $check['payment_status'] !== 'posted' || (int) $check['amount'] !== 1001 || $check['issue_date'] !== '2026-01-01' || $check['due_date'] !== '2026-01-02' || !$check['journal_entry_id']) throw new RuntimeException('Check or payment state incorrect');
if ((int) $db->value('SELECT COUNT(*) FROM check_events WHERE check_id=?', [$check['id']]) !== 1) throw new RuntimeException('Unexpected check events');
if ((int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type=? AND entity_id=? AND action=?', ['check', $check['id'], 'create']) !== 1) throw new RuntimeException('Check audit missing');
echo "PASS: posted check, journal and audit\n";
