<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || count($argv) !== 4 || !ctype_digit($argv[1]) || !ctype_digit($argv[2]) || !in_array($argv[3], ['posted', 'void'], true)) exit(2);
$paymentId = (int) $argv[1]; $invoiceId = (int) $argv[2];
$payment = $db->one('SELECT pay.* FROM payments pay JOIN parties p ON p.id = pay.party_id WHERE pay.id = ? AND p.name = ?', [$paymentId, 'HTTP test party']);
if (!$payment || $payment['status'] !== $argv[3] || (int) $payment['amount'] !== 1001 || $payment['type'] !== 'receipt') throw new RuntimeException('HTTP receipt conversion or status incorrect');
if ((int) $db->value('SELECT COUNT(*) FROM payments WHERE party_id = ?', [(int) $payment['party_id']]) !== 1) throw new RuntimeException('Unexpected payment was persisted');
if ((int) $db->value('SELECT amount FROM payment_allocations WHERE payment_id = ? AND invoice_id = ?', [$paymentId, $invoiceId]) !== 1001) throw new RuntimeException('HTTP receipt allocation incorrect');
$journal = $db->one('SELECT SUM(debit) debit, SUM(credit) credit FROM journal_lines WHERE journal_entry_id = ?', [(int) $payment['journal_entry_id']]);
if ((int) $journal['debit'] !== 1001 || (int) $journal['credit'] !== 1001) throw new RuntimeException('HTTP receipt ledger amount incorrect');
$amounts = (new \Dayakesht\Services\InvoiceService())->amounts($invoiceId);
$expectedDue = $argv[3] === 'posted' ? 1111488388034038 : 1111488388035039;
if ($amounts['due'] !== $expectedDue) throw new RuntimeException('HTTP receipt due after posting/reversal incorrect');
if ($argv[3] === 'void' && (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE reversal_of = ?', [(int) $payment['journal_entry_id']]) !== 1) throw new RuntimeException('Receipt reversal journal missing');
echo 'PASS: HTTP receipt ' . $argv[3] . "\n";
