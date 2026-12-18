<?php
namespace Dayakesht\Controllers;

use Dayakesht\Services\ConsultationService;
use InvalidArgumentException;

final class ConsultationController extends Controller
{
    public function index(): void
    {
        $rows = $this->db()->select('SELECT c.id, c.code, c.title, c.status, c.priority, c.created_at, p.display_name party_name FROM consultations c JOIN parties p ON p.id = c.party_id ORDER BY c.id DESC LIMIT 200');
        $this->view('consultations/index', ['title' => 'پرونده‌های مشاوره', 'cases' => $rows]);
    }

    public function create(): void
    {
        $this->view('consultations/create', [
            'title' => 'ثبت درخواست مشاوره',
            'parties' => $this->db()->select('SELECT id, display_name FROM parties WHERE is_active = 1 ORDER BY display_name'),
            'farms' => $this->db()->select('SELECT f.id, f.name, p.display_name owner_name FROM farms f JOIN parties p ON p.id = f.party_id WHERE f.is_active = 1 ORDER BY f.name'),
        ]);
    }

    public function store(): void
    {
        try {
            $id = (new ConsultationService())->create($_POST);
        } catch (InvalidArgumentException $e) {
            $this->fail($e->getMessage(), 'consultations/create');
        }
        $this->success('پرونده مشاوره ثبت شد.', 'consultations/' . $id);
    }

    public function changeStatus(int $id): void
    {
        try {
            (new ConsultationService())->changeStatus($id, (string) ($_POST['status'] ?? ''), (string) ($_POST['note'] ?? ''));
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('وضعیت پرونده به‌روزرسانی شد.', 'consultations/' . $id);
    }

    public function show(int $id): void
    {
        $case = $this->db()->one('SELECT c.*, p.display_name party_name, f.name farm_name FROM consultations c JOIN parties p ON p.id = c.party_id LEFT JOIN farms f ON f.id = c.farm_id WHERE c.id = ?', [$id]);
        if (!$case) { http_response_code(404); $this->view('errors/404', ['title' => 'صفحه یافت نشد']); return; }
        $history = $this->db()->select('SELECT h.*, u.name user_name FROM consultation_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.consultation_id = ? ORDER BY h.created_at DESC, h.id DESC', [$id]);
        $this->view('consultations/show', ['title' => $case['title'], 'case' => $case, 'history' => $history]);
    }
}
