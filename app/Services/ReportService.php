<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;

final class ReportService
{
    public function build(string $type, array $filters = []): array
    {
        $db = App::db();
        $from = $filters['from'] ?? date('Y-01-01');
        $to = $filters['to'] ?? today();
        return match ($type) {
            'sales' => $this->sales($db, $from, $to),
            'products' => $this->products($db, $from, $to),
            'customers' => $this->customers($db, $from, $to),
            'receivables' => $this->receivables($db),
            'payables' => $this->payables($db),
            'payments' => $this->payments($db, $from, $to),
            'party-ledger' => $this->partyLedger($db, (int) ($filters['party_id'] ?? 0), $from, $to),
            'commissions' => $this->commissions($db, $from, $to),
            'checks' => $this->checks($db, $from, $to),
            'expenses' => $this->expenses($db, $from, $to),
            'adjustments' => $this->adjustments($db, $from, $to),
            default => throw new \InvalidArgumentException('گزارش ناشناخته است.'),
        };
    }

    private function sales($db, $from, $to): array
    {
        $rows = $db->select("SELECT i.number, i.issue_date, p.display_name party, i.channel, i.grand_total, i.cost_total, (i.subtotal-i.discount_total-i.cost_total) profit, i.status FROM invoices i JOIN parties p ON p.id=i.party_id WHERE i.status<>'cancelled' AND i.issue_date BETWEEN ? AND ? ORDER BY i.issue_date,i.id", [$from,$to]);
        return $this->result('گزارش فروش', ['شماره','تاریخ','مشتری','کانال','مبلغ','بهای تمام‌شده','سود ناخالص','وضعیت'], $rows, ['مبلغ' => array_sum(array_column($rows,'grand_total')), 'سود' => array_sum(array_column($rows,'profit'))], ['grand_total','cost_total','profit']);
    }

    private function products($db, $from, $to): array
    {
        $rows = $db->select("SELECT ii.title, SUM(ii.quantity) quantity, SUM(ii.line_total) sales, SUM(ii.quantity*ii.cost_price) cost, SUM(ii.line_total-ii.quantity*ii.cost_price) profit FROM invoice_items ii JOIN invoices i ON i.id=ii.invoice_id WHERE i.status IN ('issued','partial','paid') AND i.issue_date BETWEEN ? AND ? GROUP BY ii.title ORDER BY sales DESC", [$from,$to]);
        return $this->result('فروش به تفکیک محصول', ['محصول/شرح','تعداد','فروش','بهای تمام‌شده','سود'], $rows, ['فروش' => array_sum(array_column($rows,'sales'))], ['sales','cost','profit']);
    }

    private function customers($db, $from, $to): array
    {
        $rows = $db->select("SELECT p.display_name party, COUNT(i.id) invoices, SUM(i.grand_total) sales FROM invoices i JOIN parties p ON p.id=i.party_id WHERE i.status IN ('issued','partial','paid') AND i.issue_date BETWEEN ? AND ? GROUP BY p.id,p.display_name ORDER BY sales DESC", [$from,$to]);
        return $this->result('فروش به تفکیک مشتری', ['مشتری','تعداد فاکتور','مبلغ فروش'], $rows, ['فروش' => array_sum(array_column($rows,'sales'))], ['sales']);
    }

    private function receivables($db): array
    {
        $rows = $db->select("SELECT p.display_name party, i.number, i.issue_date, i.due_date, i.grand_total,
            (i.grand_total-COALESCE(pa.allocated,0)-COALESCE(cn.credited,0)) due
            FROM invoices i JOIN parties p ON p.id=i.party_id
            LEFT JOIN (SELECT pa.invoice_id,SUM(pa.amount) allocated FROM payment_allocations pa JOIN payments pay ON pay.id=pa.payment_id AND pay.status='posted' GROUP BY pa.invoice_id) pa ON pa.invoice_id=i.id
            LEFT JOIN (SELECT invoice_id,SUM(amount) credited FROM credit_notes GROUP BY invoice_id) cn ON cn.invoice_id=i.id
            WHERE i.status IN ('issued','partial') HAVING due>0 ORDER BY i.due_date");
        return $this->result('حساب‌های دریافتنی', ['مشتری','فاکتور','تاریخ','سررسید','مبلغ','مانده'], $rows, ['مانده' => array_sum(array_column($rows,'due'))], ['grand_total','due']);
    }

    private function payables($db): array
    {
        $rows = $db->select("SELECT p.display_name party, a.code, a.name account, SUM(jl.credit-jl.debit) balance FROM journal_lines jl JOIN accounts a ON a.id=jl.account_id JOIN parties p ON p.id=jl.party_id JOIN journal_entries je ON je.id=jl.journal_entry_id AND je.status IN ('posted','reversed') WHERE a.code IN ('2101','2102','2104') GROUP BY p.id,p.display_name,a.code,a.name HAVING balance>0 ORDER BY balance DESC");
        return $this->result('حساب‌های پرداختنی', ['شخص','کد حساب','حساب','مانده'], $rows, ['مانده' => array_sum(array_column($rows,'balance'))], ['balance']);
    }

    private function payments($db, $from, $to): array
    {
        $rows = $db->select("SELECT p.number,p.type,party.display_name party,p.payment_date,p.method,p.amount,p.status,p.tracking_number FROM payments p JOIN parties party ON party.id=p.party_id WHERE DATE(p.payment_date) BETWEEN ? AND ? ORDER BY p.payment_date,p.id", [$from,$to]);
        return $this->result('گزارش دریافت‌ها و پرداخت‌ها', ['شماره','نوع','شخص','تاریخ','روش','مبلغ','وضعیت','پیگیری'], $rows, ['مبلغ' => array_sum(array_column($rows,'amount'))], ['amount']);
    }

    private function partyLedger($db, int $partyId, $from, $to): array
    {
        if (!$partyId) return $this->result('دفتر حساب شخص', ['تاریخ','سند','حساب','شرح','بدهکار','بستانکار'], [], []);
        $rows = $db->select('SELECT je.entry_date,je.number,a.code,a.name account,jl.description,jl.debit,jl.credit FROM journal_lines jl JOIN journal_entries je ON je.id=jl.journal_entry_id JOIN accounts a ON a.id=jl.account_id WHERE jl.party_id=? AND je.status IN ("posted","reversed") AND je.entry_date BETWEEN ? AND ? ORDER BY je.entry_date,jl.id', [$partyId,$from,$to]);
        return $this->result('دفتر حساب شخص', ['تاریخ','سند','کد','حساب','شرح','بدهکار','بستانکار'], $rows, ['بدهکار' => array_sum(array_column($rows,'debit')), 'بستانکار' => array_sum(array_column($rows,'credit'))], ['debit','credit']);
    }

    private function commissions($db, $from, $to): array
    {
        $rows = $db->select("SELECT p.display_name partner,i.number invoice,cc.basis_amount,cc.gross_profit,cc.accrued_amount,cc.adjusted_amount,cc.eligible_amount,cc.paid_amount,cc.policy,cc.status FROM commission_calculations cc JOIN parties p ON p.id=cc.partner_id JOIN invoices i ON i.id=cc.invoice_id WHERE DATE(cc.created_at) BETWEEN ? AND ? ORDER BY cc.id", [$from,$to]);
        return $this->result('گزارش پورسانت', ['همکار','فاکتور','مبنا','سود','پورسانت','اصلاح','واجد پرداخت','پرداخت‌شده','سیاست','وضعیت'], $rows, ['پورسانت' => array_sum(array_column($rows,'accrued_amount')), 'پرداخت‌شده' => array_sum(array_column($rows,'paid_amount'))], ['basis_amount','gross_profit','accrued_amount','adjusted_amount','eligible_amount','paid_amount']);
    }

    private function checks($db, $from, $to): array
    {
        $rows = $db->select('SELECT c.type,c.number,c.sayad_id,p.display_name party,c.bank,c.due_date,c.amount,c.status FROM checks c JOIN parties p ON p.id=c.party_id WHERE c.due_date BETWEEN ? AND ? ORDER BY c.due_date', [$from,$to]);
        return $this->result('گزارش چک‌ها', ['نوع','شماره','صیادی','شخص','بانک','سررسید','مبلغ','وضعیت'], $rows, ['مبلغ' => array_sum(array_column($rows,'amount'))], ['amount']);
    }

    private function expenses($db, $from, $to): array
    {
        $rows = $db->select('SELECT e.number,e.expense_date,e.title,c.name category,p.display_name party,e.amount,e.status FROM expenses e JOIN expense_categories c ON c.id=e.category_id LEFT JOIN parties p ON p.id=e.party_id WHERE e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date', [$from,$to]);
        return $this->result('گزارش هزینه‌ها', ['شماره','تاریخ','عنوان','دسته','شخص','مبلغ','وضعیت'], $rows, ['مبلغ' => array_sum(array_column($rows,'amount'))], ['amount']);
    }

    private function adjustments($db, $from, $to): array
    {
        $rows = $db->select('SELECT cn.number,cn.created_at,i.number invoice,p.display_name party,cn.amount,cn.reason FROM credit_notes cn JOIN invoices i ON i.id=cn.invoice_id JOIN parties p ON p.id=i.party_id WHERE DATE(cn.created_at) BETWEEN ? AND ? ORDER BY cn.id', [$from,$to]);
        return $this->result('اسناد اصلاحی و برگشت از فروش', ['شماره','تاریخ','فاکتور','مشتری','مبلغ','دلیل'], $rows, ['مبلغ' => array_sum(array_column($rows,'amount'))], ['amount']);
    }

    private function result(string $title, array $columns, array $rows, array $totals, array $moneyColumns = []): array
    {
        return compact('title','columns','rows','totals','moneyColumns');
    }
}
