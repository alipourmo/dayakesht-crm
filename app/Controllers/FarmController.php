<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use Dayakesht\Services\AttachmentService;
use Dayakesht\Services\AuditService;

final class FarmController extends Controller
{
    public function index(): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $params = [];
        $where = '1=1';
        if ($q !== '') {
            $where = '(f.name LIKE ? OR p.display_name LIKE ? OR f.city LIKE ? OR f.crop_type LIKE ?)';
            $params = ["%$q%", "%$q%", "%$q%", "%$q%"];
        }
        $farms = $this->db()->select("SELECT f.*, p.display_name owner_name FROM farms f JOIN parties p ON p.id=f.party_id WHERE $where ORDER BY f.id DESC LIMIT 200", $params);
        $this->view('farms/index', ['title' => 'مزارع', 'farms' => $farms, 'q' => $q]);
    }

    public function create(): void
    {
        $this->view('farms/form', ['title' => 'ثبت مزرعه', 'farm' => null, 'parties' => $this->parties(), 'selectedParty' => (int) ($_GET['party_id'] ?? 0)]);
    }

    public function store(): void
    {
        $data = $this->formData();
        $id = $this->db()->insert('farms', $data + ['created_by' => Auth::id(), 'created_at' => now()]);
        (new AuditService())->log('create', 'farm', $id, null, $data, 'ثبت مزرعه');
        $this->success('مزرعه ثبت شد.', 'farms/' . $id);
    }

    public function show(int $id): void
    {
        $farm = $this->db()->one('SELECT f.*, p.display_name owner_name FROM farms f JOIN parties p ON p.id=f.party_id WHERE f.id=?', [$id]);
        if (!$farm) redirect('farms');
        $this->view('farms/show', [
            'title' => $farm['name'], 'farm' => $farm,
            'activities' => $this->db()->select('SELECT fa.*, u.name user_name FROM farm_activities fa LEFT JOIN users u ON u.id=fa.created_by WHERE farm_id=? ORDER BY activity_date DESC, id DESC', [$id]),
            'visits' => $this->db()->select('SELECT fv.*, p.display_name expert_name FROM farm_visits fv LEFT JOIN parties p ON p.id=fv.expert_id WHERE farm_id=? ORDER BY visit_date DESC', [$id]),
            'attachments' => $this->db()->select("SELECT * FROM attachments WHERE (entity_type='farm' AND entity_id=?) OR (entity_type='farm_activity' AND entity_id IN (SELECT id FROM farm_activities WHERE farm_id=?)) ORDER BY id DESC", [$id, $id]),
            'experts' => $this->db()->select("SELECT p.id, p.display_name FROM parties p JOIN party_roles pr ON pr.party_id=p.id WHERE pr.role_code IN ('expert','service_provider') ORDER BY p.display_name"),
        ]);
    }

    public function edit(int $id): void
    {
        $farm = $this->db()->one('SELECT * FROM farms WHERE id=?', [$id]);
        if (!$farm) redirect('farms');
        $this->view('farms/form', ['title' => 'ویرایش مزرعه', 'farm' => $farm, 'parties' => $this->parties(), 'selectedParty' => $farm['party_id']]);
    }

    public function update(int $id): void
    {
        $data = $this->formData();
        $this->db()->update('farms', $data + ['updated_at' => now()], 'id=?', [$id]);
        (new AuditService())->log('update', 'farm', $id, null, $data, 'ویرایش مزرعه');
        $this->success('اطلاعات مزرعه به‌روزرسانی شد.', 'farms/' . $id);
    }

    public function addActivity(int $id): void
    {
        $data = [
            'farm_id' => $id, 'activity_type' => $_POST['activity_type'] ?? 'visit',
            'activity_date' => date_only(Jalali::parse($_POST['activity_date'] ?? '')) ?: today(),
            'title' => trim((string) ($_POST['title'] ?? '')),
            'description' => $_POST['description'] ?: null, 'recommendation' => $_POST['recommendation'] ?: null,
            'created_by' => Auth::id(), 'created_at' => now(),
        ];
        if ($data['title'] === '') $this->fail('عنوان فعالیت الزامی است.', 'farms/' . $id);
        $activityId = $this->db()->transaction(function ($db) use ($data, $id) {
            $activityId = $db->insert('farm_activities', $data);
            if (!empty($_FILES['attachment'])) {
                (new AttachmentService())->store($_FILES['attachment'], 'farm_activity', $activityId);
            }
            if ($data['activity_type'] === 'visit') {
                $db->insert('farm_visits', [
                    'farm_id' => $id, 'activity_id' => $activityId, 'expert_id' => $_POST['expert_id'] ?: null,
                    'visit_date' => $data['activity_date'], 'observations' => $data['description'],
                    'recommendation' => $data['recommendation'], 'next_visit_date' => date_only(Jalali::parse($_POST['next_visit_date'] ?? '')),
                    'created_by' => Auth::id(), 'created_at' => now(),
                ]);
            }
            return $activityId;
        });
        (new AuditService())->log('create', 'farm_activity', $activityId, null, $data, 'ثبت فعالیت مزرعه');
        $this->success('فعالیت مزرعه ثبت شد.', 'farms/' . $id);
    }

    private function formData(): array
    {
        if (empty($_POST['party_id']) || trim((string) ($_POST['name'] ?? '')) === '') {
            $this->fail('مالک و نام مزرعه الزامی است.', 'farms/create');
        }
        return [
            'party_id' => (int) $_POST['party_id'], 'name' => trim($_POST['name']),
            'province' => $_POST['province'] ?: null, 'city' => $_POST['city'] ?: null,
            'region' => $_POST['region'] ?: null, 'address' => $_POST['address'] ?: null,
            'latitude' => $_POST['latitude'] !== '' ? (float) en_number($_POST['latitude']) : null,
            'longitude' => $_POST['longitude'] !== '' ? (float) en_number($_POST['longitude']) : null,
            'area' => $_POST['area'] !== '' ? (float) en_number($_POST['area']) : null,
            'area_unit' => $_POST['area_unit'] ?: 'hectare', 'crop_type' => $_POST['crop_type'] ?: null,
            'variety' => $_POST['variety'] ?: null, 'tree_age' => $_POST['tree_age'] !== '' ? (int) en_number($_POST['tree_age']) : null,
            'tree_count' => $_POST['tree_count'] !== '' ? (int) en_number($_POST['tree_count']) : null,
            'irrigation_type' => $_POST['irrigation_type'] ?: null, 'description' => $_POST['description'] ?: null,
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
    }

    private function parties(): array
    {
        return $this->db()->select('SELECT id, display_name FROM parties WHERE is_active=1 ORDER BY display_name');
    }
}
