<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use Dayakesht\Services\AuditService;
use Dayakesht\Services\LedgerService;

final class PartyController extends Controller
{
    private const ROLES = [
        'customer' => 'مشتری', 'farmer' => 'کشاورز', 'store' => 'فروشگاه',
        'distributor' => 'توزیع‌کننده', 'supplier' => 'تأمین‌کننده',
        'sales_partner' => 'همکار پورسانتی', 'expert' => 'کارشناس',
        'service_provider' => 'ارائه‌دهنده خدمات', 'laboratory' => 'آزمایشگاه',
    ];

    public function index(): void
    {
        $db = $this->db();
        $q = trim((string) ($_GET['q'] ?? ''));
        $role = (string) ($_GET['role'] ?? '');
        $where = ['1=1'];
        $params = [];
        if ($q !== '') {
            $where[] = '(p.display_name LIKE ? OR p.mobile LIKE ? OR p.phone LIKE ? OR p.national_id LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
        }
        if ($role !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM party_roles x WHERE x.party_id=p.id AND x.role_code=?)';
            $params[] = $role;
        }
        $whereSql = implode(' AND ', $where);
        $total = (int) $db->value("SELECT COUNT(*) FROM parties p WHERE $whereSql", $params);
        $meta = paginate_meta($total, (int) ($_GET['page'] ?? 1), (int) config('app.per_page', 25));
        $parties = $db->select("SELECT p.*, GROUP_CONCAT(pr.role_code) roles FROM parties p LEFT JOIN party_roles pr ON pr.party_id=p.id WHERE $whereSql GROUP BY p.id ORDER BY p.id DESC LIMIT {$meta['limit']} OFFSET {$meta['offset']}", $params);
        $this->view('parties/index', ['title' => 'اشخاص و CRM', 'parties' => $parties, 'roles' => self::ROLES, 'meta' => $meta, 'q' => $q, 'role' => $role]);
    }

    public function create(): void
    {
        $this->view('parties/form', ['title' => 'ثبت شخص جدید', 'party' => null, 'roles' => self::ROLES, 'priceLists' => $this->priceLists(), 'selectedRoles' => [], 'profiles' => []]);
    }

    public function store(): void
    {
        $data = $this->validated();
        try {
            $id = $this->db()->transaction(function ($db) use ($data) {
                $id = $db->insert('parties', $this->partyColumns($data) + ['created_by' => Auth::id(), 'created_at' => now()]);
                $this->syncRoles($id, $data['roles']);
                $this->syncProfiles($id, $data);
                return $id;
            });
        } catch (\InvalidArgumentException|\OverflowException $e) { $this->fail($e->getMessage(), 'parties/create'); }
        (new AuditService())->log('create', 'party', $id, null, $data, 'ایجاد شخص');
        $this->success('شخص با موفقیت ثبت شد.', 'parties/' . $id);
    }

    public function show(int $id)
    {
        $db = $this->db();
        $party = $db->one('SELECT * FROM parties WHERE id=?', [$id]);
        if (!$party) { http_response_code(404); $this->view('errors/404', ['title' => 'یافت نشد']); return; }
        $ledger = new LedgerService();
        $invoices = $db->select('SELECT * FROM invoices WHERE party_id=? ORDER BY id DESC LIMIT 20', [$id]);
        $payments = $db->select('SELECT * FROM payments WHERE party_id=? ORDER BY id DESC LIMIT 20', [$id]);
        $checks = $db->select('SELECT * FROM checks WHERE party_id=? ORDER BY due_date DESC LIMIT 20', [$id]);
        $farms = $db->select('SELECT * FROM farms WHERE party_id=? ORDER BY id DESC', [$id]);
        $notes = $db->select('SELECT n.*, u.name user_name FROM party_notes n LEFT JOIN users u ON u.id=n.created_by WHERE party_id=? ORDER BY n.id DESC', [$id]);
        $activities = $db->select('SELECT * FROM audit_logs WHERE entity_type="party" AND entity_id=? ORDER BY id DESC LIMIT 30', [$id]);
        $commissions = $db->select('SELECT cc.*, i.number invoice_number FROM commission_calculations cc JOIN invoices i ON i.id=cc.invoice_id WHERE cc.partner_id=? ORDER BY cc.id DESC', [$id]);
        $this->view('parties/show', [
            'title' => $party['display_name'], 'party' => $party, 'roles' => self::ROLES,
            'roleCodes' => array_column($db->select('SELECT role_code FROM party_roles WHERE party_id=?', [$id]), 'role_code'),
            'customerProfile' => $db->one('SELECT * FROM customer_profiles WHERE party_id=?', [$id]),
            'partnerProfile' => $db->one('SELECT * FROM partner_profiles WHERE party_id=?', [$id]),
            'supplierProfile' => $db->one('SELECT * FROM supplier_profiles WHERE party_id=?', [$id]),
            'receivable' => $ledger->partyBalance($id, '1201'),
            'payable' => -$ledger->partyBalance($id, '2101'),
            'commissionPayable' => -$ledger->partyBalance($id, '2104'),
            'invoices' => $invoices, 'payments' => $payments, 'checks' => $checks, 'farms' => $farms,
            'notes' => $notes, 'activities' => $activities, 'commissions' => $commissions,
            'contacts' => $db->select('SELECT * FROM party_contacts WHERE party_id=?', [$id]),
            'addresses' => $db->select('SELECT * FROM party_addresses WHERE party_id=?', [$id]),
        ]);
    }

    public function edit(int $id)
    {
        $party = $this->db()->one('SELECT * FROM parties WHERE id=?', [$id]);
        if (!$party) redirect('parties');
        $profiles = [
            'customer' => $this->db()->one('SELECT * FROM customer_profiles WHERE party_id=?', [$id]),
            'partner' => $this->db()->one('SELECT * FROM partner_profiles WHERE party_id=?', [$id]),
            'supplier' => $this->db()->one('SELECT * FROM supplier_profiles WHERE party_id=?', [$id]),
        ];
        $this->view('parties/form', ['title' => 'ویرایش ' . $party['display_name'], 'party' => $party, 'roles' => self::ROLES, 'priceLists' => $this->priceLists(), 'selectedRoles' => array_column($this->db()->select('SELECT role_code FROM party_roles WHERE party_id=?', [$id]), 'role_code'), 'profiles' => $profiles]);
    }

    public function update(int $id): void
    {
        $data = $this->validated();
        $old = $this->db()->one('SELECT * FROM parties WHERE id=?', [$id]);
        try {
            $this->db()->transaction(function ($db) use ($id, $data) {
                $db->update('parties', $this->partyColumns($data) + ['updated_at' => now()], 'id=?', [$id]);
                $this->syncRoles($id, $data['roles']);
                $this->syncProfiles($id, $data);
            });
        } catch (\InvalidArgumentException|\OverflowException $e) { $this->fail($e->getMessage(), 'parties/' . $id . '/edit'); }
        (new AuditService())->log('update', 'party', $id, $old, $data, 'ویرایش شخص و نقش‌ها');
        $this->success('اطلاعات شخص به‌روزرسانی شد.', 'parties/' . $id);
    }

    public function toggle(int $id): void
    {
        $party = $this->db()->one('SELECT * FROM parties WHERE id=?', [$id]);
        $this->db()->update('parties', ['is_active' => $party['is_active'] ? 0 : 1, 'updated_at' => now()], 'id=?', [$id]);
        (new AuditService())->log($party['is_active'] ? 'deactivate' : 'activate', 'party', $id, null, null, 'تغییر وضعیت شخص');
        $this->success('وضعیت شخص تغییر کرد.', 'parties/' . $id);
    }

    public function addNote(int $id): void
    {
        $body = trim((string) ($_POST['body'] ?? ''));
        if ($body !== '') {
            $this->db()->insert('party_notes', ['party_id' => $id, 'body' => $body, 'created_by' => Auth::id(), 'created_at' => now()]);
        }
        $this->success('یادداشت ثبت شد.', 'parties/' . $id);
    }

    public function addContact(int $id): void
    {
        $this->db()->insert('party_contacts', [
            'party_id' => $id, 'name' => trim((string) $_POST['name']), 'role_title' => $_POST['role_title'] ?: null,
            'mobile' => $_POST['mobile'] ?: null, 'phone' => $_POST['phone'] ?: null, 'email' => $_POST['email'] ?: null,
        ]);
        $this->success('شخص تماس اضافه شد.', 'parties/' . $id);
    }

    private function validated(): array
    {
        $data = $_POST;
        $data['roles'] = array_values(array_intersect(array_keys(self::ROLES), $data['roles'] ?? []));
        if (trim((string) ($data['name'] ?? '')) === '') {
            $_SESSION['_old'] = $data;
            $this->fail('نام شخص یا مجموعه الزامی است.', 'parties/create');
        }
        return $data;
    }

    private function partyColumns(array $data): array
    {
        return [
            'type' => ($data['type'] ?? 'person') === 'organization' ? 'organization' : 'person',
            'name' => trim($data['name']), 'family' => trim($data['family'] ?? '') ?: null,
            'mobile' => en_number($data['mobile'] ?? '') ?: null, 'phone' => en_number($data['phone'] ?? '') ?: null,
            'national_id' => en_number($data['national_id'] ?? '') ?: null, 'economic_code' => en_number($data['economic_code'] ?? '') ?: null,
            'province' => $data['province'] ?: null, 'city' => $data['city'] ?: null,
            'address' => $data['address'] ?: null, 'description' => $data['description'] ?: null,
        ];
    }

    private function syncRoles(int $partyId, array $roles): void
    {
        $db = $this->db();
        $db->execute('DELETE FROM party_roles WHERE party_id=?', [$partyId]);
        foreach ($roles as $role) {
            $db->insert('party_roles', ['party_id' => $partyId, 'role_code' => $role, 'created_at' => now()]);
        }
    }

    private function syncProfiles(int $partyId, array $data): void
    {
        $db = $this->db();
        $db->execute('DELETE FROM customer_profiles WHERE party_id=?', [$partyId]);
        $db->execute('DELETE FROM partner_profiles WHERE party_id=?', [$partyId]);
        $db->execute('DELETE FROM supplier_profiles WHERE party_id=?', [$partyId]);
        if (in_array('customer', $data['roles'], true) || in_array('store', $data['roles'], true) || in_array('distributor', $data['roles'], true)) {
            $db->insert('customer_profiles', [
                'party_id' => $partyId, 'customer_type' => $data['customer_type'] ?: null,
                'price_list_id' => $data['price_list_id'] ?: null, 'credit_limit' => to_rial($data['credit_limit'] ?? 0),
                'settlement_terms' => $data['settlement_terms'] ?: null, 'commercial_notes' => $data['commercial_notes'] ?: null,
                'updated_at' => now(),
            ]);
        }
        if (in_array('sales_partner', $data['roles'], true)) {
            $db->insert('partner_profiles', [
                'party_id' => $partyId, 'cooperation_type' => $data['cooperation_type'] ?: null,
                'starts_on' => date_only(\Dayakesht\Core\Jalali::parse($data['partner_starts_on'] ?? '')),
                'ends_on' => date_only(\Dayakesht\Core\Jalali::parse($data['partner_ends_on'] ?? '')),
                'contract_status' => $data['contract_status'] ?: 'active',
                'default_commission_policy' => ($data['default_commission_policy'] ?? 'collection') === 'invoice' ? 'invoice' : 'collection',
                'notes' => $data['partner_notes'] ?: null, 'updated_at' => now(),
            ]);
        }
        if (in_array('supplier', $data['roles'], true)) {
            $db->insert('supplier_profiles', [
                'party_id' => $partyId, 'supply_type' => $data['supply_type'] ?: null,
                'purchase_terms' => $data['purchase_terms'] ?: null, 'notes' => $data['supplier_notes'] ?: null,
                'updated_at' => now(),
            ]);
        }
    }

    private function priceLists(): array
    {
        return $this->db()->select('SELECT * FROM price_lists WHERE is_active=1 ORDER BY id');
    }
}
