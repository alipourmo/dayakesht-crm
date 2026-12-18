<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use InvalidArgumentException;
use RuntimeException;

final class CommissionService
{
    public function __construct(private LedgerService $ledger = new LedgerService())
    {
    }

    public function calculateForInvoice(int $invoiceId): ?int
    {
        $db = App::db();
        $existing = $db->value('SELECT id FROM commission_calculations WHERE invoice_id = ?', [$invoiceId]);
        if ($existing) {
            return (int) $existing;
        }
        $invoice = $db->one('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
        if (!$invoice || !$invoice['partner_id'] || $invoice['status'] === 'cancelled') {
            return null;
        }
        $items = $db->select('SELECT ii.*, pv.product_id, p.category_id FROM invoice_items ii LEFT JOIN product_variants pv ON pv.id = ii.variant_id LEFT JOIN products p ON p.id = pv.product_id WHERE ii.invoice_id = ?', [$invoiceId]);
        $rule = $this->matchRule($invoice, $items);
        if (!$rule) {
            return null;
        }
        $matching = array_values(array_filter($items, fn($item) => $this->itemMatchesRule($item, $rule)));
        if (!$matching) {
            return null;
        }
        $selectedSales = 0;
        foreach ($matching as $item) {
            $selectedSales = ExactRialMath::addRials($selectedSales, (int) $item['line_total']);
        }
        $invoiceSubtotal = max(1, (int) $invoice['subtotal']);
        $allocatedInvoiceDiscount = ExactRialMath::proportion((int) $invoice['discount_total'], $selectedSales, $invoiceSubtotal, 'half_up');
        $basis = max(0, $selectedSales - $allocatedInvoiceDiscount);
        // Historically the sum, not each line, was rounded once. Preserve that
        // policy while retaining all four quantity decimals through the sum.
        $cost = ExactRialMath::sumQuantityProducts(array_map(fn($item) => [
            'quantity' => (string) $item['quantity'], 'rials' => (int) $item['cost_price'],
        ], $matching), 'half_up');
        $profit = $basis - $cost;
        $quantities = array_map(fn($item) => (string) $item['quantity'], $matching);
        $quantity = ExactRialMath::sumQuantities($quantities);
        if ($basis < (int) $rule['threshold_amount']) {
            return null;
        }
        $rate = ExactRialMath::commissionRate((string) $rule['rate']);
        $fixed = (int) $rule['fixed_amount'];
        $amount = match ($rule['calculation_type']) {
            'percent_sales' => ExactRialMath::percentOfRials($basis, $rate),
            'percent_profit' => ExactRialMath::percentOfRials(max(0, $profit), $rate),
            'fixed_unit' => ExactRialMath::commissionFixedOrHybrid($basis, $rate, $quantities, $fixed, false),
            'hybrid' => ExactRialMath::commissionFixedOrHybrid($basis, $rate, $quantities, $fixed, true),
            default => 0,
        };
        if ($rule['min_amount'] !== null) {
            $amount = max($amount, (int) $rule['min_amount']);
        }
        if ($rule['max_amount'] !== null) {
            $amount = min($amount, (int) $rule['max_amount']);
        }
        if ($amount <= 0) {
            return null;
        }
        $policy = $db->value('SELECT default_commission_policy FROM partner_profiles WHERE party_id = ?', [$invoice['partner_id']]);
        $policy = $policy ?: ($db->value("SELECT setting_value FROM settings WHERE setting_key = 'commission_default_policy'") ?: 'collection');
        $eligible = $policy === 'invoice' ? $amount : 0;
        $snapshot = [
            'rule' => $rule, 'matching_item_ids' => array_column($matching, 'id'),
            'sales_basis' => $basis, 'cost_basis' => $cost, 'profit_basis' => $profit,
            'quantity' => $quantity, 'rate' => $rate, 'fixed_amount' => $fixed,
            'formula' => $rule['calculation_type'], 'calculated_at' => now(),
        ];
        $journalId = $this->ledger->post('commission:' . $invoiceId . ':accrual', $invoice['issue_date'] ?: today(), 'پورسانت فاکتور ' . $invoice['number'], 'commission', $invoiceId, [
            ['account_code' => '5201', 'debit' => $amount, 'credit' => 0, 'description' => 'هزینه پورسانت ' . $invoice['number']],
            ['account_code' => '2104', 'party_id' => $invoice['partner_id'], 'debit' => 0, 'credit' => $amount, 'description' => 'بدهی پورسانت به همکار'],
        ]);
        return $db->insert('commission_calculations', [
            'invoice_id' => $invoiceId, 'partner_id' => $invoice['partner_id'], 'rule_id' => $rule['id'],
            'policy' => $policy, 'basis_amount' => $basis, 'gross_profit' => $profit,
            'accrued_amount' => $amount, 'eligible_amount' => $eligible, 'paid_amount' => 0,
            'adjusted_amount' => 0, 'formula_snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            'status' => $eligible > 0 ? 'eligible' : 'calculated', 'journal_entry_id' => $journalId,
            'created_at' => now(),
        ]);
    }

    public function updateEligibilityForInvoice(int $invoiceId): void
    {
        $db = App::db();
        if (!$db->pdo()->inTransaction()) throw new \LogicException('Commission eligibility update requires a transaction.');
        $calc = $db->one('SELECT * FROM commission_calculations WHERE invoice_id = ? FOR UPDATE', [$invoiceId]);
        if (!$calc || $calc['status'] === 'reversed') {
            return;
        }
        if ($calc['policy'] === 'invoice') {
            $eligible = (int) $calc['accrued_amount'] + (int) $calc['adjusted_amount'];
        } else {
            $invoice = $db->one('SELECT grand_total FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
            $allocated = 0;
            $rows = $db->select('SELECT pa.amount, p.id payment_id, p.method FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id WHERE pa.invoice_id = ? AND p.status = "posted" FOR UPDATE', [$invoiceId]);
            foreach ($rows as $row) {
                $counts = $row['method'] !== 'cheque';
                if (!$counts) {
                    // Locking reads see current cheque states rather than the
                    // snapshot that may predate the latest clearing event.
                    foreach ($db->select('SELECT status FROM checks WHERE payment_id = ? FOR UPDATE', [$row['payment_id']]) as $check) {
                        if ($check['status'] === 'cleared') { $counts = true; break; }
                    }
                }
                if ($counts) $allocated = ExactRialMath::addRials($allocated, (int) $row['amount']);
            }
            $denominator = max(1, (int) $invoice['grand_total']);
            // Preserve the existing capped collection ratio and floor policy,
            // without an intermediate float or an overflowing integer product.
            $collected = min($denominator, max(0, $allocated));
            $eligible = ExactRialMath::proportion((int) $calc['accrued_amount'], $collected, $denominator, 'floor') + (int) $calc['adjusted_amount'];
        }
        $eligible = max(0, $eligible);
        $status = $eligible > (int) $calc['paid_amount'] ? 'eligible' : ($eligible > 0 ? 'paid' : 'calculated');
        $db->update('commission_calculations', ['eligible_amount' => $eligible, 'status' => $status, 'updated_at' => now()], 'id = ?', [$calc['id']]);
    }

    public function adjustForCredit(int $invoiceId, int $creditAmount, string $reason): void
    {
        $db = App::db();
        $calc = $db->one('SELECT * FROM commission_calculations WHERE invoice_id = ? FOR UPDATE', [$invoiceId]);
        if (!$calc || $calc['status'] === 'reversed') {
            return;
        }
        $invoice = $db->one('SELECT grand_total, number FROM invoices WHERE id = ?', [$invoiceId]);
        $amount = min(
            (int) $calc['accrued_amount'] + (int) $calc['adjusted_amount'],
            ExactRialMath::proportion((int) $calc['accrued_amount'], $creditAmount, max(1, (int) $invoice['grand_total']), 'half_up')
        );
        if ($amount <= 0) {
            return;
        }
        $journalId = $this->ledger->post('commission:' . $invoiceId . ':credit:' . $creditAmount . ':' . $calc['adjusted_amount'], today(), 'اصلاح پورسانت فاکتور ' . $invoice['number'], 'commission_adjustment', (int) $calc['id'], [
            ['account_code' => '2104', 'party_id' => $calc['partner_id'], 'debit' => $amount, 'credit' => 0, 'description' => 'کاهش بدهی پورسانت'],
            ['account_code' => '5201', 'debit' => 0, 'credit' => $amount, 'description' => 'کاهش هزینه پورسانت'],
        ]);
        $db->insert('commission_adjustments', [
            'calculation_id' => $calc['id'], 'type' => 'decrease', 'amount' => $amount, 'reason' => $reason,
            'journal_entry_id' => $journalId, 'created_by' => Auth::id(), 'created_at' => now(),
        ]);
        $db->update('commission_calculations', ['adjusted_amount' => (int) $calc['adjusted_amount'] - $amount, 'updated_at' => now()], 'id = ?', [$calc['id']]);
        $this->updateEligibilityForInvoice($invoiceId);
    }

    public function reverseForInvoice(int $invoiceId, string $reason): void
    {
        $db = App::db();
        $calc = $db->one('SELECT * FROM commission_calculations WHERE invoice_id = ? FOR UPDATE', [$invoiceId]);
        if (!$calc || $calc['status'] === 'reversed') {
            return;
        }
        if ($calc['journal_entry_id']) {
            $this->ledger->reverse((int) $calc['journal_entry_id'], 'commission:' . $invoiceId . ':reverse', 'برگشت پورسانت — ' . $reason);
        }
        $db->update('commission_calculations', ['status' => 'reversed', 'eligible_amount' => 0, 'updated_at' => now()], 'id = ?', [$calc['id']]);
    }

    public function availableForPartner(int $partnerId): int
    {
        return (int) App::db()->value("SELECT COALESCE(SUM(eligible_amount - paid_amount),0) FROM commission_calculations WHERE partner_id = ? AND status IN ('eligible','approved','paid')", [$partnerId]);
    }

    public function payout(int $partnerId, int $amount, array $paymentData): int
    {
        $db = App::db();
        return $db->transaction(function () use ($db, $partnerId, $amount, $paymentData) {
            if ($amount <= 0) {
                throw new InvalidArgumentException('مبلغ پرداخت پورسانت باید بیشتر از صفر باشد.');
            }
            $calculations = $db->select("SELECT * FROM commission_calculations WHERE partner_id = ? AND status IN ('eligible','approved','paid') AND eligible_amount > paid_amount ORDER BY created_at, id FOR UPDATE", [$partnerId]);
            $available = array_sum(array_map(fn($row) => (int) $row['eligible_amount'] - (int) $row['paid_amount'], $calculations));
            if ($amount > $available) {
                throw new InvalidArgumentException('مبلغ پرداخت از پورسانت واجد شرایط بیشتر است.');
            }
            $remaining = $amount;
            $payoutId = $db->insert('commission_payouts', [
                'number' => (new SequenceService())->next('payout'), 'partner_id' => $partnerId,
                'amount' => $amount, 'status' => 'draft', 'notes' => $paymentData['notes'] ?? null,
                'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            foreach ($calculations as $calc) {
                if ($remaining <= 0) break;
                $payable = min($remaining, (int) $calc['eligible_amount'] - (int) $calc['paid_amount']);
                if ($payable <= 0) continue;
                $db->insert('commission_payout_items', ['payout_id' => $payoutId, 'calculation_id' => $calc['id'], 'amount' => $payable]);
                $db->update('commission_calculations', ['paid_amount' => (int) $calc['paid_amount'] + $payable, 'status' => ((int) $calc['paid_amount'] + $payable >= (int) $calc['eligible_amount']) ? 'paid' : 'approved', 'updated_at' => now()], 'id = ?', [$calc['id']]);
                $remaining -= $payable;
            }
            $treasury = $paymentData['method'] === 'cash' ? '1101' : '1102';
            $paymentId = $db->insert('payments', [
                'number' => (new SequenceService())->next('payment'), 'type' => 'payment', 'party_id' => $partnerId,
                'amount' => $amount, 'method' => $paymentData['method'], 'treasury_account_id' => $this->ledger->accountId($treasury),
                'payment_date' => $paymentData['payment_date'], 'tracking_number' => $paymentData['tracking_number'] ?? null,
                'reference_type' => 'commission_payout', 'reference_id' => $payoutId, 'status' => 'posted',
                'notes' => $paymentData['notes'] ?? null, 'posted_at' => now(), 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            $journalId = $this->ledger->post('commission-payout:' . $payoutId, substr($paymentData['payment_date'], 0, 10), 'پرداخت پورسانت همکار', 'commission_payout', $payoutId, [
                ['account_code' => '2104', 'party_id' => $partnerId, 'debit' => $amount, 'credit' => 0, 'description' => 'تسویه پورسانت'],
                ['account_id' => $this->ledger->accountId($treasury), 'debit' => 0, 'credit' => $amount, 'description' => 'پرداخت از صندوق/بانک'],
            ]);
            $db->update('payments', ['journal_entry_id' => $journalId], 'id = ?', [$paymentId]);
            $db->update('commission_payouts', ['payment_id' => $paymentId, 'journal_entry_id' => $journalId, 'status' => 'posted', 'posted_at' => now()], 'id = ?', [$payoutId]);
            return $payoutId;
        });
    }

    private function matchRule(array $invoice, array $items): ?array
    {
        $rules = App::db()->select(
            "SELECT * FROM commission_rules WHERE is_active = 1 AND starts_on <= ? AND (ends_on IS NULL OR ends_on >= ?)
             AND (partner_id IS NULL OR partner_id = ?) AND (channel IS NULL OR channel = ?)
             ORDER BY priority DESC, (partner_id IS NOT NULL) DESC, (product_id IS NOT NULL) DESC, (category_id IS NOT NULL) DESC, id DESC",
            [$invoice['issue_date'], $invoice['issue_date'], $invoice['partner_id'], $invoice['channel']]
        );
        foreach ($rules as $rule) {
            foreach ($items as $item) {
                if ($this->itemMatchesRule($item, $rule)) {
                    return $rule;
                }
            }
        }
        return null;
    }

    private function itemMatchesRule(array $item, array $rule): bool
    {
        if ($rule['product_id'] && (int) $item['product_id'] !== (int) $rule['product_id']) {
            return false;
        }
        if ($rule['category_id'] && (int) $item['category_id'] !== (int) $rule['category_id']) {
            return false;
        }
        return true;
    }
}
