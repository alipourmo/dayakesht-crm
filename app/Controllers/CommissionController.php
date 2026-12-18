<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Jalali;
use Dayakesht\Services\AuditService;
use Dayakesht\Services\CommissionService;
use Throwable;

final class CommissionController extends Controller
{
    public function index(): void
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($_GET['partner_id'])) { $where[] = 'cc.partner_id=?'; $params[] = $_GET['partner_id']; }
        if (!empty($_GET['status'])) { $where[] = 'cc.status=?'; $params[] = $_GET['status']; }
        $whereSql = implode(' AND ', $where);
        $calculations = $this->db()->select("SELECT cc.*, i.number invoice_number, p.display_name partner_name FROM commission_calculations cc JOIN invoices i ON i.id=cc.invoice_id JOIN parties p ON p.id=cc.partner_id WHERE $whereSql ORDER BY cc.id DESC LIMIT 200", $params);
        $summary = $this->db()->one("SELECT COALESCE(SUM(accrued_amount+adjusted_amount),0) calculated, COALESCE(SUM(eligible_amount),0) eligible, COALESCE(SUM(paid_amount),0) paid FROM commission_calculations cc WHERE $whereSql", $params);
        $this->view('commissions/index', [
            'title' => 'پورسانت همکاران', 'calculations' => $calculations, 'summary' => $summary,
            'partners' => $this->partners(),
        ]);
    }

    public function show(int $id): void
    {
        $calculation = $this->db()->one('SELECT cc.*, i.number invoice_number, i.grand_total, p.display_name partner_name, r.name rule_name FROM commission_calculations cc JOIN invoices i ON i.id=cc.invoice_id JOIN parties p ON p.id=cc.partner_id LEFT JOIN commission_rules r ON r.id=cc.rule_id WHERE cc.id=?', [$id]);
        if (!$calculation) redirect('commissions');
        $this->view('commissions/show', [
            'title' => 'جزئیات پورسانت', 'calculation' => $calculation,
            'adjustments' => $this->db()->select('SELECT * FROM commission_adjustments WHERE calculation_id=? ORDER BY id', [$id]),
            'payouts' => $this->db()->select('SELECT cp.*, cpi.amount item_amount FROM commission_payout_items cpi JOIN commission_payouts cp ON cp.id=cpi.payout_id WHERE cpi.calculation_id=? ORDER BY cp.id', [$id]),
        ]);
    }

    public function rules(): void
    {
        $this->view('commissions/rules', [
            'title' => 'قواعد پورسانت', 'rules' => $this->db()->select('SELECT r.*, p.display_name partner_name, pr.name product_name, c.name category_name FROM commission_rules r LEFT JOIN parties p ON p.id=r.partner_id LEFT JOIN products pr ON pr.id=r.product_id LEFT JOIN product_categories c ON c.id=r.category_id ORDER BY r.priority DESC,r.id DESC'),
            'partners' => $this->partners(), 'products' => $this->db()->select('SELECT id,name FROM products ORDER BY name'),
            'categories' => $this->db()->select('SELECT id,name FROM product_categories ORDER BY name'),
        ]);
    }

    public function storeRule(): void
    {
        try { $data = $this->ruleData(); }
        catch (\InvalidArgumentException|\OverflowException $e) { $this->fail($e->getMessage(), 'commissions/rules'); }
        $id = $this->db()->insert('commission_rules', $data + ['created_by' => \Dayakesht\Core\Auth::id(), 'created_at' => now()]);
        (new AuditService())->log('create', 'commission_rule', $id, null, $data, 'ایجاد قاعده پورسانت');
        $this->success('قاعده پورسانت ذخیره شد.', 'commissions/rules');
    }

    public function updateRule(int $id): void
    {
        try { $data = $this->ruleData(); }
        catch (\InvalidArgumentException|\OverflowException $e) { $this->fail($e->getMessage(), 'commissions/rules'); }
        $old = $this->db()->one('SELECT * FROM commission_rules WHERE id=?', [$id]);
        $this->db()->update('commission_rules', $data + ['updated_at' => now()], 'id=?', [$id]);
        (new AuditService())->log('update', 'commission_rule', $id, $old, $data, 'ویرایش قاعده پورسانت');
        $this->success('قاعده به‌روزرسانی شد؛ محاسبات قبلی تغییر نمی‌کنند.', 'commissions/rules');
    }

    public function toggleRule(int $id): void
    {
        $rule = $this->db()->one('SELECT * FROM commission_rules WHERE id=?', [$id]);
        $this->db()->update('commission_rules', ['is_active' => $rule['is_active'] ? 0 : 1], 'id=?', [$id]);
        $this->success('وضعیت قاعده تغییر کرد.', 'commissions/rules');
    }

    public function payoutCreate(): void
    {
        $service = new CommissionService();
        $partners = $this->partners();
        foreach ($partners as &$partner) $partner['available'] = $service->availableForPartner((int) $partner['id']);
        unset($partner);
        $this->view('commissions/payout', ['title' => 'پرداخت پورسانت', 'partners' => $partners]);
    }

    public function payoutStore(): void
    {
        try {
            $id = (new CommissionService())->payout((int) $_POST['partner_id'], to_rial($_POST['amount'] ?? 0), [
                'method' => $_POST['method'] ?? 'bank_transfer', 'payment_date' => Jalali::parse($_POST['payment_date'] ?? '') ?: now(),
                'tracking_number' => $_POST['tracking_number'] ?? null, 'notes' => $_POST['notes'] ?? null,
            ]);
            (new AuditService())->log('payout', 'commission_payout', $id, null, null, 'پرداخت پورسانت');
            $this->success('پورسانت پرداخت و سند حسابداری ثبت شد.', 'commissions');
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'commissions/payout');
        }
    }

    private function ruleData(): array
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        $type = $_POST['calculation_type'] ?? 'percent_sales';
        if ($name === '') $this->fail('نام قاعده الزامی است.', 'commissions/rules');
        $fixed = to_rial($_POST['fixed_amount'] ?? 0);
        if ($fixed < 0) throw new \InvalidArgumentException('مبلغ ثابت پورسانت نمی‌تواند منفی باشد.');
        return [
            'name' => $name, 'partner_id' => $_POST['partner_id'] ?: null, 'product_id' => $_POST['product_id'] ?: null,
            'category_id' => $_POST['category_id'] ?: null, 'channel' => $_POST['channel'] ?: null,
            'calculation_type' => $type, 'rate' => \Dayakesht\Services\ExactRialMath::commissionRate(en_number((string) ($_POST['rate'] ?? '0'))),
            'fixed_amount' => $fixed,
            'min_amount' => $_POST['min_amount'] !== '' ? to_rial($_POST['min_amount']) : null,
            'max_amount' => $_POST['max_amount'] !== '' ? to_rial($_POST['max_amount']) : null,
            'threshold_amount' => to_rial($_POST['threshold_amount'] ?? 0), 'priority' => (int) en_number($_POST['priority'] ?? 100),
            'starts_on' => date_only(Jalali::parse($_POST['starts_on'] ?? '')) ?: today(),
            'ends_on' => date_only(Jalali::parse($_POST['ends_on'] ?? '')),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
    }

    private function partners(): array
    {
        return $this->db()->select("SELECT p.id,p.display_name FROM parties p JOIN party_roles pr ON pr.party_id=p.id WHERE pr.role_code='sales_partner' AND p.is_active=1 ORDER BY p.display_name");
    }
}
