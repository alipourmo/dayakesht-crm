<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Auth;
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
            'requestKey' => bin2hex(random_bytes(20)),
        ]);
    }

    public function store(): void
    {
        // This route creates and posts a financial payment, not just a cheque.
        if (!Auth::can('payments.post')) {
            http_response_code(403);
            $this->view('errors/403', ['title' => 'عدم دسترسی']);
            return;
        }
        try {
            $checkId = $this->db()->transaction(function (): int {
                $key = $this->claimRequest('checks.store');
                if ($key === false) throw new \RuntimeException('این درخواست قبلاً ثبت شده است؛ از ثبت تکراری جلوگیری شد.');
                $type = $_POST['type'] ?? null;
                if (!is_string($type) || !in_array($type, ['received', 'paid'], true)) throw new \InvalidArgumentException('نوع چک معتبر نیست.');
                $fields = [];
                foreach (['number' => 80, 'sayad_id' => 40, 'bank' => 120, 'branch' => 120, 'drawer' => 190, 'payee' => 190, 'notes' => 65535] as $field => $max) {
                    $value = $_POST[$field] ?? '';
                    if (!is_string($value) || mb_strlen($value) > $max) throw new \InvalidArgumentException('اطلاعات چک معتبر نیست.');
                    $fields[$field] = trim($value);
                }
                if ($fields['number'] === '') throw new \InvalidArgumentException('شماره چک الزامی است.');
                $party = filter_var($_POST['party_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($party === false || $party === null) throw new \InvalidArgumentException('طرف حساب معتبر نیست.');
                $invoiceInput = $_POST['invoice_id'] ?? '';
                if (!is_string($invoiceInput)) throw new \InvalidArgumentException('فاکتور معتبر نیست.');
                $invoice = $invoiceInput === '' ? null : filter_var($invoiceInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($invoice === false || ($type === 'paid' && $invoice !== null)) throw new \InvalidArgumentException('فاکتور معتبر نیست.');
                $amount = $this->paymentMoney($_POST['amount'] ?? '', 'مبلغ چک', true);
                $dueDate = $this->paymentDate($_POST['due_date'] ?? '', 'سررسید چک', true);
                $issueDate = $this->paymentDate($_POST['issue_date'] ?? '', 'تاریخ صدور چک', false) ?? today();
                $paymentData = [
                    'party_id' => $party, 'amount' => $amount, 'method' => 'cheque',
                    'payment_date' => $issueDate . ' ' . date('H:i:s'),
                    'tracking_number' => $fields['number'], 'notes' => $fields['notes'] ?: null,
                ];
                $service = new PaymentService();
                $paymentId = $type === 'received'
                    ? $service->createReceipt($paymentData, $invoice === null ? [] : [$invoice => $amount])
                    : $service->createPayment($paymentData);
                $service->post($paymentId, [
                    'number' => $fields['number'], 'sayad_id' => $fields['sayad_id'] ?: null,
                    'issue_date' => $issueDate, 'due_date' => $dueDate,
                    'bank' => $fields['bank'] ?: null, 'branch' => $fields['branch'] ?: null,
                    'drawer' => $fields['drawer'] ?: null, 'payee' => $fields['payee'] ?: null,
                ]);
                $id = (int) $this->db()->value('SELECT id FROM checks WHERE payment_id=?', [$paymentId]);
                if ($id < 1) throw new \RuntimeException('ثبت چک ناموفق بود.');
                $this->db()->update('idempotency_keys', ['response_reference' => (string) $id], 'user_id=? AND request_key=? AND route=?', [Auth::id(), $key, 'checks.store']);
                (new AuditService())->log('create', 'check', $id, null, null, 'ثبت چک');
                return $id;
            });
            $this->success('چک ثبت و رویداد مالی آن ایجاد شد.', 'checks/' . $checkId);
        } catch (Throwable $e) {
            unset($_SESSION['_old']);
            flash('error', $e->getMessage() . ' پیش از ارسال دوباره وضعیت چک و دفتر را بررسی کنید؛ اطلاعات فرم باید دوباره وارد شود.');
            redirect('checks/create');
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
            $data['event_date'] = $this->paymentDate($_POST['event_date'] ?? '', 'تاریخ رویداد چک', true);
            (new CheckService())->transition($id, $_POST['to_status'] ?? '', $data);
            (new AuditService())->log('status_change', 'check', $id, null, ['to' => $_POST['to_status'] ?? ''], 'تغییر وضعیت چک');
            $this->success('وضعیت چک و رویداد مالی مرتبط ثبت شد.', 'checks/' . $id);
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'checks/' . $id);
        }
    }
}
