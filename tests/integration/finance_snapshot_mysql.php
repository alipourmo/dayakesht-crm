<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true') throw new RuntimeException('Disposable CI only');
$_SESSION = [];
$payments = new \Dayakesht\Services\PaymentService();
$invoices = new \Dayakesht\Services\InvoiceService();

if (in_array(($argv[1] ?? ''), ['worker', 'eligibility', 'race', 'credit-race', 'payout-race', 'cancel-receipt', 'cancel-credit', 'race-cancel'], true)) {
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
        } elseif ($argv[1] === 'credit-race') {
            $invoices->creditNote((int) $argv[3], 60000, 'Concurrent disposable test');
        } elseif ($argv[1] === 'payout-race') {
            (new \Dayakesht\Services\CommissionService())->payout((int) $argv[2], 6000, ['method' => 'cash', 'payment_date' => '2026-01-03 12:00:00']);
        } elseif (in_array($argv[1], ['cancel-receipt', 'cancel-credit', 'race-cancel'], true)) {
            $invoices->cancel((int) $argv[3], 'Disposable stale cancellation');
        } else {
            $payments->post((int) $argv[2]);
        }
        $db->pdo()->commit();
        echo "POSTED\n";
    } catch (InvalidArgumentException $e) {
        if ($db->pdo()->inTransaction()) $db->pdo()->rollBack();
        echo "REJECTED\n";
    } catch (PDOException $e) {
        if ($db->pdo()->inTransaction()) $db->pdo()->rollBack();
        if (!in_array($argv[1], ['race', 'credit-race', 'payout-race', 'race-cancel'], true) || $e->getCode() !== '40001') throw $e;
        echo "DEADLOCK\n";
    } catch (RuntimeException $e) {
        if ($db->pdo()->inTransaction()) $db->pdo()->rollBack();
        $expected = in_array($argv[1], ['cancel-receipt', 'race-cancel'], true) ? 'فاکتور دارای دریافت است' : ($argv[1] === 'cancel-credit' ? 'برای فاکتور سند اعتباری ثبت شده است' : null);
        if ($expected === null || !str_contains($e->getMessage(), $expected)) throw $e;
        echo "REJECTED\n";
    }
    exit;
}

$party = $db->insert('parties', ['name' => 'Disposable concurrency test', 'created_at' => now()]);
$invoice = $invoices->createDraft(['party_id' => $party, 'channel' => 'direct', 'partner_id' => null, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Concurrent allocation', 'quantity' => '1', 'unit_price' => 100000]]);
$invoices->issue($invoice, 1);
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
$invoices->issue($invoice2, 1);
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
$invoices->issue($invoice3, 1);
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

// Release two independent processes together against the same invoice. One
// may lose with a validation error or InnoDB deadlock, but never partially post.
$invoice4 = $invoices->createDraft(['party_id' => $party, 'channel' => 'direct', 'partner_id' => null, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Concurrent writers', 'quantity' => '1', 'unit_price' => 100000]]);
$invoices->issue($invoice4, 1);
$data['amount'] = 60000;
$raceIds = [$payments->createReceipt($data, [$invoice4 => 60000]), $payments->createReceipt($data, [$invoice4 => 60000])];
$workers = [];
try {
    foreach ($raceIds as $id) {
        $proc = proc_open([PHP_BINARY, __FILE__, 'race', (string) $id, (string) $invoice4], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('Could not start race worker');
        stream_set_timeout($pipes[1], 60);
        $workers[] = ['proc' => $proc, 'pipes' => $pipes];
    }
    foreach ($workers as $worker) {
        if (trim((string) fgets($worker['pipes'][1])) !== 'READY') throw new RuntimeException('Race worker not ready');
    }
    foreach ($workers as $worker) { fwrite($worker['pipes'][0], "GO\n"); fclose($worker['pipes'][0]); }
    $results = [];
    foreach ($workers as &$worker) {
        $out = trim((string) stream_get_contents($worker['pipes'][1]));
        $err = stream_get_contents($worker['pipes'][2]);
        fclose($worker['pipes'][1]); fclose($worker['pipes'][2]);
        $exit = proc_close($worker['proc']); $worker['proc'] = null;
        if ($exit !== 0 || !in_array($out, ['POSTED', 'REJECTED', 'DEADLOCK'], true)) throw new RuntimeException("Unexpected race result: $out $err");
        $results[] = $out;
    }
    unset($worker);
    if (count(array_filter($results, fn($result) => $result === 'POSTED')) !== 1) throw new RuntimeException('Concurrent race did not commit exactly one receipt');
    $amounts = $invoices->amounts($invoice4);
    if ($amounts['allocated'] !== 60000 || $amounts['due'] !== 40000) throw new RuntimeException('Concurrent race left incorrect balance');
    $states = $db->select('SELECT id, status, journal_entry_id FROM payments WHERE id IN (?, ?) ORDER BY id', $raceIds);
    $posted = array_values(array_filter($states, fn($row) => $row['status'] === 'posted'));
    $draft = array_values(array_filter($states, fn($row) => $row['status'] === 'draft'));
    if (count($posted) !== 1 || count($draft) !== 1 || $draft[0]['journal_entry_id'] !== null) throw new RuntimeException('Concurrent race left incorrect payment state');
    $journals = (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE event_key IN (?, ?)', ['payment:' . $raceIds[0] . ':post', 'payment:' . $raceIds[1] . ':post']);
    if ($journals !== 1) throw new RuntimeException('Concurrent race left duplicate journal');
    echo "PASS: concurrent receipts leave exactly one committed journal and correct balance\n";
} finally {
    foreach ($workers as $worker) if (is_resource($worker['proc'])) { proc_terminate($worker['proc']); proc_close($worker['proc']); }
}

// Parallel credit notes must not together exceed the original invoice.
$invoice5 = $invoices->createDraft(['party_id' => $party, 'channel' => 'direct', 'partner_id' => null, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Concurrent credits', 'quantity' => '1', 'unit_price' => 100000]]);
$invoices->issue($invoice5, 1);
$workers = [];
try {
    for ($i = 0; $i < 2; $i++) {
        $proc = proc_open([PHP_BINARY, __FILE__, 'credit-race', (string) $invoice5, (string) $invoice5], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('Could not start credit race worker');
        stream_set_timeout($pipes[1], 60);
        $workers[] = ['proc' => $proc, 'pipes' => $pipes];
    }
    foreach ($workers as $worker) {
        if (trim((string) fgets($worker['pipes'][1])) !== 'READY') throw new RuntimeException('Credit race worker not ready');
    }
    foreach ($workers as $worker) { fwrite($worker['pipes'][0], "GO\n"); fclose($worker['pipes'][0]); }
    $results = [];
    foreach ($workers as &$worker) {
        $out = trim((string) stream_get_contents($worker['pipes'][1]));
        $err = stream_get_contents($worker['pipes'][2]);
        fclose($worker['pipes'][1]); fclose($worker['pipes'][2]);
        $exit = proc_close($worker['proc']); $worker['proc'] = null;
        if ($exit !== 0 || !in_array($out, ['POSTED', 'REJECTED', 'DEADLOCK'], true)) throw new RuntimeException("Unexpected credit race result: $out $err");
        $results[] = $out;
    }
    unset($worker);
    if (count(array_filter($results, fn($result) => $result === 'POSTED')) !== 1) throw new RuntimeException('Concurrent credit race did not commit exactly once');
    $amounts = $invoices->amounts($invoice5);
    if ($amounts['credited'] !== 60000 || $amounts['due'] !== 40000) throw new RuntimeException('Concurrent credit balance incorrect');
    if ((int) $db->value('SELECT COUNT(*) FROM credit_notes WHERE invoice_id = ?', [$invoice5]) !== 1) throw new RuntimeException('Concurrent credit records incorrect');
    if ((int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE source_type = ? AND source_id = ?', ['credit_note', $invoice5]) !== 1) throw new RuntimeException('Concurrent credit journals incorrect');
    if ($db->value('SELECT status FROM invoices WHERE id = ?', [$invoice5]) !== 'partial') throw new RuntimeException('Concurrent credit invoice status incorrect');
    echo "PASS: concurrent credit notes leave one correction and balanced remaining invoice\n";
} finally {
    foreach ($workers as $worker) if (is_resource($worker['proc'])) { proc_terminate($worker['proc']); proc_close($worker['proc']); }
}

// Concurrent payouts cannot both spend the same commission entitlement.
$payoutPartner = $db->insert('parties', ['name' => 'Concurrent payout partner', 'created_at' => now()]);
$db->insert('party_roles', ['party_id' => $payoutPartner, 'role_code' => 'sales_partner', 'created_at' => now()]);
$db->insert('commission_rules', ['name' => 'Concurrent payout rule', 'partner_id' => $payoutPartner, 'channel' => 'partner', 'calculation_type' => 'percent_sales', 'rate' => '10.0000', 'starts_on' => '2025-01-01', 'created_at' => now()]);
$invoice6 = $invoices->createDraft(['party_id' => $party, 'channel' => 'partner', 'partner_id' => $payoutPartner, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Concurrent payouts', 'quantity' => '1', 'unit_price' => 100000]]);
$invoices->issue($invoice6, 1);
$receipt = $payments->createReceipt(['party_id' => $party, 'amount' => 100000, 'method' => 'cash', 'payment_date' => '2026-01-02 12:00:00'], [$invoice6 => 100000]);
$payments->post($receipt);
$workers = [];
try {
    for ($i = 0; $i < 2; $i++) {
        $proc = proc_open([PHP_BINARY, __FILE__, 'payout-race', (string) $payoutPartner, (string) $invoice6], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('Could not start payout race worker');
        stream_set_timeout($pipes[1], 60);
        $workers[] = ['proc' => $proc, 'pipes' => $pipes];
    }
    foreach ($workers as $worker) {
        if (trim((string) fgets($worker['pipes'][1])) !== 'READY') throw new RuntimeException('Payout race worker not ready');
    }
    foreach ($workers as $worker) { fwrite($worker['pipes'][0], "GO\n"); fclose($worker['pipes'][0]); }
    $results = [];
    foreach ($workers as &$worker) {
        $out = trim((string) stream_get_contents($worker['pipes'][1])); $err = stream_get_contents($worker['pipes'][2]);
        fclose($worker['pipes'][1]); fclose($worker['pipes'][2]);
        $exit = proc_close($worker['proc']); $worker['proc'] = null;
        if ($exit !== 0 || !in_array($out, ['POSTED', 'REJECTED', 'DEADLOCK'], true)) throw new RuntimeException("Unexpected payout race result: $out $err");
        $results[] = $out;
    }
    unset($worker);
    if (count(array_filter($results, fn($result) => $result === 'POSTED')) !== 1) throw new RuntimeException('Concurrent payout race did not commit exactly once');
    $calc = $db->one('SELECT eligible_amount, paid_amount FROM commission_calculations WHERE invoice_id = ?', [$invoice6]);
    if ((int) $calc['eligible_amount'] !== 10000 || (int) $calc['paid_amount'] !== 6000) throw new RuntimeException('Concurrent payout commission balances incorrect');
    $payout = $db->one('SELECT id, amount, status, payment_id, journal_entry_id FROM commission_payouts WHERE partner_id = ?', [$payoutPartner]);
    if (!$payout || (int) $payout['amount'] !== 6000 || $payout['status'] !== 'posted') throw new RuntimeException('Concurrent payout record incorrect');
    if ((int) $db->value('SELECT COUNT(*) FROM commission_payouts WHERE partner_id = ?', [$payoutPartner]) !== 1) throw new RuntimeException('Duplicate payout persisted');
    if ((int) $db->value('SELECT COUNT(*) FROM payments WHERE reference_type = ? AND reference_id = ? AND status = ?', ['commission_payout', $payout['id'], 'posted']) !== 1) throw new RuntimeException('Concurrent payout payment missing');
    $journal = $db->one('SELECT SUM(debit) debit, SUM(credit) credit FROM journal_lines WHERE journal_entry_id = ?', [$payout['journal_entry_id']]);
    if ((int) $journal['debit'] !== 6000 || (int) $journal['credit'] !== 6000) throw new RuntimeException('Concurrent payout journal incorrect');
    echo "PASS: concurrent payouts leave one payment and correct commission balance\n";
} finally {
    foreach ($workers as $worker) if (is_resource($worker['proc'])) { proc_terminate($worker['proc']); proc_close($worker['proc']); }
}

// Cancellation in an already-open snapshot must see receipts and credit notes
// committed after that snapshot, before any reversing journal is posted.
foreach (['cancel-receipt', 'cancel-credit'] as $cancelMode) {
    $cancelInvoice = $invoices->createDraft(['party_id' => $party, 'channel' => 'direct', 'partner_id' => null, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Stale cancellation ' . $cancelMode, 'quantity' => '1', 'unit_price' => 100000]]);
    $invoices->issue($cancelInvoice, 1);
    $cancelReceipt = $cancelMode === 'cancel-receipt' ? $payments->createReceipt(['party_id' => $party, 'amount' => 40000, 'method' => 'cash', 'payment_date' => '2026-01-01 12:00:00'], [$cancelInvoice => 40000]) : 0;
    $proc = proc_open([PHP_BINARY, __FILE__, $cancelMode, (string) $cancelReceipt, (string) $cancelInvoice], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) throw new RuntimeException('Could not start cancellation worker');
    stream_set_timeout($pipes[1], 30);
    try {
        if (trim((string) fgets($pipes[1])) !== 'READY') throw new RuntimeException('Cancellation snapshot not ready');
        if ($cancelMode === 'cancel-receipt') $payments->post($cancelReceipt);
        else $invoices->creditNote($cancelInvoice, 40000, 'Disposable stale cancellation credit');
        fwrite($pipes[0], "GO\n"); fclose($pipes[0]);
        $out = trim((string) stream_get_contents($pipes[1])); $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($proc); $proc = null;
        if ($exit !== 0 || $out !== 'REJECTED') throw new RuntimeException("Stale $cancelMode did not reject: $out $err");
        $cancelAmounts = $invoices->amounts($cancelInvoice);
        if ($db->value('SELECT status FROM invoices WHERE id = ?', [$cancelInvoice]) !== 'partial' || $cancelAmounts['due'] !== 60000 || $cancelAmounts['allocated'] !== ($cancelMode === 'cancel-receipt' ? 40000 : 0) || $cancelAmounts['credited'] !== ($cancelMode === 'cancel-credit' ? 40000 : 0)) throw new RuntimeException("Incorrect balances after $cancelMode");
        if ((int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE event_key = ?', ['invoice:' . $cancelInvoice . ':cancel']) !== 0) throw new RuntimeException('Stale cancellation posted a reversal');
        echo "PASS: $cancelMode stale snapshot rejected without reversal\n";
    } finally {
        if (is_resource($proc)) { proc_terminate($proc); proc_close($proc); }
    }
}

// Receipt posting and cancellation compete for the same invoice. Exactly one
// operation may commit; deadlock victims must leave no partial ledger entry.
$raceCancelInvoice = $invoices->createDraft(['party_id' => $party, 'channel' => 'direct', 'partner_id' => null, 'issue_date' => '2026-01-01', 'due_date' => null], [['title' => 'Receipt versus cancellation', 'quantity' => '1', 'unit_price' => 100000]]);
$invoices->issue($raceCancelInvoice, 1);
$raceCancelPayment = $payments->createReceipt(['party_id' => $party, 'amount' => 40000, 'method' => 'cash', 'payment_date' => '2026-01-01 12:00:00'], [$raceCancelInvoice => 40000]);
$workers = [];
try {
    foreach (['race', 'race-cancel'] as $mode) {
        $proc = proc_open([PHP_BINARY, __FILE__, $mode, (string) $raceCancelPayment, (string) $raceCancelInvoice], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) throw new RuntimeException('Could not start receipt-cancellation worker');
        stream_set_timeout($pipes[1], 30);
        $workers[] = ['proc' => $proc, 'pipes' => $pipes];
    }
    foreach ($workers as $worker) if (trim((string) fgets($worker['pipes'][1])) !== 'READY') throw new RuntimeException('Receipt-cancellation worker not ready');
    foreach ($workers as $worker) { fwrite($worker['pipes'][0], "GO\n"); fclose($worker['pipes'][0]); }
    $outcomes = [];
    foreach ($workers as &$worker) {
        $out = trim((string) stream_get_contents($worker['pipes'][1])); $err = stream_get_contents($worker['pipes'][2]);
        fclose($worker['pipes'][1]); fclose($worker['pipes'][2]);
        $exit = proc_close($worker['proc']); $worker['proc'] = null;
        if ($exit !== 0 || !in_array($out, ['POSTED', 'REJECTED', 'DEADLOCK'], true)) throw new RuntimeException("Unexpected receipt-cancellation result: $out $err");
        $outcomes[] = $out;
    }
    unset($worker);
    if (count(array_filter($outcomes, fn($result) => $result === 'POSTED')) !== 1) throw new RuntimeException('Receipt-cancellation race must commit exactly one operation');
    $cancelled = $outcomes[1] === 'POSTED';
    $invoiceState = $db->value('SELECT status FROM invoices WHERE id = ?', [$raceCancelInvoice]);
    $paymentState = $db->value('SELECT status FROM payments WHERE id = ?', [$raceCancelPayment]);
    $cancelJournals = (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE event_key = ?', ['invoice:' . $raceCancelInvoice . ':cancel']);
    $paymentJournals = (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE event_key = ?', ['payment:' . $raceCancelPayment . ':post']);
    $balance = $invoices->amounts($raceCancelInvoice);
    if ($cancelled ? ($invoiceState !== 'cancelled' || $paymentState !== 'draft' || $cancelJournals !== 1 || $paymentJournals !== 0 || $balance['allocated'] !== 0) : ($invoiceState !== 'partial' || $paymentState !== 'posted' || $cancelJournals !== 0 || $paymentJournals !== 1 || $balance['allocated'] !== 40000 || $balance['due'] !== 60000)) throw new RuntimeException('Receipt-cancellation race left inconsistent state');
    echo "PASS: concurrent receipt versus cancellation has one consistent winner\n";
} finally {
    foreach ($workers as $worker) if (is_resource($worker['proc'])) { proc_terminate($worker['proc']); proc_close($worker['proc']); }
}
