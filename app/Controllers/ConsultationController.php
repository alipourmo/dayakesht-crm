<?php
namespace Dayakesht\Controllers;

use Dayakesht\Services\ConsultationService;
use Dayakesht\Services\ConsultationFollowupService;
use Dayakesht\Services\ConsultationAttachmentService;
use Dayakesht\Services\ConsultationTimelineService;
use Dayakesht\Services\ConsultationSampleService;
use Dayakesht\Services\LaboratoryRequestService;
use Dayakesht\Services\LaboratoryResultService;
use Dayakesht\Services\LaboratoryDeliveryService;
use Dayakesht\Services\LaboratoryResultAttachmentService;
use Dayakesht\Services\LaboratoryResultReviewService;
use Dayakesht\Services\AttachmentUploadException;
use InvalidArgumentException;

final class ConsultationController extends Controller
{
    public function index(): void
    {
        $search = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        if ($status !== '' && !isset(ConsultationService::STATUSES[$status])) $status = '';
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]) ?: 1;
        $result = (new ConsultationService())->listCases($search, $status, $page);
        $this->view('consultations/index', ['title' => 'پرونده‌های مشاوره', 'result' => $result, 'cases' => $result['rows']]);
    }

    public function samplesIndex(): void
    {
        if (!\Dayakesht\Core\Auth::can('samples.view')) {
            http_response_code(403);
            $this->view('errors/403', ['title' => 'عدم دسترسی']);
            return;
        }
        $search = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
        $type = is_string($_GET['type'] ?? null) ? $_GET['type'] : '';
        if ($type !== '' && !isset(ConsultationSampleService::TYPES[$type])) $type = '';
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]) ?: 1;
        $result = (new ConsultationSampleService())->search($search, $type, $page);
        $this->view('consultations/samples', ['title' => 'نمونه‌ها', 'result' => $result]);
    }

    public function laboratoryRequests(): void
    {
        if (!\Dayakesht\Core\Auth::can('samples.view') || !\Dayakesht\Core\Auth::can('lab_requests.view')) {
            http_response_code(403);
            $this->view('errors/403', ['title' => 'عدم دسترسی']);
            return;
        }
        $search = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]) ?: 1;
        $result = (new LaboratoryRequestService())->search($search, $page);
        $this->view('consultations/laboratory_requests', ['title' => 'درخواست‌های آزمایش', 'result' => $result]);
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

    public function reviewLabResult(int $id, int $result): void
    {
        try {
            (new LaboratoryResultReviewService())->review($id, $result, (string) ($_POST['note'] ?? ''));
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('بررسی داخلی نتیجه ثبت شد.', 'consultations/' . $id);
    }

    public function uploadLabResultAttachment(int $id, int $result): void
    {
        try {
            (new LaboratoryResultAttachmentService())->upload($id, $result, $_FILES['attachment'] ?? []);
        } catch (InvalidArgumentException|\DomainException|AttachmentUploadException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('فایل نتیجه ثبت شد.', 'consultations/' . $id);
    }

    public function correctLabDelivery(int $id): void
    {
        try {
            (new LaboratoryDeliveryService())->correct($id, $_POST['delivery_id'] ?? null, (string) ($_POST['delivered_on'] ?? ''), (string) ($_POST['recipient_name'] ?? ''), (string) ($_POST['reason'] ?? ''), $_POST['expected_correction_id'] ?? null);
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('اصلاحیه تحویل ثبت شد.', 'consultations/' . $id);
    }

    public function createLabDelivery(int $id): void
    {
        try {
            (new LaboratoryDeliveryService())->create($id, $_POST['laboratory_request_id'] ?? null, (string) ($_POST['delivered_on'] ?? ''), (string) ($_POST['recipient_name'] ?? ''));
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('تحویل نمونه ثبت شد.', 'consultations/' . $id);
    }

    public function createLabResult(int $id): void
    {
        try {
            (new LaboratoryResultService())->create($id, $_POST['laboratory_request_id'] ?? null, (string) ($_POST['entry_type'] ?? ''), $_POST['corrects_result_id'] ?? null, (string) ($_POST['reported_on'] ?? ''), (string) ($_POST['result_text'] ?? ''));
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('نتیجه یا اصلاحیه ثبت شد.', 'consultations/' . $id);
    }

    public function createLabRequest(int $id): void
    {
        try {
            (new LaboratoryRequestService())->create($id, $_POST['sample_id'] ?? null, $_POST['laboratory_party_id'] ?? null, (string) ($_POST['requested_tests'] ?? ''), (string) ($_POST['requested_on'] ?? ''));
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('درخواست آزمایش ثبت شد.', 'consultations/' . $id);
    }

    public function createSample(int $id): void
    {
        try {
            (new ConsultationSampleService())->create($id, (string) ($_POST['sample_type'] ?? ''), (string) ($_POST['description'] ?? ''), (string) ($_POST['collected_on'] ?? ''));
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('نمونه ثبت شد.', 'consultations/' . $id);
    }

    public function uploadAttachment(int $id): void
    {
        try {
            (new ConsultationAttachmentService())->upload($id, $_FILES['attachment'] ?? []);
        } catch (InvalidArgumentException|\DomainException|AttachmentUploadException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('پیوست پرونده ثبت شد.', 'consultations/' . $id);
    }

    public function followupsIndex(): void
    {
        if (!\Dayakesht\Core\Auth::can('consultations.manage_followups')) {
            http_response_code(403);
            $this->view('errors/403', ['title' => 'عدم دسترسی']);
            return;
        }
        $search = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'open';
        if ($status !== '' && !isset(ConsultationFollowupService::STATUSES[$status])) $status = 'open';
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]) ?: 1;
        $result = (new ConsultationFollowupService())->search($search, $status, $page);
        $this->view('consultations/followups_index', ['title' => 'مدیریت پیگیری‌ها', 'result' => $result]);
    }

    public function myFollowups(): void
    {
        $this->view('consultations/followups', ['title' => 'پیگیری‌های من', 'followups' => (new ConsultationFollowupService())->myOpenFollowups()]);
    }

    public function createFollowup(int $id): void
    {
        try {
            (new ConsultationFollowupService())->create($id, (string) ($_POST['description'] ?? ''), (string) ($_POST['due_on'] ?? ''), $_POST['assigned_user_id'] ?? null);
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('پیگیری ثبت شد.', 'consultations/' . $id);
    }

    public function finishFollowup(int $id, int $followup): void
    {
        try {
            (new ConsultationFollowupService())->finish($id, $followup, (string) ($_POST['status'] ?? ''));
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('وضعیت پیگیری ثبت شد.', 'consultations/' . $id);
    }

    public function updateDetails(int $id): void
    {
        try {
            (new ConsultationService())->updateDetails($id, $_POST);
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('اطلاعات پرونده به‌روزرسانی شد.', 'consultations/' . $id);
    }

    public function addNote(int $id): void
    {
        try {
            (new ConsultationService())->addNote($id, (string) ($_POST['note_type'] ?? ''), (string) ($_POST['body'] ?? ''), isset($_POST['is_internal']));
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('بررسی یا پیگیری ثبت شد.', 'consultations/' . $id);
    }

    public function assign(int $id): void
    {
        $raw = (string) ($_POST['assigned_user_id'] ?? '');
        $assignee = $raw === '' ? null : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($assignee === false) $this->fail('کارشناس انتخاب‌شده معتبر نیست.', 'consultations/' . $id);
        try {
            (new ConsultationService())->assign($id, $assignee);
        } catch (InvalidArgumentException|\DomainException $e) {
            $this->fail($e->getMessage(), 'consultations/' . $id);
        }
        $this->success('کارشناس پرونده به‌روزرسانی شد.', 'consultations/' . $id);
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
        $case = $this->db()->one('SELECT c.*, p.display_name party_name, f.name farm_name, u.name assignee_name FROM consultations c JOIN parties p ON p.id = c.party_id LEFT JOIN farms f ON f.id = c.farm_id LEFT JOIN users u ON u.id = c.assigned_user_id WHERE c.id = ?', [$id]);
        if (!$case) { http_response_code(404); $this->view('errors/404', ['title' => 'صفحه یافت نشد']); return; }
        $history = $this->db()->select('SELECT h.*, u.name user_name FROM consultation_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.consultation_id = ? ORDER BY h.created_at DESC, h.id DESC', [$id]);
        $assignees = [];
        if (\Dayakesht\Core\Auth::can('consultations.assign') || \Dayakesht\Core\Auth::can('consultations.manage_followups')) {
            $assignees = $this->db()->select("SELECT u.id, u.name FROM users u WHERE u.is_active = 1 AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE ur.user_id = u.id AND p.code IN ('*', 'consultations.view')) ORDER BY u.name");
        }
        $assignments = $this->db()->select('SELECT h.*, a.name from_name, b.name to_name, u.name actor_name FROM consultation_assignment_history h LEFT JOIN users a ON a.id = h.from_user_id LEFT JOIN users b ON b.id = h.to_user_id LEFT JOIN users u ON u.id = h.changed_by WHERE h.consultation_id = ? ORDER BY h.id DESC', [$id]);
        $notes = (new ConsultationService())->notes($id);
        $followups = $this->db()->select('SELECT f.*, u.name assignee_name FROM consultation_followups f JOIN users u ON u.id = f.assigned_user_id WHERE f.consultation_id = ? ORDER BY f.id DESC', [$id]);
        $attachments = $this->db()->select('SELECT id, original_name, size, created_at FROM attachments WHERE entity_type = ? AND entity_id = ? ORDER BY id DESC', ['consultation', $id]);
        $timeline = (new ConsultationTimelineService())->events($id);
        $samples = \Dayakesht\Core\Auth::can('samples.view') ? (new ConsultationSampleService())->listForCase($id) : null;
        $labRequests = $samples !== null && \Dayakesht\Core\Auth::can('lab_requests.view') ? (new LaboratoryRequestService())->listForCase($id) : null;
        $laboratories = [];
        if ($labRequests !== null && \Dayakesht\Core\Auth::can('lab_requests.create')) {
            $laboratories = $this->db()->select("SELECT p.id, p.display_name FROM parties p JOIN party_roles pr ON pr.party_id = p.id AND pr.role_code = 'laboratory' WHERE p.is_active = 1 ORDER BY p.display_name");
        }
        $labResults = $labRequests !== null && \Dayakesht\Core\Auth::can('lab_results.view') ? (new LaboratoryResultService())->listForCase($id) : null;
        $labDeliveries = $labRequests !== null && \Dayakesht\Core\Auth::can('lab_deliveries.view') ? (new LaboratoryDeliveryService())->listForCase($id) : null;
        $deliveryCorrections = $labDeliveries !== null ? (new LaboratoryDeliveryService())->correctionsForCase($id) : null;
        $resultAttachments = $labResults !== null ? (new LaboratoryResultAttachmentService())->listForCase($id) : null;
        $resultReviews = $labResults !== null ? (new LaboratoryResultReviewService())->listForCase($id) : null;
        $this->view('consultations/show', ['title' => $case['title'], 'case' => $case, 'history' => $history, 'assignees' => $assignees, 'assignments' => $assignments, 'notes' => $notes, 'followups' => $followups, 'attachments' => $attachments, 'timeline' => $timeline, 'samples' => $samples, 'labRequests' => $labRequests, 'laboratories' => $laboratories, 'labResults' => $labResults, 'labDeliveries' => $labDeliveries, 'deliveryCorrections' => $deliveryCorrections, 'resultAttachments' => $resultAttachments, 'resultReviews' => $resultReviews]);
    }
}
