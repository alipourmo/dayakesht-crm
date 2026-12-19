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
    $invoices->issue($id, 1);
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

    // Large synthetic values remain exact, and a pre-existing draft mismatch is never silently issued.
    $preciseData = ['party_id' => $party, 'channel' => 'direct', 'partner_id' => null, 'issue_date' => '2026-01-02', 'due_date' => null];
    $preciseItems = [['title' => 'precision fixture', 'quantity' => '0.1234', 'unit_price' => 9007199254740993, 'cost_price' => 10000]];
    $preciseId = $invoices->createDraft($preciseData, $preciseItems);
    $check((int) $db->value('SELECT grand_total FROM invoices WHERE id = ?', [$preciseId]) === 1111488388035039, 'large fractional draft calculated exactly');
    $db->update('invoices', ['subtotal' => 1111488388035038, 'grand_total' => 1111488388035038], 'id = ?', [$preciseId]);
    $rejected = false;
    try { $invoices->issue($preciseId, 1); } catch (RuntimeException $e) { $rejected = true; }
    $check($rejected && $db->value('SELECT status FROM invoices WHERE id = ?', [$preciseId]) === 'draft' && (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE source_type = ? AND source_id = ?', ['invoice', $preciseId]) === 0, 'legacy draft discrepancy blocks posting without ledger changes');
    $invoices->updateDraft($preciseId, $preciseData, $preciseItems, 1);
    $staleItems = [['title' => 'stale edit', 'quantity' => '1', 'unit_price' => 10000]];
    $rejected = false;
    try { $invoices->updateDraft($preciseId, $preciseData, $staleItems, 1); } catch (RuntimeException $e) { $rejected = true; }
    $check($rejected && (int) $db->value('SELECT version FROM invoices WHERE id = ?', [$preciseId]) === 2 && (int) $db->value('SELECT grand_total FROM invoices WHERE id = ?', [$preciseId]) === 1111488388035039 && $db->value('SELECT title FROM invoice_items WHERE invoice_id = ?', [$preciseId]) === 'precision fixture', 'stale draft update rejected without replacing invoice lines');
    $rejected = false;
    try { $invoices->issue($preciseId, 1); } catch (RuntimeException $e) { $rejected = true; }
    $check($rejected && $db->value('SELECT status FROM invoices WHERE id = ?', [$preciseId]) === 'draft' && (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE source_type = ? AND source_id = ?', ['invoice', $preciseId]) === 0 && $db->value('SELECT title FROM invoice_items WHERE invoice_id = ?', [$preciseId]) === 'precision fixture', 'stale issue rejected without ledger or line changes');
    $invoices->issue($preciseId, 2);
    $check($ledger->partyBalance($party, '1201') === 1111488388035039, 'reviewed precision invoice posts exact receivable');
    $precisePayment = $payments->createReceipt(['party_id' => $party, 'amount' => 40000, 'method' => 'cash', 'payment_date' => '2026-01-02 12:00:00', 'tracking_number' => 'precision-' . bin2hex(random_bytes(8))], [$preciseId => 40000]);
    $payments->post($precisePayment);
    $check($invoices->amounts($preciseId)['due'] === 1111488387995039, 'receipt allocation preserves precise invoice balance');
    $payments->void($precisePayment, 'precision fixture reversal');
    $invoices->cancel($preciseId, 'precision fixture cancellation');
    $check($ledger->partyBalance($party, '1201') === 0, 'precision invoice and receipt reverse without remainder');

    // A mismatch in individual lines matters for commission even if the grand total matches.
    $lineItems = [['title' => 'line A', 'quantity' => '1', 'unit_price' => 10000], ['title' => 'line B', 'quantity' => '1', 'unit_price' => 10000]];
    $lineId = $invoices->createDraft($preciseData, $lineItems);
    $storedLines = $db->select('SELECT id FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order, id', [$lineId]);
    $db->update('invoice_items', ['line_total' => 9999], 'id = ?', [$storedLines[0]['id']]);
    $db->update('invoice_items', ['line_total' => 10001], 'id = ?', [$storedLines[1]['id']]);
    $rejected = false;
    try { $invoices->issue($lineId, 1); } catch (RuntimeException $e) { $rejected = true; }
    $check($rejected && $db->value('SELECT status FROM invoices WHERE id = ?', [$lineId]) === 'draft' && (int) $db->value('SELECT COUNT(*) FROM journal_entries WHERE source_type = ? AND source_id = ?', ['invoice', $lineId]) === 0, 'line-level drift blocks posting even when grand total matches');
    $invoices->updateDraft($lineId, $preciseData, $lineItems, 1);
    $invoices->issue($lineId, 2);
    $invoices->cancel($lineId, 'line drift fixture cancellation');
    $check($ledger->partyBalance($party, '1201') === 0, 'reviewed line drift invoice reverses cleanly');

    // Collection-based commission: a cheque does not count until it clears.
    $partner = $db->insert('parties', ['name' => 'Isolated partner test', 'created_at' => now()]);
    $db->insert('party_roles', ['party_id' => $partner, 'role_code' => 'sales_partner', 'created_at' => now()]);
    $db->insert('commission_rules', [
        'name' => 'CI 10 percent', 'partner_id' => $partner, 'channel' => 'partner',
        'calculation_type' => 'percent_sales', 'rate' => '10.0000', 'starts_on' => '2025-01-01', 'created_at' => now(),
    ]);
    $partnerInvoice = $invoices->createDraft([
        'party_id' => $party, 'channel' => 'partner', 'partner_id' => $partner,
        'issue_date' => '2026-01-03', 'due_date' => null,
    ], [['title' => 'test service', 'quantity' => 1, 'unit_price' => 100000, 'cost_price' => 0]]);
    $invoices->issue($partnerInvoice, 1);
    $commission = fn() => $db->one('SELECT accrued_amount, eligible_amount FROM commission_calculations WHERE invoice_id = ?', [$partnerInvoice]);
    $calc = $commission();
    $check($calc !== null && (int) $calc['accrued_amount'] === 10000 && (int) $calc['eligible_amount'] === 0, 'commission accrued but not eligible at issue');
    $chequePayment = $payments->createReceipt([
        'party_id' => $party, 'amount' => 40000, 'method' => 'cheque', 'payment_date' => '2026-01-04 12:00:00',
    ], [$partnerInvoice => 40000]);
    $payments->post($chequePayment, ['number' => 'CI-CHEQUE-' . bin2hex(random_bytes(4))]);
    $check((int) $commission()['eligible_amount'] === 0, 'registered cheque is not collected commission');
    $checkId = (int) $db->value('SELECT id FROM checks WHERE payment_id = ?', [$chequePayment]);
    $check($checkId > 0, 'cheque created for receipt');
    $cheques = new \Dayakesht\Services\CheckService();
    $cheques->transition($checkId, 'cleared', ['event_date' => '2026-01-05 12:00:00']);
    $check((int) $commission()['eligible_amount'] === 4000, 'cleared cheque makes proportional commission eligible');
    $cheques->transition($checkId, 'bounced', ['event_date' => '2026-01-06 12:00:00']);
    $check((int) $commission()['eligible_amount'] === 0, 'bounced cheque reverses commission eligibility');
    $check($invoices->amounts($partnerInvoice)['due'] === 100000, 'bounced cheque restores receivable');
    $check($ledger->partyBalance($party, '1201') === 100000, 'bounced cheque reverses related journal');
    $invoices->cancel($partnerInvoice, 'isolated test cancellation');
    $check($db->value('SELECT status FROM commission_calculations WHERE invoice_id = ?', [$partnerInvoice]) === 'reversed', 'invoice cancellation reverses commission');
    $check($ledger->partyBalance($party, '1201') === 0, 'partner invoice cancellation reverses receivable');

    // Percent accrual must retain the last rial even above the float exact-integer range.
    $percentPartner = $db->insert('parties', ['name' => 'Percent precision partner', 'created_at' => now()]);
    $db->insert('party_roles', ['party_id' => $percentPartner, 'role_code' => 'sales_partner', 'created_at' => now()]);
    $percentRule = $db->insert('commission_rules', ['name' => 'Exact percent', 'partner_id' => $percentPartner, 'channel' => 'partner', 'calculation_type' => 'percent_sales', 'rate' => '100.0000', 'starts_on' => '2025-01-01', 'created_at' => now()]);
    $percentParty = $db->insert('parties', ['name' => 'Percent precision customer', 'created_at' => now()]);
    $percentData = ['party_id' => $percentParty, 'channel' => 'partner', 'partner_id' => $percentPartner, 'issue_date' => '2026-01-07', 'due_date' => null];
    $percentInvoice = $invoices->createDraft($percentData, [['title' => 'percent sales', 'quantity' => '1', 'unit_price' => 9007199254740993, 'cost_price' => 1]]);
    $invoices->issue($percentInvoice, 1);
    $percentCalc = $db->one('SELECT accrued_amount, journal_entry_id, formula_snapshot FROM commission_calculations WHERE invoice_id = ?', [$percentInvoice]);
    $check((int) $percentCalc['accrued_amount'] === 9007199254740993, 'large sales percentage accrual exact');
    $check((int) $db->value('SELECT SUM(debit) FROM journal_lines WHERE journal_entry_id = ?', [$percentCalc['journal_entry_id']]) === 9007199254740993, 'percent accrual ledger exact');
    $snapshot = json_decode($percentCalc['formula_snapshot'], true, 512, JSON_THROW_ON_ERROR);
    $check($snapshot['rate'] === '100.0000', 'exact rate is retained in commission snapshot');
    $invoices->cancel($percentInvoice, 'percent sales reversal');
    $db->update('commission_rules', ['calculation_type' => 'percent_profit'], 'id = ?', [$percentRule]);
    $profitInvoice = $invoices->createDraft($percentData, [['title' => 'percent profit', 'quantity' => '1', 'unit_price' => 9007199254740993, 'cost_price' => 1]]);
    $invoices->issue($profitInvoice, 1);
    $check((int) $db->value('SELECT accrued_amount FROM commission_calculations WHERE invoice_id = ?', [$profitInvoice]) === 9007199254740992, 'large profit percentage accrual exact');
    $invoices->cancel($profitInvoice, 'percent profit reversal');
    $db->update('commission_rules', ['calculation_type' => 'fixed_unit', 'fixed_amount' => 9007199254740993], 'id = ?', [$percentRule]);
    $fixedInvoice = $invoices->createDraft($percentData, [['title' => 'fixed commission', 'quantity' => '1', 'unit_price' => 10, 'cost_price' => 0]]);
    $invoices->issue($fixedInvoice, 1);
    $check((int) $db->value('SELECT accrued_amount FROM commission_calculations WHERE invoice_id = ?', [$fixedInvoice]) === 9007199254740993, 'large fixed-unit commission exact');
    $invoices->cancel($fixedInvoice, 'fixed reversal');
    $db->update('commission_rules', ['calculation_type' => 'hybrid', 'rate' => '50.0000', 'fixed_amount' => 1], 'id = ?', [$percentRule]);
    $hybridInvoice = $invoices->createDraft($percentData, [['title' => 'hybrid half terms', 'quantity' => '0.5', 'unit_price' => 2, 'cost_price' => 0]]);
    $invoices->issue($hybridInvoice, 1);
    $hybridCalc = $db->one('SELECT accrued_amount, formula_snapshot FROM commission_calculations WHERE invoice_id = ?', [$hybridInvoice]);
    $hybridSnapshot = json_decode($hybridCalc['formula_snapshot'], true, 512, JSON_THROW_ON_ERROR);
    $check((int) $hybridCalc['accrued_amount'] === 1 && $hybridSnapshot['quantity'] === '0.5000', 'hybrid terms are summed before rounding with exact quantity');
    $invoices->cancel($hybridInvoice, 'hybrid reversal');
    $check($ledger->partyBalance($percentParty, '1201') === 0, 'commission formula fixtures reverse');

    // Commission cost historically rounds the sum once, unlike invoice cost per line.
    $costParty = $db->insert('parties', ['name' => 'Commission cost customer', 'created_at' => now()]);
    $costData = ['party_id' => $costParty, 'channel' => 'partner', 'partner_id' => $partner, 'issue_date' => '2026-01-07', 'due_date' => null];
    $costInvoice = $invoices->createDraft($costData, [
        ['title' => 'half cost one', 'quantity' => '0.5', 'unit_price' => 1000, 'cost_price' => 1],
        ['title' => 'half cost two', 'quantity' => '0.5', 'unit_price' => 1000, 'cost_price' => 1],
    ]);
    $invoices->issue($costInvoice, 1);
    $costCalc = $db->one('SELECT gross_profit, formula_snapshot FROM commission_calculations WHERE invoice_id = ?', [$costInvoice]);
    $costSnapshot = json_decode($costCalc['formula_snapshot'], true, 512, JSON_THROW_ON_ERROR);
    $check((int) $costSnapshot['cost_basis'] === 1 && (int) $costCalc['gross_profit'] === 999, 'commission costs sum before one rounding');
    $check((int) $db->value('SELECT cost_total FROM invoices WHERE id = ?', [$costInvoice]) === 2, 'invoice cost keeps distinct per-line rounding');
    $invoices->cancel($costInvoice, 'cost test reversal');
    $bigCostInvoice = $invoices->createDraft($costData, [['title' => 'large cost', 'quantity' => '0.1234', 'unit_price' => 9007199254740993, 'cost_price' => 9007199254740993]]);
    $invoices->issue($bigCostInvoice, 1);
    $bigCostCalc = $db->one('SELECT gross_profit, formula_snapshot FROM commission_calculations WHERE invoice_id = ?', [$bigCostInvoice]);
    $bigCostSnapshot = json_decode($bigCostCalc['formula_snapshot'], true, 512, JSON_THROW_ON_ERROR);
    $check((int) $bigCostSnapshot['cost_basis'] === 1111488388035039 && (int) $bigCostCalc['gross_profit'] === 0, 'large commission cost and profit exact');
    $invoices->cancel($bigCostInvoice, 'large cost reversal');
    $check($ledger->partyBalance($costParty, '1201') === 0, 'commission cost fixtures reverse without receivable remainder');

    // The selected product receives a proportional invoice discount, rounded once.
    $specificPartner = $db->insert('parties', ['name' => 'Discount ratio partner', 'created_at' => now()]);
    $db->insert('party_roles', ['party_id' => $specificPartner, 'role_code' => 'sales_partner', 'created_at' => now()]);
    $unit = $db->insert('units', ['code' => 'ci-ratio-unit', 'name' => 'CI unit']);
    $product = $db->insert('products', ['code' => 'ci-ratio-product', 'name' => 'CI product', 'created_at' => now()]);
    $variant = $db->insert('product_variants', ['product_id' => $product, 'unit_id' => $unit, 'sku' => 'ci-ratio-sku', 'title' => 'CI variant', 'created_at' => now()]);
    $consumerList = $db->value("SELECT id FROM price_lists WHERE code = 'consumer'");
    if (!$consumerList) $consumerList = $db->insert('price_lists', ['code' => 'consumer', 'name' => 'Consumer']);
    $db->insert('product_prices', ['variant_id' => $variant, 'price_list_id' => $consumerList, 'price' => 12345, 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31', 'created_at' => now()]);
    $db->insert('product_prices', ['variant_id' => $variant, 'price_list_id' => $consumerList, 'price' => 54321, 'starts_on' => '2026-01-01', 'created_at' => now()]);
    $historical = $invoices->createDraft(['party_id' => $party, 'channel' => 'direct', 'issue_date' => '2025-06-01'], [['variant_id' => $variant, 'quantity' => '1', 'unit_price' => '']]);
    $manual = $invoices->createDraft(['party_id' => $party, 'channel' => 'direct', 'issue_date' => '2025-06-01'], [['variant_id' => $variant, 'quantity' => '1', 'unit_price' => 77777]]);
    $check((int) $db->value('SELECT unit_price FROM invoice_items WHERE invoice_id = ?', [$historical]) === 12345 && (int) $db->value('SELECT unit_price FROM invoice_items WHERE invoice_id = ?', [$manual]) === 77777, 'blank product price uses invoice date while manual price remains unchanged');
    $db->insert('commission_rules', ['name' => 'CI product ratio', 'partner_id' => $specificPartner, 'product_id' => $product, 'channel' => 'partner', 'calculation_type' => 'percent_sales', 'rate' => '10.0000', 'starts_on' => '2025-01-01', 'created_at' => now()]);
    $ratioParty = $db->insert('parties', ['name' => 'Discount ratio customer', 'created_at' => now()]);
    $discountInvoice = $invoices->createDraft(['party_id' => $ratioParty, 'channel' => 'partner', 'partner_id' => $specificPartner, 'issue_date' => '2026-01-07', 'due_date' => null, 'discount_total' => 7514428530583057], [
        ['variant_id' => $variant, 'quantity' => '1', 'unit_price' => 3309307848026601],
        ['title' => 'unmatched item', 'quantity' => '1', 'unit_price' => 5697891406714392],
    ]);
    $invoices->issue($discountInvoice, 1);
    $discountCalc = $db->one('SELECT basis_amount FROM commission_calculations WHERE invoice_id = ?', [$discountInvoice]);
    $check($discountCalc !== null && (int) $discountCalc['basis_amount'] === 548454378885866, 'selected product discount allocation uses exact half-up ratio');
    $invoices->cancel($discountInvoice, 'discount ratio reversal');
    $check($ledger->partyBalance($ratioParty, '1201') === 0 && $db->value('SELECT status FROM commission_calculations WHERE invoice_id = ?', [$discountInvoice]) === 'reversed', 'discount ratio invoice and commission reverse');

    // Large collection and credit ratios: expected values use integer rational arithmetic.
    // Accrual itself still uses the existing floating-point formula and remains a release gate.
    $largeParty = $db->insert('parties', ['name' => 'Large ratio finance test', 'created_at' => now()]);
    $largePartnerInvoice = $invoices->createDraft([
        'party_id' => $largeParty, 'channel' => 'partner', 'partner_id' => $partner,
        'issue_date' => '2026-01-07', 'due_date' => null,
    ], [['title' => 'large ratio fixture', 'quantity' => '1', 'unit_price' => 9007199254740993, 'cost_price' => 0]]);
    $invoices->issue($largePartnerInvoice, 1);
    $largeCalc = fn() => $db->one('SELECT * FROM commission_calculations WHERE invoice_id = ?', [$largePartnerInvoice]);
    $check((int) $largeCalc()['accrued_amount'] === 900719925474099, 'large test accrual matches expected fixture');
    $largePayment = $payments->createReceipt(['party_id' => $largeParty, 'amount' => 3309307848026601, 'method' => 'cash', 'payment_date' => '2026-01-07 12:00:00'], [$largePartnerInvoice => 3309307848026601]);
    $payments->post($largePayment);
    $check((int) $largeCalc()['eligible_amount'] === 330930784802659, 'large collection eligibility floors exact ratio');
    $payments->void($largePayment, 'large ratio reversal');
    $check((int) $largeCalc()['eligible_amount'] === 0, 'large receipt reversal resets eligibility');
    $invoices->creditNote($largePartnerInvoice, 7514428530583057, 'large ratio correction');
    $check((int) $largeCalc()['adjusted_amount'] === -751442853058305, 'large credit commission adjustment rounds exact ratio');
    $check((int) $db->value('SELECT amount FROM commission_adjustments WHERE calculation_id = ?', [$largeCalc()['id']]) === 751442853058305, 'large credit adjustment records exact amount');

    $creditInvoice = $invoices->createDraft([
        'party_id' => $party, 'channel' => 'direct', 'partner_id' => null,
        'issue_date' => '2026-01-07', 'due_date' => null,
    ], [['title' => 'credit note fixture', 'quantity' => 1, 'unit_price' => 100000]]);
    $invoices->issue($creditInvoice, 1);
    $invoices->creditNote($creditInvoice, 25000, 'isolated credit correction');
    $check($invoices->amounts($creditInvoice)['due'] === 75000, 'credit note reduces amount due');
    $check($ledger->partyBalance($party, '1201') === 75000, 'credit note adjusts receivable ledger');
    $rejected = false;
    try { $invoices->cancel($creditInvoice, 'must use correction'); } catch (RuntimeException $e) { $rejected = true; }
    $check($rejected, 'credited invoice cannot be cancelled directly');

    $paymentData = [
        'party_id' => $party, 'amount' => 12000, 'method' => 'cash',
        'payment_date' => '2026-01-08 12:00:00', 'tracking_number' => 'CI-PAY-' . bin2hex(random_bytes(6)),
    ];
    $outgoing = $payments->createPayment($paymentData);
    $rejected = false;
    try { $payments->createPayment($paymentData); } catch (InvalidArgumentException $e) { $rejected = true; }
    $check($rejected, 'duplicate outgoing payment tracking rejected');
    $payments->post($outgoing);
    $check($db->value('SELECT status FROM payments WHERE id = ?', [$outgoing]) === 'posted', 'outgoing payment posted');
    $payments->void($outgoing, 'isolated payment reversal');
    $check($db->value('SELECT status FROM payments WHERE id = ?', [$outgoing]) === 'void', 'outgoing payment reversed');
    $unbalanced = (int) $db->value('SELECT COUNT(*) FROM (SELECT journal_entry_id FROM journal_lines GROUP BY journal_entry_id HAVING SUM(debit) <> SUM(credit)) AS unbalanced');
    $check($unbalanced === 0, 'all journal entries balanced');
    echo "$checks checks passed; rolling back fixtures.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
