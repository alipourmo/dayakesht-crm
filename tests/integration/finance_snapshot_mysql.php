<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true') throw new RuntimeException('Disposable CI only');
$_SESSION = [];
$payments = new \Dayakesht\Services\PaymentService();
$invoices = new \Dayakesht\Services\InvoiceService();

if (in_array(($argv[1] ?? ''), ['worker', 'eligibility'], true)) {
    if (count($argv) !== 4 || !ctype_digit($argv[2]) || !ctype_digit($argv[3])) exit(2);
    if ($db->value('SELECT @@transaction_isolation') !== 'REPEATABLE-READ') throw new RuntimeException('Expected MySQL REPEATABLE READ');
    $db->pdo()->beginTransaction();
    // Force a REPEATABLE READ snapshot before the other connection posts.
    $db->value('SELECT COUNT(*) FROM payments');
    echo "READY\n"; flush();
    if (trim((string) fgets(STDIN)) !== 'GO') throw new RuntimeException('Worker not released');
    try {
        if ($argv[1] === 'eligibility') {
            (new \Dayakesht\Services\CommissionService())->updateEligibilityForInvoice((int) $argv[3]);
        } else {
            $payments->post((int) $argv[2]);
        }
        $db->pdo()->commit();
        echo "POSTED\n";
    } catch (InvalidArgumentException $e) {
        $db->pdo()->rollBack();
        echo "REJECTED\n";
    }
    exit;
}

$party = $db->insert('parties', ['name' => 'Disposable concurrency test', 'created_at' => now()]);
$invoice = $invoices->createDraft(['party_id' => $party, 'channel' => 'direct', 'partner_id' => null, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Concurrent allocation', 'quantity' => '1', 'unit_price' => 100000]]);
$invoices->issue($invoice);
$data = ['party_id' => $party, 'amount' => 60000, 'method' => 'cash', 'payment_date' => '2026-01-01 12:00:00'];
$first = $payments->createReceipt($data, [$invoice => 60000]);
$second = $payments->createReceipt($data, [$invoice => 60000]);
$proc = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $second, (string) $invoice], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($proc)) throw new RuntimeException('Could not start worker');
stream_set_timeout($pipes[1], 30);
try {
    if (trim((string) fgets($pipes[1])) !== 'READY') throw new RuntimeException('Worker snapshot was not ready');
    $payments->post($first);
    fwrite($pipes[0], "GO\n"); fclose($pipes[0]);
    $out = trim((string) stream_get_contents($pipes[1]));
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($proc); $proc = null;
    if ($exit !== 0 || $out !== 'REJECTED') throw new RuntimeException("Stale transaction not rejected: $out $err");
    $amounts = $invoices->amounts($invoice);
    if ($amounts['allocated'] !== 60000 || $amounts['due'] !== 40000) throw new RuntimeException('Incorrect invoice balance after stale post');
    if ($db->value('SELECT status FROM payments WHERE id = ?', [$second]) !== 'draft') throw new RuntimeException('Rejected payment changed');
    if ((int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE event_key = ?', ['payment:' . $second . ':post']) !== 0) throw new RuntimeException('Rejected payment journal persisted');
    echo "PASS: stale repeatable-read allocation rejected without journal\n";
} finally {
    if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); }
}

// A second stale transaction may validly post a remaining allocation. Both
// status and commission eligibility must reflect the first committed receipt.
$partner = $db->insert('parties', ['name' => 'Snapshot commission partner', 'created_at' => now()]);
$db->insert('party_roles', ['party_id' => $partner, 'role_code' => 'sales_partner', 'created_at' => now()]);
$db->insert('commission_rules', ['name' => 'Snapshot commission', 'partner_id' => $partner, 'channel' => 'partner', 'calculation_type' => 'percent_sales', 'rate' => '10.0000', 'starts_on' => '2025-01-01', 'created_at' => now()]);
$invoice2 = $invoices->createDraft(['party_id' => $party, 'channel' => 'partner', 'partner_id' => $partner, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Snapshot eligibility', 'quantity' => '1', 'unit_price' => 100000]]);
$invoices->issue($invoice2);
$data['amount'] = 50000;
$receiptA = $payments->createReceipt($data, [$invoice2 => 50000]);
$receiptB = $payments->createReceipt($data, [$invoice2 => 50000]);
$proc = proc_open([PHP_BINARY, __FILE__, 'worker', (string) $receiptB, (string) $invoice2], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($proc)) throw new RuntimeException('Could not start second worker');
stream_set_timeout($pipes[1], 30);
try {
    if (trim((string) fgets($pipes[1])) !== 'READY') throw new RuntimeException('Second worker snapshot was not ready');
    $payments->post($receiptA);
    fwrite($pipes[0], "GO\n"); fclose($pipes[0]);
    $out = trim((string) stream_get_contents($pipes[1])); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($proc); $proc = null;
    if ($exit !== 0 || $out !== 'POSTED') throw new RuntimeException("Valid stale transaction failed: $out $err");
    if ($db->value('SELECT status FROM invoices WHERE id = ?', [$invoice2]) !== 'paid') throw new RuntimeException('Invoice status ignored committed receipt');
    $calc = $db->one('SELECT policy, accrued_amount, eligible_amount FROM commission_calculations WHERE invoice_id = ?', [$invoice2]);
    if (!$calc || $calc['policy'] !== 'collection' || (int) $calc['accrued_amount'] !== 10000 || (int) $calc['eligible_amount'] !== 10000) throw new RuntimeException('Commission eligibility ignored committed receipt');
    echo "PASS: stale snapshot uses current invoice status and collection eligibility\n";
} finally {
    if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); }
}

// An already-open snapshot must not undo eligibility after a cheque clears.
$invoice3 = $invoices->createDraft(['party_id' => $party, 'channel' => 'partner', 'partner_id' => $partner, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Snapshot cheque', 'quantity' => '1', 'unit_price' => 100000]]);
$invoices->issue($invoice3);
$chequePayment = $payments->createReceipt(['party_id' => $party, 'amount' => 40000, 'method' => 'cheque', 'payment_date' => '2026-01-01 12:00:00'], [$invoice3 => 40000]);
$payments->post($chequePayment, ['number' => 'SNAPSHOT-' . bin2hex(random_bytes(5))]);
$cheque = (int) $db->value('SELECT id FROM checks WHERE payment_id = ?', [$chequePayment]);
$proc = proc_open([PHP_BINARY, __FILE__, 'eligibility', (string) $chequePayment, (string) $invoice3], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($proc)) throw new RuntimeException('Could not start cheque worker');
stream_set_timeout($pipes[1], 30);
try {
    if (trim((string) fgets($pipes[1])) !== 'READY') throw new RuntimeException('Cheque worker snapshot was not ready');
    (new \Dayakesht\Services\CheckService())->transition($cheque, 'cleared', ['event_date' => '2026-01-02 12:00:00']);
    fwrite($pipes[0], "GO\n"); fclose($pipes[0]);
    $out = trim((string) stream_get_contents($pipes[1])); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($proc); $proc = null;
    if ($exit !== 0 || $out !== 'POSTED') throw new RuntimeException("Cheque eligibility worker failed: $out $err");
    if ((int) $db->value('SELECT eligible_amount FROM commission_calculations WHERE invoice_id = ?', [$invoice3]) !== 4000) throw new RuntimeException('Stale snapshot lost cheque clearing eligibility');
    echo "PASS: stale snapshot keeps cleared cheque eligibility\n";
} finally {
    if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); }
}
