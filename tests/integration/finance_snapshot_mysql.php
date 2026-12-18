<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';
if (getenv('GITHUB_ACTIONS') !== 'true') throw new RuntimeException('Disposable CI only');
$_SESSION = [];
$payments = new \Dayakesht\Services\PaymentService();
$invoices = new \Dayakesht\Services\InvoiceService();

if (($argv[1] ?? '') === 'worker') {
    if (count($argv) !== 4 || !ctype_digit($argv[2]) || !ctype_digit($argv[3])) exit(2);
    if ($db->value('SELECT @@transaction_isolation') !== 'REPEATABLE-READ') throw new RuntimeException('Expected MySQL REPEATABLE READ');
    $db->pdo()->beginTransaction();
    // Force a REPEATABLE READ snapshot before the other connection posts.
    $db->value('SELECT COUNT(*) FROM payments');
    echo "READY\n"; flush();
    if (trim((string) fgets(STDIN)) !== 'GO') throw new RuntimeException('Worker not released');
    try {
        $payments->post((int) $argv[2]);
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
