<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Jalali;
use Dayakesht\Services\AuditService;
use Dayakesht\Services\CheckService;
use Dayakesht\Services\PaymentService;
use Throwable;

final class CheckController extends Controller
{
    public function index(): void
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($_GET['type'])) { $where[] = 'c.type=?'; $params[] = $_GET['type']; }
        if (!empty($_GET['status'])) { $where[] = 'c.status=?'; $params[] = $_GET['status']; }
        if (!empty($_GET['due'])) { $where[] = "c.status IN ('registered','pending') AND c.due_date<=DATE_ADD(CURDATE(), INTERVAL 7 DAY)"; }
        if (!empty($_GET['q'])) { $where[] = '(c.number LIKE ? OR c.sayad_id LIKE ? OR p.display_name LIKE ?)'; array_push($params, '%'.$_GET['q'].'%', '%'.$_GET['q'].'%', '%'.$_GET['q'].'%'); }
        $checks = $this->db()->select('SELECT c.*, p.display_name party_name FROM checks c JOIN parties p ON p.id=c.party_id WHERE '.implode(' AND ',$where).' ORDER BY c.due_date LIMIT 250', $params);
        $this->view('checks/index', ['title' => 'مدیریت چک‌ها', 'checks' => $checks]);
    }

    public function create(): void
    {
        $this->view('checks/form', [
            'title' => 'ثبت چک', 'parties' => $this->db()->select('SELECT id,display_name FROM parties WHERE is_active=1 ORDER BY display_name'),
            'invoices' => $this->db()->select("SELECT id,number,party_id,grand_total FROM invoices WHERE status IN ('issued','partial') ORDER BY id DESC LIMIT 200"),
        ]);
    }

    public function store(): void
    {
        try {
            $type = ($_POST['type'] ?? 'received') === 'paid' ? 'paid' : 'received';
            $amount = to_rial($_POST['amount'] ?? 0);
            $dueDate = Jalali::parse($_POST['due_date'] ?? '');
            if ($amount <= 0 || !$dueDate) throw new \InvalidArgumentException('مبلغ و سررسید چک را صحیح وارد کنید.');
            $paymentData = [
                'party_id' => (int) $_POST['party_id'], 'amount' => $amount, 'method' => 'cheque',
                'payment_date' => Jalali::parse($_POST['issue_date'] ?? '') ?: now(),
                'tracking_number' => $_POST['number'] ?? null, 'notes' => $_POST['notes'] ?? null,
            ];
            $service = new PaymentService();
            if ($type === 'received') {
                $allocations = [];
                if (!empty($_POST['invoice_id'])) $allocations[(int) $_POST['invoice_id']] = $amount;
                $paymentId = $service->createReceipt($paymentData, $allocations);
            } else {
                $paymentId = $service->createPayment($paymentData);
            }
            $service->post($paymentId, [
                'number' => $_POST['number'], 'sayad_id' => $_POST['sayad_id'] ?: null,
                'issue_date' => date_only(Jalali::parse($_POST['issue_date'] ?? '')) ?: today(), 'due_date' => substr($dueDate, 0, 10),
                'bank' => $_POST['bank'] ?: null, 'branch' => $_POST['branch'] ?: null,
                'drawer' => $_POST['drawer'] ?: null, 'payee' => $_POST['payee'] ?: null,
            ]);
            $checkId = $this->db()->value('SELECT id FROM checks WHERE payment_id=?', [$paymentId]);
            (new AuditService())->log('create', 'check', (int) $checkId, null, null, 'ثبت چک');
            $this->success('چک ثبت و رویداد مالی آن ایجاد شد.', 'checks/' . $checkId);
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'checks/create');
        }
    }

    public function show(int $id): void
    {
        $check = $this->db()->one('SELECT c.*, p.display_name party_name, i.number invoice_number FROM checks c JOIN parties p ON p.id=c.party_id LEFT JOIN invoices i ON i.id=c.invoice_id WHERE c.id=?', [$id]);
        if (!$check) redirect('checks');
        $this->view('checks/show', [
            'title' => 'چک ' . $check['number'], 'check' => $check,
            'events' => $this->db()->select('SELECT ce.*, u.name user_name FROM check_events ce LEFT JOIN users u ON u.id=ce.created_by WHERE check_id=? ORDER BY ce.id DESC', [$id]),
            'parties' => $this->db()->select('SELECT id,display_name FROM parties WHERE is_active=1 ORDER BY display_name'),
            'bankAccounts' => $this->db()->select("SELECT id,code,name FROM accounts WHERE code IN ('1101','1102') ORDER BY code"),
        ]);
    }

    public function transition(int $id): void
    {
        try {
            $data = $_POST;
            $data['event_date'] = Jalali::parse($_POST['event_date'] ?? '') ?: today();
            (new CheckService())->transition($id, $_POST['to_status'] ?? '', $data);
            (new AuditService())->log('status_change', 'check', $id, null, ['to' => $_POST['to_status'] ?? ''], 'تغییر وضعیت چک');
            $this->success('وضعیت چک و رویداد مالی مرتبط ثبت شد.', 'checks/' . $id);
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'checks/' . $id);
        }
    }
}
