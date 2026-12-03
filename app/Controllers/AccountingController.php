<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use Dayakesht\Services\AuditService;
use Dayakesht\Services\LedgerService;
use Throwable;

final class AccountingController extends Controller
{
    public function journal(): void
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($_GET['from'])) { $where[] = 'je.entry_date>=?'; $params[] = Jalali::parse($_GET['from']) ?: '1900-01-01'; }
        if (!empty($_GET['to'])) { $where[] = 'je.entry_date<=?'; $params[] = Jalali::parse($_GET['to']) ?: '2999-12-31'; }
        if (!empty($_GET['q'])) { $where[] = '(je.number LIKE ? OR je.description LIKE ?)'; array_push($params, '%'.$_GET['q'].'%', '%'.$_GET['q'].'%'); }
        $entries = $this->db()->select('SELECT je.*, u.name user_name, (SELECT SUM(debit) FROM journal_lines WHERE journal_entry_id=je.id) total FROM journal_entries je LEFT JOIN users u ON u.id=je.created_by WHERE '.implode(' AND ',$where).' ORDER BY je.id DESC LIMIT 250', $params);
        $this->view('accounting/journal', ['title' => 'اسناد حسابداری', 'entries' => $entries]);
    }

    public function entry(int $id): void
    {
        $entry = $this->db()->one('SELECT je.*, u.name user_name FROM journal_entries je LEFT JOIN users u ON u.id=je.created_by WHERE je.id=?', [$id]);
        if (!$entry) redirect('accounting/journal');
        $this->view('accounting/entry', [
            'title' => 'سند ' . $entry['number'], 'entry' => $entry,
            'lines' => $this->db()->select('SELECT jl.*, a.code, a.name account_name, p.display_name party_name FROM journal_lines jl JOIN accounts a ON a.id=jl.account_id LEFT JOIN parties p ON p.id=jl.party_id WHERE journal_entry_id=? ORDER BY jl.id', [$id]),
            'reversal' => $entry['reversal_of'] ? $this->db()->one('SELECT * FROM journal_entries WHERE id=?', [$entry['reversal_of']]) : null,
        ]);
    }

    public function trialBalance(): void
    {
        $from = !empty($_GET['from']) ? (Jalali::parse($_GET['from']) ?: date('Y-01-01')) : date('Y-01-01');
        $to = !empty($_GET['to']) ? (Jalali::parse($_GET['to']) ?: today()) : today();
        $accounts = $this->db()->select("SELECT a.*, COALESCE(SUM(jl.debit),0) debit, COALESCE(SUM(jl.credit),0) credit FROM accounts a LEFT JOIN journal_lines jl ON jl.account_id=a.id LEFT JOIN journal_entries je ON je.id=jl.journal_entry_id AND je.status IN ('posted','reversed') AND je.entry_date BETWEEN ? AND ? GROUP BY a.id ORDER BY a.code", [$from,$to]);
        $this->view('accounting/trial-balance', ['title' => 'تراز آزمایشی', 'accounts' => $accounts, 'from' => $from, 'to' => $to]);
    }

    public function ledger(int $accountId): void
    {
        $account = $this->db()->one('SELECT * FROM accounts WHERE id=?', [$accountId]);
        if (!$account) redirect('accounting/trial-balance');
        $from = !empty($_GET['from']) ? (Jalali::parse($_GET['from']) ?: null) : null;
        $to = !empty($_GET['to']) ? (Jalali::parse($_GET['to']) ?: null) : null;
        $where = ['jl.account_id=?', 'je.status IN ("posted","reversed")'];
        $params = [$accountId];
        if ($from) { $where[] = 'je.entry_date>=?'; $params[] = $from; }
        if ($to) { $where[] = 'je.entry_date<=?'; $params[] = $to; }
        $lines = $this->db()->select('SELECT jl.*, je.number, je.entry_date, je.description entry_description, p.display_name party_name FROM journal_lines jl JOIN journal_entries je ON je.id=jl.journal_entry_id LEFT JOIN parties p ON p.id=jl.party_id WHERE '.implode(' AND ',$where).' ORDER BY je.entry_date,jl.id LIMIT 500', $params);
        $this->view('accounting/ledger', ['title' => 'دفتر حساب ' . $account['name'], 'account' => $account, 'lines' => $lines, 'from' => $from, 'to' => $to]);
    }

    public function createManual(): void
    {
        $this->view('accounting/manual', [
            'title' => 'سند حسابداری دستی',
            'accounts' => $this->db()->select('SELECT * FROM accounts WHERE is_active=1 ORDER BY code'),
            'parties' => $this->db()->select('SELECT id,display_name FROM parties WHERE is_active=1 ORDER BY display_name'),
        ]);
    }

    public function storeManual(): void
    {
        try {
            $lines = [];
            foreach ($_POST['lines'] ?? [] as $line) {
                if (empty($line['account_id'])) continue;
                $lines[] = [
                    'account_id' => (int) $line['account_id'], 'party_id' => $line['party_id'] ?: null,
                    'debit' => to_rial($line['debit'] ?? 0), 'credit' => to_rial($line['credit'] ?? 0),
                    'description' => $line['description'] ?? null,
                ];
            }
            $date = date_only(Jalali::parse($_POST['entry_date'] ?? '')) ?: today();
            $id = $this->db()->transaction(fn($db) => (new LedgerService())->post('manual:' . bin2hex(random_bytes(12)), $date, trim((string) $_POST['description']), 'manual', null, $lines));
            (new AuditService())->log('create', 'journal_entry', $id, null, null, 'ثبت سند حسابداری دستی');
            $this->success('سند تراز ثبت شد.', 'accounting/entries/' . $id);
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'accounting/manual');
        }
    }
}
