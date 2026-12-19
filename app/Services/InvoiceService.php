<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use InvalidArgumentException;
use RuntimeException;

final class InvoiceService
{
    public function __construct(private LedgerService $ledger = new LedgerService(), private CommissionService $commission = new CommissionService())
    {
    }

    public function calculate(array $items, int $invoiceDiscount = 0, int $shipping = 0, int $other = 0): array
    {
        $subtotal = 0;
        $costTotal = 0;
        foreach ($items as &$item) {
            $quantity = en_number((string) ($item['quantity'] ?? ''));
            if ($quantity === '' || !preg_match('/[1-9]/', $quantity)) {
                throw new InvalidArgumentException('تعداد اقلام فاکتور باید بیشتر از صفر باشد.');
            }
            $unitPrice = (int) $item['unit_price'];
            $costPrice = (int) ($item['cost_price'] ?? 0);
            if ($unitPrice < 0 || $costPrice < 0) throw new InvalidArgumentException('مبلغ ردیف نمی‌تواند منفی باشد.');
            // Quantities remain decimal strings, matching DECIMAL(18,4); the
            // legacy positive-value rounding rule was PHP's half-up per line.
            $gross = ExactRialMath::quantityTimesRials($quantity, $unitPrice, 'half_up');
            $discount = (int) ($item['discount'] ?? 0);
            if ($discount < 0 || $discount > $gross) {
                throw new InvalidArgumentException('تخفیف ردیف فاکتور نامعتبر است.');
            }
            $item['quantity'] = $quantity;
            $item['line_total'] = $gross - $discount;
            $subtotal = ExactRialMath::addRials($subtotal, $item['line_total']);
            $costTotal = ExactRialMath::addRials($costTotal, ExactRialMath::quantityTimesRials($quantity, $costPrice, 'half_up'));
        }
        unset($item);
        if ($invoiceDiscount < 0 || $invoiceDiscount > $subtotal) {
            throw new InvalidArgumentException('تخفیف فاکتور نامعتبر است.');
        }
        if ($shipping < 0 || $other < 0) {
            throw new InvalidArgumentException('هزینه فاکتور نمی‌تواند منفی باشد.');
        }
        $grand = ExactRialMath::addRials(ExactRialMath::addRials($subtotal - $invoiceDiscount, $shipping), $other);
        if ($grand <= 0) {
            throw new InvalidArgumentException('مبلغ نهایی فاکتور باید بیشتر از صفر باشد.');
        }
        return compact('items', 'subtotal', 'costTotal', 'grand') + ['discount' => $invoiceDiscount, 'shipping' => $shipping, 'other' => $other];
    }

    public function createDraft(array $data, array $items): int
    {
        $db = App::db();
        return $db->transaction(function () use ($db, $data, $items) {
            $this->assertParty($data['party_id'], $data['partner_id'] ?? null);
            $prepared = $this->prepareItems($items, (int) $data['party_id'], $data['issue_date'] ?? today());
            $calc = $this->calculate($prepared, (int) ($data['discount_total'] ?? 0), (int) ($data['shipping_cost'] ?? 0), (int) ($data['other_cost'] ?? 0));
            $invoiceId = $db->insert('invoices', [
                'number' => null, 'party_id' => $data['party_id'], 'channel' => $data['channel'],
                'partner_id' => $data['partner_id'] ?: null, 'status' => 'draft',
                'issue_date' => $data['issue_date'] ?: null, 'due_date' => $data['due_date'] ?: null,
                'subtotal' => $calc['subtotal'], 'discount_total' => $calc['discount'],
                'shipping_cost' => $calc['shipping'], 'other_cost' => $calc['other'],
                'grand_total' => $calc['grand'], 'cost_total' => $calc['costTotal'],
                'notes' => $data['notes'] ?? null, 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            $this->replaceItems($invoiceId, $calc['items']);
            $this->history($invoiceId, null, 'draft', 'ایجاد پیش‌نویس');
            return $invoiceId;
        });
    }

    public function updateDraft(int $invoiceId, array $data, array $items, int $expectedVersion): void
    {
        $db = App::db();
        $db->transaction(function () use ($db, $invoiceId, $data, $items, $expectedVersion) {
            $invoice = $db->one('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
            if (!$invoice || $invoice['status'] !== 'draft') {
                throw new RuntimeException('فقط پیش‌نویس فاکتور قابل ویرایش است.');
            }
            if ($expectedVersion < 1 || (int) $invoice['version'] !== $expectedVersion) {
                throw new RuntimeException('پیش‌نویس در نشست دیگری تغییر کرده است؛ ابتدا آخرین نسخه را بازبینی کنید.');
            }
            $this->assertParty($data['party_id'], $data['partner_id'] ?? null);
            $prepared = $this->prepareItems($items, (int) $data['party_id'], $data['issue_date'] ?? today());
            $calc = $this->calculate($prepared, (int) ($data['discount_total'] ?? 0), (int) ($data['shipping_cost'] ?? 0), (int) ($data['other_cost'] ?? 0));
            $db->update('invoices', [
                'party_id' => $data['party_id'], 'channel' => $data['channel'], 'partner_id' => $data['partner_id'] ?: null,
                'issue_date' => $data['issue_date'] ?: null, 'due_date' => $data['due_date'] ?: null,
                'subtotal' => $calc['subtotal'], 'discount_total' => $calc['discount'], 'shipping_cost' => $calc['shipping'],
                'other_cost' => $calc['other'], 'grand_total' => $calc['grand'], 'cost_total' => $calc['costTotal'],
                'notes' => $data['notes'] ?? null, 'updated_at' => now(), 'version' => $invoice['version'] + 1,
            ], 'id = ?', [$invoiceId]);
            $db->execute('DELETE FROM invoice_items WHERE invoice_id = ?', [$invoiceId]);
            $this->replaceItems($invoiceId, $calc['items']);
            $this->history($invoiceId, 'draft', 'draft', 'ویرایش پیش‌نویس');
        });
    }

    public function issue(int $invoiceId, int $expectedVersion): void
    {
        $db = App::db();
        $db->transaction(function () use ($db, $invoiceId, $expectedVersion) {
            $invoice = $db->one('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
            if (!$invoice || $invoice['status'] !== 'draft') {
                throw new RuntimeException('فقط پیش‌نویس قابل صدور است.');
            }
            if ($expectedVersion < 1 || (int) $invoice['version'] !== $expectedVersion) {
                throw new RuntimeException('پیش‌نویس پس از نمایش تغییر کرده است؛ آخرین نسخه را پیش از صدور بازبینی کنید.');
            }
            $items = $db->select('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY sort_order, id', [$invoiceId]);
            if (!$items) {
                throw new RuntimeException('فاکتور بدون قلم کالا قابل صدور نیست.');
            }
            $issueDate = $invoice['issue_date'] ?: today();
            foreach ($items as &$item) {
                if ($item['variant_id']) {
                    $item['cost_price'] = $this->effectiveCost((int) $item['variant_id'], $issueDate);
                }
            }
            unset($item);
            $calc = $this->calculate($items, (int) $invoice['discount_total'], (int) $invoice['shipping_cost'], (int) $invoice['other_cost']);
            // Old drafts may have been calculated with floating-point rounding or
            // a quantity later rounded by the database. Never silently issue a
            // different sales amount; require an explicit review and resave.
            $draftChanged = $calc['subtotal'] !== (int) $invoice['subtotal'] || $calc['grand'] !== (int) $invoice['grand_total'];
            foreach ($items as $index => $storedItem) {
                if ($calc['items'][$index]['line_total'] !== (int) $storedItem['line_total']) $draftChanged = true;
            }
            if ($draftChanged) {
                throw new RuntimeException('جمع پیش‌نویس با محاسبه دقیق متفاوت است؛ پیش‌نویس را بازبینی و دوباره ذخیره کنید.');
            }
            $db->execute('DELETE FROM invoice_items WHERE invoice_id = ?', [$invoiceId]);
            $this->replaceItems($invoiceId, $calc['items']);
            $number = (new SequenceService())->next('invoice', $issueDate);
            $netSales = $calc['subtotal'] - $calc['discount'];
            $lines = [
                ['account_code' => '1201', 'party_id' => $invoice['party_id'], 'debit' => $calc['grand'], 'credit' => 0, 'description' => 'فروش ' . $number],
            ];
            if ($netSales > 0) {
                $lines[] = ['account_code' => '4101', 'debit' => 0, 'credit' => $netSales, 'description' => 'درآمد فروش ' . $number];
            }
            if ($calc['shipping'] + $calc['other'] > 0) {
                $lines[] = ['account_code' => '4102', 'debit' => 0, 'credit' => $calc['shipping'] + $calc['other'], 'description' => 'حمل و سایر درآمد ' . $number];
            }
            $journalId = $this->ledger->post('invoice:' . $invoiceId . ':issue', $issueDate, 'صدور فاکتور ' . $number, 'invoice', $invoiceId, $lines);
            $db->update('invoices', [
                'number' => $number, 'status' => 'issued', 'issue_date' => $issueDate,
                'subtotal' => $calc['subtotal'], 'grand_total' => $calc['grand'], 'cost_total' => $calc['costTotal'],
                'journal_entry_id' => $journalId, 'issued_at' => now(), 'updated_at' => now(),
            ], 'id = ?', [$invoiceId]);
            $this->history($invoiceId, 'draft', 'issued', 'صدور قطعی فاکتور');
            $this->commission->calculateForInvoice($invoiceId);
        });
    }

    public function cancel(int $invoiceId, string $reason): void
    {
        $db = App::db();
        $db->transaction(function () use ($db, $invoiceId, $reason) {
            $invoice = $db->one('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
            if (!$invoice || !in_array($invoice['status'], ['issued','partial','paid'], true)) {
                throw new RuntimeException('این فاکتور قابل لغو نیست.');
            }
            // A surrounding REPEATABLE READ transaction may have an older
            // snapshot than the invoice lock. Cancellation must see current
            // committed receipts and credit notes before reversing the ledger.
            $amounts = $this->amounts($invoiceId, true);
            if ($amounts['allocated'] > 0) {
                throw new RuntimeException('فاکتور دارای دریافت است؛ ابتدا دریافت‌ها را با سند اصلاحی برگردانید.');
            }
            if ($amounts['credited'] > 0) {
                throw new RuntimeException('برای فاکتور سند اعتباری ثبت شده است؛ لغو مستقیم ممکن نیست.');
            }
            $reversal = $this->ledger->reverse((int) $invoice['journal_entry_id'], 'invoice:' . $invoiceId . ':cancel', 'لغو فاکتور ' . $invoice['number'] . ' — ' . $reason);
            $this->commission->reverseForInvoice($invoiceId, 'لغو فاکتور: ' . $reason);
            $db->update('invoices', ['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason, 'updated_at' => now()], 'id = ?', [$invoiceId]);
            $this->history($invoiceId, $invoice['status'], 'cancelled', $reason);
        });
    }

    public function creditNote(int $invoiceId, int $amount, string $reason): int
    {
        $db = App::db();
        return $db->transaction(function () use ($db, $invoiceId, $amount, $reason) {
            $invoice = $db->one('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
            if (!$invoice || !in_array($invoice['status'], ['issued','partial','paid'], true)) {
                throw new RuntimeException('برای این فاکتور نمی‌توان سند اصلاحی ثبت کرد.');
            }
            $amounts = $this->amounts($invoiceId, true);
            $remainingCreditable = (int) $invoice['grand_total'] - $amounts['credited'];
            if ($amount <= 0 || $amount > $remainingCreditable) {
                throw new InvalidArgumentException('مبلغ سند اصلاحی نباید از مبلغ قابل اصلاح فاکتور بیشتر باشد.');
            }
            $number = (new SequenceService())->next('credit_note');
            $journalId = $this->ledger->post('credit-note:' . $number, today(), 'سند اصلاحی فاکتور ' . $invoice['number'], 'credit_note', $invoiceId, [
                ['account_code' => '4103', 'debit' => $amount, 'credit' => 0, 'description' => $reason],
                ['account_code' => '1201', 'party_id' => $invoice['party_id'], 'debit' => 0, 'credit' => $amount, 'description' => 'کاهش طلب مشتری'],
            ]);
            $id = $db->insert('credit_notes', [
                'invoice_id' => $invoiceId, 'number' => $number, 'amount' => $amount, 'reason' => $reason,
                'journal_entry_id' => $journalId, 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            $this->commission->adjustForCredit($invoiceId, $amount, $reason);
            $this->refreshStatus($invoiceId);
            return $id;
        });
    }

    public function amounts(int $invoiceId, bool $current = false): array
    {
        $db = App::db();
        if ($current && !$db->pdo()->inTransaction()) throw new \LogicException('Current financial balance requires a transaction.');
        $invoice = $db->one('SELECT grand_total, status FROM invoices WHERE id = ?' . ($current ? ' FOR UPDATE' : ''), [$invoiceId]);
        if ($current) {
            // InnoDB consistent reads can retain a snapshot older than the invoice
            // lock. Locking reads observe committed allocations and credits now.
            $allocated = 0;
            foreach ($db->select('SELECT pa.amount FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id WHERE pa.invoice_id = ? AND p.status = "posted" FOR UPDATE', [$invoiceId]) as $row) {
                $allocated = ExactRialMath::addRials($allocated, (int) $row['amount']);
            }
            $credited = 0;
            foreach ($db->select('SELECT amount FROM credit_notes WHERE invoice_id = ? FOR UPDATE', [$invoiceId]) as $row) {
                $credited = ExactRialMath::addRials($credited, (int) $row['amount']);
            }
        } else {
            $allocated = (int) $db->value('SELECT COALESCE(SUM(pa.amount),0) FROM payment_allocations pa JOIN payments p ON p.id = pa.payment_id WHERE pa.invoice_id = ? AND p.status = "posted"', [$invoiceId]);
            $credited = (int) $db->value('SELECT COALESCE(SUM(amount),0) FROM credit_notes WHERE invoice_id = ?', [$invoiceId]);
        }
        $grand = (int) ($invoice['grand_total'] ?? 0);
        return ['grand' => $grand, 'allocated' => $allocated, 'credited' => $credited, 'due' => max(0, $grand - $allocated - $credited)];
    }

    public function refreshStatus(int $invoiceId): void
    {
        $db = App::db();
        if (!$db->pdo()->inTransaction()) throw new \LogicException('Invoice status update requires a transaction.');
        $invoice = $db->one('SELECT status FROM invoices WHERE id = ? FOR UPDATE', [$invoiceId]);
        if (!$invoice || in_array($invoice['status'], ['draft','cancelled'], true)) {
            return;
        }
        $amounts = $this->amounts($invoiceId, true);
        $status = $amounts['due'] === 0 ? 'paid' : (($amounts['allocated'] > 0 || $amounts['credited'] > 0) ? 'partial' : 'issued');
        if ($status !== $invoice['status']) {
            $db->update('invoices', ['status' => $status, 'updated_at' => now()], 'id = ?', [$invoiceId]);
            $this->history($invoiceId, $invoice['status'], $status, 'به‌روزرسانی خودکار وضعیت تسویه');
        }
    }

    public function effectivePrice(int $variantId, int $partyId, string $date): int
    {
        $db = App::db();
        $listId = $db->value('SELECT price_list_id FROM customer_profiles WHERE party_id = ?', [$partyId]);
        if (!$listId) {
            $listId = $db->value("SELECT id FROM price_lists WHERE code = 'consumer'");
        }
        $price = $db->value('SELECT price FROM product_prices WHERE variant_id = ? AND price_list_id = ? AND starts_on <= ? AND (ends_on IS NULL OR ends_on >= ?) ORDER BY starts_on DESC, id DESC LIMIT 1', [$variantId, $listId, $date, $date]);
        if ($price === false && $listId) {
            $price = $db->value("SELECT pp.price FROM product_prices pp JOIN price_lists pl ON pl.id = pp.price_list_id WHERE pp.variant_id = ? AND pl.code = 'consumer' AND pp.starts_on <= ? AND (pp.ends_on IS NULL OR pp.ends_on >= ?) ORDER BY pp.starts_on DESC LIMIT 1", [$variantId, $date, $date]);
        }
        return (int) ($price ?: 0);
    }

    public function effectiveCost(int $variantId, string $date): int
    {
        return (int) (App::db()->value('SELECT cost FROM product_cost_history WHERE variant_id = ? AND effective_on <= ? ORDER BY effective_on DESC, id DESC LIMIT 1', [$variantId, $date]) ?: 0);
    }

    public function history(int $invoiceId, ?string $from, string $to, ?string $description = null): void
    {
        App::db()->insert('invoice_status_history', [
            'invoice_id' => $invoiceId, 'from_status' => $from, 'to_status' => $to,
            'description' => $description, 'created_by' => Auth::id(), 'created_at' => now(),
        ]);
    }

    private function prepareItems(array $items, int $partyId, string $date): array
    {
        $db = App::db();
        $prepared = [];
        foreach ($items as $item) {
            if (empty($item['variant_id']) && trim((string) ($item['title'] ?? '')) === '') {
                continue;
            }
            $variant = null;
            if (!empty($item['variant_id'])) {
                $variant = $db->one('SELECT pv.*, p.name product_name, u.name unit_name FROM product_variants pv JOIN products p ON p.id = pv.product_id JOIN units u ON u.id = pv.unit_id WHERE pv.id = ? AND pv.is_active = 1', [$item['variant_id']]);
                if (!$variant) {
                    throw new InvalidArgumentException('بسته‌بندی محصول معتبر نیست.');
                }
            }
            $quantity = en_number((string) ($item['quantity'] ?? ''));
            $unitPrice = array_key_exists('unit_price', $item) && $item['unit_price'] !== '' ? (int) $item['unit_price'] : ($variant ? $this->effectivePrice((int) $variant['id'], $partyId, $date) : 0);
            $prepared[] = [
                'variant_id' => $variant['id'] ?? null,
                'title' => $variant ? $variant['product_name'] . ' — ' . $variant['title'] : trim((string) $item['title']),
                'quantity' => $quantity,
                'unit_title' => $variant['unit_name'] ?? ($item['unit_title'] ?? ''),
                'unit_price' => $unitPrice,
                'cost_price' => $variant ? $this->effectiveCost((int) $variant['id'], $date) : (int) ($item['cost_price'] ?? 0),
                'discount' => (int) ($item['discount'] ?? 0),
            ];
        }
        if (!$prepared) {
            throw new InvalidArgumentException('حداقل یک قلم فاکتور وارد کنید.');
        }
        return $prepared;
    }

    private function replaceItems(int $invoiceId, array $items): void
    {
        $db = App::db();
        foreach (array_values($items) as $index => $item) {
            $db->insert('invoice_items', [
                'invoice_id' => $invoiceId, 'variant_id' => $item['variant_id'], 'title' => $item['title'],
                'quantity' => $item['quantity'], 'unit_title' => $item['unit_title'],
                'unit_price' => $item['unit_price'], 'cost_price' => $item['cost_price'],
                'discount' => $item['discount'], 'line_total' => $item['line_total'], 'sort_order' => $index,
            ]);
        }
    }

    private function assertParty(int $partyId, ?int $partnerId): void
    {
        $db = App::db();
        if (!$db->value('SELECT id FROM parties WHERE id = ? AND is_active = 1', [$partyId])) {
            throw new InvalidArgumentException('مشتری معتبر نیست.');
        }
        if ($partnerId && !$db->value("SELECT id FROM party_roles WHERE party_id = ? AND role_code = 'sales_partner'", [$partnerId])) {
            throw new InvalidArgumentException('همکار فروش انتخاب‌شده نقش همکار پورسانتی ندارد.');
        }
    }
}
