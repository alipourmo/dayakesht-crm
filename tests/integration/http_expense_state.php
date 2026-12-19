<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || count($argv) !== 3 || !ctype_digit($argv[1]) || !ctype_digit($argv[2])) exit(2);
$user = (int) $argv[1]; $category = (int) $argv[2];
if (!$db->value("SELECT id FROM expense_categories WHERE id=? AND name LIKE 'HTTP expense category %'", [$category])) throw new RuntimeException('Unexpected fixture category');
$expense = $db->one('SELECT id, amount, expense_date, status, journal_entry_id, payment_id FROM expenses WHERE category_id=? AND created_by=? ORDER BY id DESC LIMIT 1', [$category, $user]);
$result = [
    'count' => (int) $db->value('SELECT COUNT(*) FROM expenses WHERE category_id=? AND created_by=?', [$category, $user]),
    'sequence' => (int) $db->value('SELECT current_number FROM document_sequences WHERE name=?', ['expense']),
    'expense' => $expense,
    'journal_count' => $expense ? (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE source_type=? AND source_id=?', ['expense', $expense['id']]) : 0,
    'post_audit' => $expense ? (int) $db->value('SELECT COUNT(*) FROM audit_logs WHERE entity_type=? AND entity_id=? AND action=?', ['expense', $expense['id'], 'post']) : 0,
];
echo json_encode($result, JSON_THROW_ON_ERROR);
