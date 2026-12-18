<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || count($argv) !== 3 || !ctype_digit($argv[1]) || !in_array($argv[2], ['blocked', 'issued'], true)) exit(2);
$id = (int) $argv[1];
$invoice = $db->one('SELECT i.* FROM invoices i JOIN parties p ON p.id = i.party_id WHERE i.id = ? AND p.name = ?', [$id, 'HTTP test party']);
if (!$invoice) throw new RuntimeException('Disposable HTTP invoice missing');
$count = (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE source_type = ? AND source_id = ?', ['invoice', $id]);
if ($argv[2] === 'blocked') {
    if ($invoice['status'] !== 'draft' || (int) $invoice['grand_total'] !== 1233 || $count !== 0 || $invoice['journal_entry_id'] !== null) throw new RuntimeException('Mismatched draft changed or posted');
} else {
    if ($invoice['status'] !== 'issued' || (int) $invoice['grand_total'] !== 1234 || $count !== 1 || !$invoice['journal_entry_id']) throw new RuntimeException('Reviewed draft did not issue exactly once');
    $amounts = $db->one('SELECT SUM(debit) debit, SUM(credit) credit FROM journal_lines WHERE journal_entry_id = ?', [(int) $invoice['journal_entry_id']]);
    if ((int) $amounts['debit'] !== 1234 || (int) $amounts['credit'] !== 1234) throw new RuntimeException('Issued ledger not balanced or amount incorrect');
}
echo 'PASS: HTTP invoice ' . $argv[2] . "\n";
