<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use InvalidArgumentException;
use RuntimeException;

final class CheckService
{
    public function __construct(
        private LedgerService $ledger = new LedgerService(),
        private InvoiceService $invoices = new InvoiceService(),
        private CommissionService $commissions = new CommissionService()
    ) {
    }

    public function transition(int $checkId, string $toStatus, array $data = []): void
    {
        $db = App::db();
        $db->transaction(function () use ($db, $checkId, $toStatus, $data) {
            $check = $db->one('SELECT * FROM checks WHERE id = ? FOR UPDATE', [$checkId]);
            if (!$check) {
                throw new RuntimeException('چک یافت نشد.');
            }
            $from = $check['status'];
            if ($from === $toStatus) {
                return;
            }
            $allowed = [
                'registered' => ['pending','transferred','cleared','bounced','returned','cancelled'],
                'pending' => ['transferred','cleared','bounced','returned','cancelled'],
                'transferred' => ['bounced','returned','cancelled'],
                'cleared' => ['bounced','returned'],
                'bounced' => ['pending','cleared','returned','cancelled'],
                'returned' => ['pending','cleared','cancelled'],
                'cancelled' => [],
            ];
            if (!in_array($toStatus, $allowed[$from] ?? [], true)) {
                throw new InvalidArgumentException('تغییر وضعیت چک از ' . $from . ' به ' . $toStatus . ' مجاز نیست.');
            }
            $journalId = null;
            $eventDateTime = $data['event_date'] ?? now();
            $date = date_only($eventDateTime) ?: today();
            if ($toStatus === 'transferred') {
                if ($check['type'] !== 'received') {
                    throw new InvalidArgumentException('فقط چک دریافتی قابل انتقال به شخص دیگر است.');
                }
                $targetParty = (int) ($data['target_party_id'] ?? 0);
                if (!$targetParty) {
                    throw new InvalidArgumentException('شخص مقصد انتقال چک را انتخاب کنید.');
                }
                $journalId = $this->ledger->post('check:' . $checkId . ':transfer:' . $date, $date, 'انتقال چک ' . $check['number'], 'check', $checkId, [
                    ['account_code' => '2101', 'party_id' => $targetParty, 'debit' => (int) $check['amount'], 'credit' => 0, 'description' => 'تسویه بدهی با چک دریافتی'],
                    ['account_code' => '1202', 'party_id' => $check['party_id'], 'debit' => 0, 'credit' => (int) $check['amount'], 'description' => 'انتقال سند دریافتنی'],
                ]);
            } elseif ($toStatus === 'cleared') {
                $bankAccount = (int) ($data['treasury_account_id'] ?? $this->ledger->accountId('1102'));
                $lines = $check['type'] === 'received'
                    ? [
                        ['account_id' => $bankAccount, 'debit' => (int) $check['amount'], 'credit' => 0, 'description' => 'وصول چک دریافتی'],
                        ['account_code' => '1202', 'party_id' => $check['party_id'], 'debit' => 0, 'credit' => (int) $check['amount'], 'description' => 'تسویه سند دریافتنی'],
                    ]
                    : [
                        ['account_code' => '2102', 'party_id' => $check['party_id'], 'debit' => (int) $check['amount'], 'credit' => 0, 'description' => 'تسویه سند پرداختنی'],
                        ['account_id' => $bankAccount, 'debit' => 0, 'credit' => (int) $check['amount'], 'description' => 'پرداخت چک از بانک'],
                    ];
                $journalId = $this->ledger->post('check:' . $checkId . ':clear:' . $date, $date, 'وصول/تسویه چک ' . $check['number'], 'check', $checkId, $lines);
            } elseif (in_array($toStatus, ['bounced','returned','cancelled'], true)) {
                $journalId = $this->reverseFinancialEvents($check, $toStatus, $date, $data['description'] ?? 'تعیین تکلیف چک');
            }
            $db->update('checks', ['status' => $toStatus, 'updated_at' => now()], 'id = ?', [$checkId]);
            $db->insert('check_events', [
                'check_id' => $checkId, 'from_status' => $from, 'to_status' => $toStatus,
                'event_date' => $eventDateTime, 'description' => $data['description'] ?? null,
                'journal_entry_id' => $journalId, 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            $invoiceIds = $db->select('SELECT DISTINCT invoice_id FROM payment_allocations WHERE payment_id = ? AND invoice_id IS NOT NULL', [$check['payment_id']]);
            foreach ($invoiceIds as $row) {
                $this->invoices->refreshStatus((int) $row['invoice_id']);
                $this->commissions->updateEligibilityForInvoice((int) $row['invoice_id']);
            }
        });
    }

    private function reverseFinancialEvents(array $check, string $toStatus, string $date, string $reason): ?int
    {
        $db = App::db();
        $firstReversal = null;
        $events = $db->select('SELECT * FROM check_events WHERE check_id = ? AND journal_entry_id IS NOT NULL ORDER BY id DESC', [$check['id']]);
        foreach ($events as $event) {
            if (!in_array($event['to_status'], ['cleared','transferred'], true)) {
                continue;
            }
            $reversal = $this->ledger->reverse((int) $event['journal_entry_id'], 'check-event:' . $event['id'] . ':reverse', 'برگشت رویداد چک — ' . $reason, $date);
            $firstReversal ??= $reversal;
        }
        if ($check['payment_id']) {
            $payment = $db->one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$check['payment_id']]);
            if ($payment && $payment['status'] === 'posted' && $payment['journal_entry_id']) {
                $reversal = $this->ledger->reverse((int) $payment['journal_entry_id'], 'check:' . $check['id'] . ':' . $toStatus . ':payment-reverse', 'برگشت تراکنش چک — ' . $reason, $date);
                $firstReversal ??= $reversal;
                $db->update('payments', ['status' => 'void', 'updated_at' => now()], 'id = ?', [$payment['id']]);
            }
        }
        return $firstReversal;
    }
}
