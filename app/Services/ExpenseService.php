<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use InvalidArgumentException;
use RuntimeException;

final class ExpenseService
{
    public function __construct(private LedgerService $ledger = new LedgerService())
    {
    }

    public function create(array $data): int
    {
        $db = App::db();
        return $db->insert('expenses', [
            'number' => (new SequenceService())->next('expense', $data['expense_date']),
            'category_id' => $data['category_id'], 'party_id' => $data['party_id'] ?: null,
            'title' => $data['title'], 'amount' => $data['amount'], 'expense_date' => $data['expense_date'],
            'payment_method' => $data['payment_method'],
            'treasury_account_id' => $data['treasury_account_id'] ?: $this->ledger->accountId($data['payment_method'] === 'cash' ? '1101' : '1102'),
            'receipt_number' => $data['receipt_number'] ?: null, 'notes' => $data['notes'] ?: null,
            'status' => 'draft', 'created_by' => Auth::id(), 'created_at' => now(),
        ]);
    }

    public function post(int $expenseId): void
    {
        $db = App::db();
        $db->transaction(function () use ($db, $expenseId) {
            $expense = $db->one('SELECT * FROM expenses WHERE id = ? FOR UPDATE', [$expenseId]);
            if (!$expense || $expense['status'] !== 'draft') {
                throw new RuntimeException('هزینه قبلاً قطعی شده است.');
            }
            $category = $db->one('SELECT * FROM expense_categories WHERE id = ?', [$expense['category_id']]);
            $expenseAccount = (int) ($category['account_id'] ?: $this->ledger->accountId('5301'));
            $amount = (int) $expense['amount'];
            $date = $expense['expense_date'];
            $partyId = $expense['party_id'] ? (int) $expense['party_id'] : null;
            $paymentId = null;
            if ($partyId) {
                $journalId = $this->ledger->post('expense:' . $expenseId . ':accrual', $date, 'ثبت هزینه ' . $expense['title'], 'expense', $expenseId, [
                    ['account_id' => $expenseAccount, 'party_id' => $partyId, 'debit' => $amount, 'credit' => 0, 'description' => $expense['title']],
                    ['account_code' => '2101', 'party_id' => $partyId, 'debit' => 0, 'credit' => $amount, 'description' => 'بدهی بابت هزینه'],
                ]);
                $treasuryCode = $expense['payment_method'] === 'cash' ? '1101' : ($expense['payment_method'] === 'cheque' ? '2102' : '1102');
                $paymentJournal = $this->ledger->post('expense:' . $expenseId . ':payment', $date, 'پرداخت هزینه ' . $expense['title'], 'expense', $expenseId, [
                    ['account_code' => '2101', 'party_id' => $partyId, 'debit' => $amount, 'credit' => 0, 'description' => 'تسویه بدهی هزینه'],
                    ['account_code' => $treasuryCode, 'party_id' => $expense['payment_method'] === 'cheque' ? $partyId : null, 'debit' => 0, 'credit' => $amount, 'description' => 'پرداخت هزینه'],
                ]);
                $paymentId = $db->insert('payments', [
                    'number' => (new SequenceService())->next('payment', $date), 'type' => 'payment',
                    'party_id' => $partyId, 'amount' => $amount, 'method' => $expense['payment_method'],
                    'treasury_account_id' => $this->ledger->accountId($treasuryCode), 'payment_date' => $date . ' 00:00:00',
                    'tracking_number' => $expense['receipt_number'], 'reference_type' => 'expense', 'reference_id' => $expenseId,
                    'status' => 'posted', 'journal_entry_id' => $paymentJournal, 'posted_at' => now(),
                    'created_by' => Auth::id(), 'created_at' => now(),
                ]);
                if ($expense['payment_method'] === 'cheque') {
                    $this->createPaidCheck($expense, $paymentId, $paymentJournal);
                }
            } else {
                $journalId = $this->ledger->post('expense:' . $expenseId . ':post', $date, 'ثبت هزینه ' . $expense['title'], 'expense', $expenseId, [
                    ['account_id' => $expenseAccount, 'debit' => $amount, 'credit' => 0, 'description' => $expense['title']],
                    ['account_id' => (int) $expense['treasury_account_id'], 'debit' => 0, 'credit' => $amount, 'description' => 'پرداخت هزینه'],
                ]);
            }
            $db->update('expenses', ['status' => 'posted', 'journal_entry_id' => $journalId, 'payment_id' => $paymentId, 'posted_at' => now()], 'id = ?', [$expenseId]);
        });
    }

    private function createPaidCheck(array $expense, int $paymentId, int $journalId): void
    {
        $db = App::db();
        $data = json_decode((string) ($expense['notes'] ?? ''), true);
        $checkId = $db->insert('checks', [
            'type' => 'paid', 'number' => $expense['receipt_number'] ?: $expense['number'],
            'amount' => $expense['amount'], 'issue_date' => $expense['expense_date'],
            'due_date' => $expense['expense_date'], 'party_id' => $expense['party_id'],
            'payment_id' => $paymentId, 'status' => 'registered', 'notes' => $expense['notes'],
            'created_by' => Auth::id(), 'created_at' => now(),
        ]);
        $db->insert('check_events', [
            'check_id' => $checkId, 'to_status' => 'registered', 'event_date' => now(),
            'description' => 'چک پرداختی هزینه', 'journal_entry_id' => $journalId,
            'created_by' => Auth::id(), 'created_at' => now(),
        ]);
    }
}
