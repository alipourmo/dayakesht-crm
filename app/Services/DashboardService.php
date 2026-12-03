<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;

final class DashboardService
{
    public function metrics(?string $from = null, ?string $to = null): array
    {
        $db = App::db();
        $from ??= date('Y-m-01');
        $to ??= today();
        $salesToday = (int) $db->value("SELECT COALESCE(SUM(grand_total),0) FROM invoices WHERE status IN ('issued','partial','paid') AND issue_date = ?", [today()]);
        $salesRange = (int) $db->value("SELECT COALESCE(SUM(grand_total),0) FROM invoices WHERE status IN ('issued','partial','paid') AND issue_date BETWEEN ? AND ?", [$from, $to]);
        $invoiceCount = (int) $db->value("SELECT COUNT(*) FROM invoices WHERE status IN ('issued','partial','paid') AND issue_date BETWEEN ? AND ?", [$from, $to]);
        $activeCustomers = (int) $db->value("SELECT COUNT(DISTINCT p.id) FROM parties p JOIN party_roles pr ON pr.party_id = p.id WHERE pr.role_code = 'customer' AND p.is_active = 1");
        $receivables = (int) $db->value("SELECT COALESCE(SUM(i.grand_total - COALESCE(pa.allocated,0) - COALESCE(cn.credited,0)),0) FROM invoices i
            LEFT JOIN (SELECT pa.invoice_id, SUM(pa.amount) allocated FROM payment_allocations pa JOIN payments p ON p.id=pa.payment_id AND p.status='posted' GROUP BY pa.invoice_id) pa ON pa.invoice_id=i.id
            LEFT JOIN (SELECT invoice_id, SUM(amount) credited FROM credit_notes GROUP BY invoice_id) cn ON cn.invoice_id=i.id
            WHERE i.status IN ('issued','partial','paid')");
        $commissionPayable = (int) $db->value("SELECT COALESCE(SUM(jl.credit-jl.debit),0) FROM journal_lines jl JOIN accounts a ON a.id=jl.account_id JOIN journal_entries je ON je.id=jl.journal_entry_id WHERE a.code='2104' AND je.status IN ('posted','reversed')");
        $expenses = (int) $db->value("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE status='posted' AND expense_date BETWEEN ? AND ?", [$from, $to]);
        $grossProfit = (int) $db->value("SELECT COALESCE(SUM(subtotal-discount_total-cost_total),0) FROM invoices WHERE status IN ('issued','partial','paid') AND issue_date BETWEEN ? AND ?", [$from, $to]);
        $commissionCalculated = (int) $db->value('SELECT COALESCE(SUM(accrued_amount + adjusted_amount),0) FROM commission_calculations WHERE DATE(created_at) BETWEEN ? AND ?', [$from, $to]);
        $commissionEligible = (int) $db->value("SELECT COALESCE(SUM(eligible_amount-paid_amount),0) FROM commission_calculations WHERE status IN ('eligible','approved','paid') AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]);
        $commissionPaid = (int) $db->value("SELECT COALESCE(SUM(amount),0) FROM commission_payouts WHERE status='posted' AND DATE(posted_at) BETWEEN ? AND ?", [$from, $to]);
        $dueChecks = $db->select("SELECT * FROM checks WHERE status IN ('registered','pending') AND due_date <= DATE_ADD(?, INTERVAL 7 DAY) ORDER BY due_date LIMIT 10", [$to]);
        $unpaidInvoices = (int) $db->value("SELECT COUNT(*) FROM invoices WHERE status IN ('issued','partial')");
        return compact('from','to','salesToday','salesRange','invoiceCount','activeCustomers','receivables','commissionPayable','expenses','grossProfit','commissionCalculated','commissionEligible','commissionPaid','dueChecks','unpaidInvoices');
    }

    public function charts(string $from, string $to): array
    {
        $db = App::db();
        $trend = $db->select("SELECT issue_date label, SUM(grand_total) value FROM invoices WHERE status IN ('issued','partial','paid') AND issue_date BETWEEN ? AND ? GROUP BY issue_date ORDER BY issue_date", [$from, $to]);
        $channels = $db->select("SELECT channel label, SUM(grand_total) value FROM invoices WHERE status IN ('issued','partial','paid') AND issue_date BETWEEN ? AND ? GROUP BY channel", [$from, $to]);
        $products = $db->select("SELECT ii.title label, SUM(ii.line_total) value FROM invoice_items ii JOIN invoices i ON i.id=ii.invoice_id WHERE i.status IN ('issued','partial','paid') AND i.issue_date BETWEEN ? AND ? GROUP BY ii.title ORDER BY value DESC LIMIT 10", [$from, $to]);
        $customers = $db->select("SELECT p.display_name label, SUM(i.grand_total) value FROM invoices i JOIN parties p ON p.id=i.party_id WHERE i.status IN ('issued','partial','paid') AND i.issue_date BETWEEN ? AND ? GROUP BY p.id, p.display_name ORDER BY value DESC LIMIT 10", [$from, $to]);
        $partners = $db->select("SELECT p.display_name label, SUM(i.grand_total) value FROM invoices i JOIN parties p ON p.id=i.partner_id WHERE i.partner_id IS NOT NULL AND i.status IN ('issued','partial','paid') AND i.issue_date BETWEEN ? AND ? GROUP BY p.id, p.display_name ORDER BY value DESC LIMIT 10", [$from, $to]);
        $incomeExpense = $db->select("SELECT entry_date label, SUM(CASE WHEN a.type='income' THEN jl.credit-jl.debit ELSE 0 END) income, SUM(CASE WHEN a.type='expense' THEN jl.debit-jl.credit ELSE 0 END) expense FROM journal_lines jl JOIN accounts a ON a.id=jl.account_id JOIN journal_entries je ON je.id=jl.journal_entry_id WHERE je.status IN ('posted','reversed') AND je.entry_date BETWEEN ? AND ? GROUP BY entry_date ORDER BY entry_date", [$from, $to]);
        return compact('trend','channels','products','customers','partners','incomeExpense');
    }

    public function recentActivities(int $limit = 12): array
    {
        return App::db()->select('SELECT al.*, u.name user_name FROM audit_logs al LEFT JOIN users u ON u.id=al.user_id ORDER BY al.id DESC LIMIT ' . (int) $limit);
    }
}
