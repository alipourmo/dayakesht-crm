<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use InvalidArgumentException;
use RuntimeException;

final class PaymentService
{
    public function __construct(
        private LedgerService $ledger = new LedgerService(),
        private InvoiceService $invoices = new InvoiceService(),
        private CommissionService $commissions = new CommissionService()
    ) {
    }

    public function createReceipt(array $data, array $allocations): int
    {
        return $this->create('receipt', $data, $allocations);
    }

    public function createPayment(array $data): int
    {
        return $this->create('payment', $data, []);
    }

    public function post(int $paymentId, array $chequeData = []): void
    {
        $db = App::db();
        $db->transaction(function () use ($db, $paymentId, $chequeData) {
            $payment = $db->one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$paymentId]);
            if (!$payment || $payment['status'] !== 'draft') {
                throw new RuntimeException('این تراکنش قبلاً قطعی شده یا قابل ثبت نیست.');
            }
            $allocations = $db->select('SELECT * FROM payment_allocations WHERE payment_id = ?', [$paymentId]);
            $allocatedTotal = array_sum(array_map(fn($row) => (int) $row['amount'], $allocations));
            if ($allocatedTotal > (int) $payment['amount']) {
                throw new InvalidArgumentException('جمع تخصیص‌ها از مبلغ تراکنش بیشتر است.');
            }
            if ($payment['type'] === 'payment' && $allocations) {
                throw new InvalidArgumentException('تخصیص فاکتور فروش برای پرداخت به اشخاص مجاز نیست.');
            }
            $date = substr($payment['payment_date'], 0, 10);
            $method = $payment['method'];
            $cashAccount = $method === 'cash' ? '1101' : '1102';
            $lines = [];
            $isCheque = $method === 'cheque';
            if ($payment['type'] === 'receipt') {
                $debitAccount = $isCheque ? '1202' : $cashAccount;
                $lines[] = ['account_code' => $debitAccount, 'party_id' => $payment['party_id'], 'debit' => (int) $payment['amount'], 'credit' => 0, 'description' => $isCheque ? 'دریافت چک' : 'دریافت وجه'];
                foreach ($allocations as $allocation) {
                    $invoice = $db->one('SELECT * FROM invoices WHERE id = ? FOR UPDATE', [$allocation['invoice_id']]);
                    if (!$invoice || (int) $invoice['party_id'] !== (int) $payment['party_id']) {
                        throw new InvalidArgumentException('طرف حساب فاکتور و دریافت باید یکسان باشد.');
                    }
                    if (in_array($invoice['status'], ['draft', 'cancelled'], true)) {
                        throw new InvalidArgumentException('دریافت را نمی‌توان به فاکتور پیش‌نویس یا لغوشده تخصیص داد.');
                    }
                    $due = $this->invoices->amounts((int) $invoice['id'], true)['due'];
                    if ((int) $allocation['amount'] > $due) {
                        throw new InvalidArgumentException('تخصیص بیشتر از مانده فاکتور ' . ($invoice['number'] ?: $invoice['id']) . ' است.');
                    }
                    $lines[] = ['account_code' => '1201', 'party_id' => $payment['party_id'], 'debit' => 0, 'credit' => (int) $allocation['amount'], 'description' => 'تسویه فاکتور ' . $invoice['number']];
                }
                $advance = (int) $payment['amount'] - $allocatedTotal;
                if ($advance > 0) {
                    $lines[] = ['account_code' => '2103', 'party_id' => $payment['party_id'], 'debit' => 0, 'credit' => $advance, 'description' => 'پیش‌دریافت / مبلغ تخصیص‌نیافته'];
                }
            } else {
                $creditAccount = $isCheque ? '2102' : $cashAccount;
                $lines[] = ['account_code' => '2101', 'party_id' => $payment['party_id'], 'debit' => (int) $payment['amount'], 'credit' => 0, 'description' => 'تسویه حساب پرداختنی'];
                $lines[] = ['account_code' => $creditAccount, 'party_id' => $isCheque ? $payment['party_id'] : null, 'debit' => 0, 'credit' => (int) $payment['amount'], 'description' => $isCheque ? 'صدور چک پرداختی' : 'پرداخت وجه'];
            }
            $journalId = $this->ledger->post('payment:' . $paymentId . ':post', $date, ($payment['type'] === 'receipt' ? 'دریافت ' : 'پرداخت ') . $payment['number'], 'payment', $paymentId, $lines);
            $db->update('payments', ['status' => 'posted', 'journal_entry_id' => $journalId, 'posted_at' => now(), 'updated_at' => now()], 'id = ?', [$paymentId]);
            if ($isCheque) {
                $this->createCheckFromPayment($payment, $chequeData);
            }
            foreach ($allocations as $allocation) {
                $this->invoices->refreshStatus((int) $allocation['invoice_id']);
                $this->commissions->updateEligibilityForInvoice((int) $allocation['invoice_id']);
            }
        });
    }

    public function void(int $paymentId, string $reason): void
    {
        $db = App::db();
        $db->transaction(function () use ($db, $paymentId, $reason) {
            $payment = $db->one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$paymentId]);
            if (!$payment || $payment['status'] !== 'posted') {
                throw new RuntimeException('فقط تراکنش قطعی را می‌توان با سند معکوس باطل کرد.');
            }
            if (in_array($payment['reference_type'], ['commission_payout', 'expense'], true)) {
                throw new RuntimeException('ابطال این تراکنش باید از ماژول مبدأ و همراه سند مرتبط انجام شود.');
            }
            if ($payment['method'] === 'cheque') {
                throw new RuntimeException('برای ابطال تراکنش چکی، از بخش رویدادهای چک اقدام کنید.');
            }
            $check = $db->one('SELECT * FROM checks WHERE payment_id = ?', [$paymentId]);
            if ($check && in_array($check['status'], ['cleared','transferred'], true)) {
                throw new RuntimeException('چک این تراکنش تعیین تکلیف شده است؛ ابتدا رویداد چک را اصلاح کنید.');
            }
            $this->ledger->reverse((int) $payment['journal_entry_id'], 'payment:' . $paymentId . ':void', 'ابطال تراکنش ' . $payment['number'] . ' — ' . $reason);
            $db->update('payments', ['status' => 'void', 'updated_at' => now()], 'id = ?', [$paymentId]);
            if ($check && !in_array($check['status'], ['cancelled','returned','bounced'], true)) {
                $db->update('checks', ['status' => 'cancelled', 'updated_at' => now()], 'id = ?', [$check['id']]);
                $db->insert('check_events', ['check_id' => $check['id'], 'from_status' => $check['status'], 'to_status' => 'cancelled', 'event_date' => now(), 'description' => $reason, 'created_by' => Auth::id(), 'created_at' => now()]);
            }
            $allocations = $db->select('SELECT invoice_id FROM payment_allocations WHERE payment_id = ?', [$paymentId]);
            foreach ($allocations as $allocation) {
                $this->invoices->refreshStatus((int) $allocation['invoice_id']);
                $this->commissions->updateEligibilityForInvoice((int) $allocation['invoice_id']);
            }
        });
    }

    private function create(string $type, array $data, array $allocations): int
    {
        $db = App::db();
        return $db->transaction(function () use ($db, $type, $data, $allocations) {
            $amount = (int) $data['amount'];
            if ($amount <= 0) {
                throw new InvalidArgumentException('مبلغ باید بیشتر از صفر باشد.');
            }
            if (!$db->value('SELECT id FROM parties WHERE id = ? AND is_active = 1', [$data['party_id']])) {
                throw new InvalidArgumentException('طرف حساب معتبر نیست.');
            }
            $allocationTotal = 0;
            foreach ($allocations as $invoiceId => $allocationAmount) {
                $allocationAmount = (int) $allocationAmount;
                if ($allocationAmount <= 0) continue;
                $allocationTotal += $allocationAmount;
            }
            if ($allocationTotal > $amount) {
                throw new InvalidArgumentException('جمع تخصیص‌ها از مبلغ دریافت بیشتر است.');
            }
            $tracking = trim((string) ($data['tracking_number'] ?? ''));
            $duplicateHash = $tracking !== '' ? hash('sha256', implode('|', [$type, $data['party_id'], $amount, $data['method'], $tracking])) : null;
            if ($duplicateHash && $db->value('SELECT id FROM payments WHERE duplicate_hash = ?', [$duplicateHash])) {
                throw new InvalidArgumentException('تراکنشی با همین شماره پیگیری قبلاً ثبت شده است.');
            }
            $method = $data['method'];
            $treasuryCode = $method === 'cheque' ? ($type === 'receipt' ? '1202' : '2102') : ($method === 'cash' ? '1101' : '1102');
            $paymentId = $db->insert('payments', [
                'number' => (new SequenceService())->next('payment', substr($data['payment_date'], 0, 10)),
                'type' => $type, 'party_id' => $data['party_id'], 'amount' => $amount, 'method' => $method,
                'treasury_account_id' => $this->ledger->accountId($treasuryCode), 'payment_date' => $data['payment_date'],
                'tracking_number' => $tracking ?: null, 'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null, 'duplicate_hash' => $duplicateHash,
                'status' => 'draft', 'notes' => $data['notes'] ?? null, 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            foreach ($allocations as $invoiceId => $allocationAmount) {
                $allocationAmount = (int) $allocationAmount;
                if ($allocationAmount <= 0) continue;
                $invoice = $db->one('SELECT party_id, status FROM invoices WHERE id = ?', [$invoiceId]);
                if (!$invoice || (int) $invoice['party_id'] !== (int) $data['party_id']) {
                    throw new InvalidArgumentException('فاکتور تخصیص‌یافته متعلق به این شخص نیست.');
                }
                if (in_array($invoice['status'], ['draft', 'cancelled'], true)) {
                    throw new InvalidArgumentException('فاکتور پیش‌نویس یا لغوشده قابل تخصیص نیست.');
                }
                $db->insert('payment_allocations', ['payment_id' => $paymentId, 'invoice_id' => $invoiceId, 'amount' => $allocationAmount, 'created_at' => now()]);
            }
            return $paymentId;
        });
    }

    private function createCheckFromPayment(array $payment, array $data): void
    {
        $db = App::db();
        $invoiceId = $db->value('SELECT invoice_id FROM payment_allocations WHERE payment_id = ? ORDER BY id LIMIT 1', [$payment['id']]);
        $checkId = $db->insert('checks', [
            'type' => $payment['type'] === 'receipt' ? 'received' : 'paid',
            'number' => $data['number'] ?? ('PAY-' . $payment['number']),
            'sayad_id' => $data['sayad_id'] ?? null, 'amount' => $payment['amount'],
            'issue_date' => date_only($data['issue_date'] ?? null) ?: substr($payment['payment_date'], 0, 10),
            'due_date' => date_only($data['due_date'] ?? null) ?: substr($payment['payment_date'], 0, 10),
            'bank' => $data['bank'] ?? null, 'branch' => $data['branch'] ?? null,
            'drawer' => $data['drawer'] ?? null, 'payee' => $data['payee'] ?? null,
            'party_id' => $payment['party_id'], 'invoice_id' => $invoiceId ?: null,
            'payment_id' => $payment['id'], 'status' => 'registered', 'notes' => $payment['notes'],
            'created_by' => Auth::id(), 'created_at' => now(),
        ]);
        $db->insert('check_events', [
            'check_id' => $checkId, 'from_status' => null, 'to_status' => 'registered',
            'event_date' => now(), 'description' => 'ثبت چک از تراکنش ' . $payment['number'],
            'journal_entry_id' => $payment['journal_entry_id'], 'created_by' => Auth::id(), 'created_at' => now(),
        ]);
    }
}
