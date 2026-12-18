<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';

use Dayakesht\Services\InvoiceService;
use Dayakesht\Services\PaymentService;
use Dayakesht\Services\LedgerService;

$checks = 0;
$check = function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException($label);
    $checks++;
    echo "PASS: $label\n";
};
$pdo = $db->pdo();
$pdo->beginTransaction();
try {
    $_SESSION = [];
    $party = $db->insert('parties', ['name' => 'Isolated finance test', 'created_at' => now()]);
    $invoices = new InvoiceService();
    $payments = new PaymentService();
    $ledger = new LedgerService();
    $id = $invoices->createDraft([
        'party_id' => $party, 'channel' => 'direct', 'partner_id' => null,
        'issue_date' => '2026-01-01', 'due_date' => null,
    ], [['title' => 'test service', 'quantity' => 1, 'unit_price' => 100000, 'cost_price' => 0]]);
    $check($invoices->amounts($id)['due'] === 100000, 'draft invoice total');
    $invoices->issue($id);
    $check($db->value('SELECT status FROM invoices WHERE id=?', [$id]) === 'issued', 'invoice issued');
    $check($ledger->partyBalance($party, '1201') === 100000, 'invoice journal affects receivable');
    $payment = $payments->createReceipt([
        'party_id' => $party, 'amount' => 40000, 'method' => 'cash',
        'payment_date' => '2026-01-02 12:00:00', 'tracking_number' => 'ci-' . bin2hex(random_bytes(8)),
    ], [$id => 40000]);
    $payments->post($payment);
    $check($invoices->amounts($id)['due'] === 60000, 'partial receipt allocated');
    $check($db->value('SELECT status FROM invoices WHERE id=?', [$id]) === 'partial', 'partial invoice status');
    $check($ledger->partyBalance($party, '1201') === 60000, 'receipt reduces receivable');
    $rejected = false;
    try { $payments->post($payment); } catch (RuntimeException $e) { $rejected = true; }
    $check($rejected, 'duplicate posting rejected');
    $payments->void($payment, 'isolated test reversal');
    $check($invoices->amounts($id)['due'] === 100000, 'void restores invoice balance');
    $check($ledger->partyBalance($party, '1201') === 100000, 'void reverses receipt journal');
    $invoices->cancel($id, 'isolated test cancellation');
    $check($ledger->partyBalance($party, '1201') === 0, 'invoice cancellation reverses receivable');
    $unbalanced = (int) $db->value('SELECT COUNT(*) FROM (SELECT journal_entry_id FROM journal_lines GROUP BY journal_entry_id HAVING SUM(debit) <> SUM(credit)) AS unbalanced');
    $check($unbalanced === 0, 'all journal entries balanced');
    echo "$checks checks passed; rolling back fixtures.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
