<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use InvalidArgumentException;
use RuntimeException;

final class LedgerService
{
    private array $accountCache = [];

    public function accountId(string $code): int
    {
        if (isset($this->accountCache[$code])) {
            return $this->accountCache[$code];
        }
        $id = App::db()->value('SELECT id FROM accounts WHERE code = ? AND is_active = 1', [$code]);
        if (!$id) {
            throw new RuntimeException('حساب سیستم یافت نشد: ' . $code);
        }
        return $this->accountCache[$code] = (int) $id;
    }

    /**
     * ثبت قطعی سند تراز. هر سطر: account_code|account_id، debit، credit، party_id، description.
     */
    public function post(string $eventKey, string $date, string $description, string $sourceType, ?int $sourceId, array $lines, ?int $reversalOf = null): int
    {
        $db = App::db();
        $existing = $db->value('SELECT id FROM journal_entries WHERE event_key = ?', [$eventKey]);
        if ($existing) {
            return (int) $existing;
        }
        if (count($lines) < 2) {
            throw new InvalidArgumentException('سند حسابداری باید دست‌کم دو سطر داشته باشد.');
        }
        $debit = 0;
        $credit = 0;
        foreach ($lines as $line) {
            $lineDebit = (int) ($line['debit'] ?? 0);
            $lineCredit = (int) ($line['credit'] ?? 0);
            if ($lineDebit < 0 || $lineCredit < 0 || ($lineDebit > 0 && $lineCredit > 0) || ($lineDebit === 0 && $lineCredit === 0)) {
                throw new InvalidArgumentException('سطر سند حسابداری نامعتبر است.');
            }
            if (empty($line['account_id']) && empty($line['account_code'])) {
                throw new InvalidArgumentException('حساب سطر سند مشخص نشده است.');
            }
            $debit += $lineDebit;
            $credit += $lineCredit;
        }
        if ($debit <= 0 || $debit !== $credit) {
            throw new InvalidArgumentException('سند حسابداری تراز نیست.');
        }
        $entryId = $db->insert('journal_entries', [
            'number' => (new SequenceService())->next('journal', $date),
            'event_key' => $eventKey,
            'entry_date' => $date,
            'description' => mb_substr($description, 0, 500),
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'status' => 'posted',
            'reversal_of' => $reversalOf,
            'posted_at' => now(),
            'created_by' => Auth::id(),
            'created_at' => now(),
        ]);
        foreach ($lines as $line) {
            $db->insert('journal_lines', [
                'journal_entry_id' => $entryId,
                'account_id' => (int) ($line['account_id'] ?? $this->accountId($line['account_code'])),
                'party_id' => $line['party_id'] ?? null,
                'debit' => (int) ($line['debit'] ?? 0),
                'credit' => (int) ($line['credit'] ?? 0),
                'description' => isset($line['description']) ? mb_substr($line['description'], 0, 255) : null,
            ]);
        }
        return $entryId;
    }

    public function reverse(int $entryId, string $eventKey, string $reason, ?string $date = null): int
    {
        $db = App::db();
        $existing = $db->value('SELECT id FROM journal_entries WHERE event_key = ?', [$eventKey]);
        if ($existing) {
            return (int) $existing;
        }
        $entry = $db->one('SELECT * FROM journal_entries WHERE id = ?', [$entryId]);
        if (!$entry) {
            throw new RuntimeException('سند حسابداری یافت نشد.');
        }
        $lines = $db->select('SELECT * FROM journal_lines WHERE journal_entry_id = ?', [$entryId]);
        $reverseLines = [];
        foreach ($lines as $line) {
            $reverseLines[] = [
                'account_id' => $line['account_id'], 'party_id' => $line['party_id'],
                'debit' => $line['credit'], 'credit' => $line['debit'],
                'description' => 'برگشت: ' . ($line['description'] ?? ''),
            ];
        }
        $reversalId = $this->post($eventKey, $date ?: today(), $reason, $entry['source_type'], (int) $entry['source_id'], $reverseLines, $entryId);
        $db->update('journal_entries', ['status' => 'reversed'], 'id = ?', [$entryId]);
        return $reversalId;
    }

    public function partyBalance(int $partyId, string $accountCode = '1201'): int
    {
        return (int) App::db()->value(
            'SELECT COALESCE(SUM(jl.debit - jl.credit), 0) FROM journal_lines jl
             JOIN journal_entries je ON je.id = jl.journal_entry_id
             JOIN accounts a ON a.id = jl.account_id
             WHERE jl.party_id = ? AND a.code = ? AND je.status IN ("posted","reversed")',
            [$partyId, $accountCode]
        );
    }

    public function accountBalance(int $accountId, ?string $from = null, ?string $to = null): int
    {
        $sql = 'SELECT COALESCE(SUM(jl.debit - jl.credit),0) FROM journal_lines jl JOIN journal_entries je ON je.id = jl.journal_entry_id WHERE jl.account_id = ? AND je.status IN ("posted","reversed")';
        $params = [$accountId];
        if ($from) { $sql .= ' AND je.entry_date >= ?'; $params[] = $from; }
        if ($to) { $sql .= ' AND je.entry_date <= ?'; $params[] = $to; }
        return (int) App::db()->value($sql, $params);
    }
}
