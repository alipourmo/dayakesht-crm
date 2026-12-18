<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use Dayakesht\Services\AuditService;
use Dayakesht\Services\InvoiceService;
use Dayakesht\Services\PaymentService;
use Throwable;

final class PaymentController extends Controller
{
    public function index(): void
    {
        $where = ['1=1'];
        $params = [];
        if (!empty($_GET['type'])) { $where[] = 'p.type=?'; $params[] = $_GET['type']; }
        if (!empty($_GET['method'])) { $where[] = 'p.method=?'; $params[] = $_GET['method']; }
        if (!empty($_GET['q'])) { $where[] = '(p.number LIKE ? OR p.tracking_number LIKE ? OR party.display_name LIKE ?)'; array_push($params, '%'.$_GET['q'].'%', '%'.$_GET['q'].'%', '%'.$_GET['q'].'%'); }
        $whereSql = implode(' AND ', $where);
        $payments = $this->db()->select("SELECT p.*, party.display_name party_name FROM payments p JOIN parties party ON party.id=p.party_id WHERE $whereSql ORDER BY p.id DESC LIMIT 200", $params);
        $this->view('payments/index', ['title' => 'دریافت‌ها و پرداخت‌ها', 'payments' => $payments]);
    }

    public function create(): void
    {
        $type = ($_GET['type'] ?? 'receipt') === 'payment' ? 'payment' : 'receipt';
        $partyId = (int) ($_GET['party_id'] ?? 0);
        $invoiceId = (int) ($_GET['invoice_id'] ?? 0);
        $invoice = $invoiceId ? $this->db()->one('SELECT * FROM invoices WHERE id=?', [$invoiceId]) : null;
        if ($invoice && !$partyId) $partyId = (int) $invoice['party_id'];
        $invoices = [];
        if ($partyId && $type === 'receipt') {
            $invoices = $this->db()->select("SELECT i.*, (i.grand_total - COALESCE((SELECT SUM(pa.amount) FROM payment_allocations pa JOIN payments p ON p.id=pa.payment_id AND p.status='posted' WHERE pa.invoice_id=i.id),0) - COALESCE((SELECT SUM(amount) FROM credit_notes WHERE invoice_id=i.id),0)) due FROM invoices i WHERE i.party_id=? AND i.status IN ('issued','partial') HAVING due>0 ORDER BY i.issue_date,i.id", [$partyId]);
        }
        $this->view('payments/form', [
            'title' => $type === 'receipt' ? 'ثبت دریافت' : 'ثبت پرداخت',
            'type' => $type, 'partyId' => $partyId, 'invoice' => $invoice, 'invoices' => $invoices,
            'parties' => $this->db()->select('SELECT id,display_name FROM parties WHERE is_active=1 ORDER BY display_name'),
            'requestKey' => bin2hex(random_bytes(20)),
        ]);
    }

    public function store(): void
    {
        // This action creates AND posts the payment in one request, so the
        // create route permission alone is not sufficient for final posting.
        if (!Auth::can('payments.post')) {
            http_response_code(403);
            $this->view('errors/403', ['title' => 'عدم دسترسی']);
            return;
        }
        $requestedType = $_POST['type'] ?? '';
        $type = $requestedType === 'payment' ? 'payment' : 'receipt';
        try {
            if (!is_string($requestedType) || !in_array($requestedType, ['receipt', 'payment'], true)) throw new \InvalidArgumentException('نوع تراکنش معتبر نیست.');
            // Claim, draft, posting, reference and audit form one transaction.
            // Nested service transactions participate in this outer transaction.
            $id = $this->db()->transaction(function () use ($type): int {
                $key = $this->claimRequest('payments.store');
                if ($key === false) throw new \RuntimeException('این درخواست قبلاً ثبت شده است؛ از ثبت تراکنش تکراری جلوگیری شد.');
                $service = new PaymentService();
                $method = $_POST['method'] ?? null;
                if (!is_string($method) || !in_array($method, ['cash', 'card', 'bank_transfer', 'online', 'cheque', 'other'], true)) throw new \InvalidArgumentException('روش تراکنش معتبر نیست.');
                $data = [
                    'party_id' => (int) ($_POST['party_id'] ?? 0),
                    'amount' => $this->paymentMoney($_POST['amount'] ?? '', 'مبلغ تراکنش', true),
                    'method' => $method,
                    'payment_date' => $this->paymentDate($_POST['payment_date'] ?? '', 'تاریخ تراکنش', true) . ' ' . date('H:i:s'),
                    'tracking_number' => $_POST['tracking_number'] ?? null,
                    'notes' => $_POST['notes'] ?? null,
                ];
                if ($type === 'receipt') {
                    $allocations = [];
                    $submittedAllocations = $_POST['allocations'] ?? [];
                    if (!is_array($submittedAllocations)) throw new \InvalidArgumentException('تخصیص‌ها معتبر نیستند.');
                    foreach ($submittedAllocations as $invoiceId => $amount) {
                        $id = filter_var($invoiceId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        if ($id === false) throw new \InvalidArgumentException('شناسه فاکتور تخصیص معتبر نیست.');
                        $value = $this->paymentMoney($amount, 'مبلغ تخصیص', false);
                        if ($value > 0) $allocations[$id] = $value;
                    }
                    $id = $service->createReceipt($data, $allocations);
                } else {
                    $id = $service->createPayment($data);
                }
                $cheque = [];
                if ($method === 'cheque') {
                    $cheque = $_POST['cheque'] ?? [];
                    if (!is_array($cheque)) throw new \InvalidArgumentException('اطلاعات چک معتبر نیست.');
                    foreach (['number', 'sayad_id', 'bank', 'branch', 'drawer', 'payee'] as $field) {
                        if (isset($cheque[$field]) && !is_string($cheque[$field])) throw new \InvalidArgumentException('اطلاعات چک معتبر نیست.');
                    }
                    $cheque['issue_date'] = $this->paymentDate($cheque['issue_date'] ?? '', 'تاریخ صدور چک', false);
                    $cheque['due_date'] = $this->paymentDate($cheque['due_date'] ?? '', 'سررسید چک', false);
                }
                $service->post($id, $cheque);
                $this->db()->update('idempotency_keys', ['response_reference' => (string) $id], 'user_id=? AND request_key=? AND route=?', [Auth::id(), $key, 'payments.store']);
                (new AuditService())->log('post', $type === 'receipt' ? 'receipt' : 'payment', $id, null, ['amount' => $data['amount'], 'method' => $data['method']], $type === 'receipt' ? 'ثبت و قطعی‌سازی دریافت' : 'ثبت و قطعی‌سازی پرداخت');
                return $id;
            });
            $this->success('تراکنش با موفقیت ثبت و در دفتر حساب قطعی شد.', 'payments/' . $id);
        } catch (Throwable $e) {
            unset($_SESSION['_old']);
            flash('error', $e->getMessage() . ' پیش از ارسال دوباره وضعیت تراکنش و دفتر را بررسی کنید؛ اطلاعات فرم باید دوباره وارد شود.');
            redirect('payments/create?type=' . $type . '&party_id=' . (int) ($_POST['party_id'] ?? 0));
        }
    }

    public function show(int $id): void
    {
        $payment = $this->db()->one('SELECT p.*, party.display_name party_name, a.name account_name, a.code account_code FROM payments p JOIN parties party ON party.id=p.party_id LEFT JOIN accounts a ON a.id=p.treasury_account_id WHERE p.id=?', [$id]);
        if (!$payment) redirect('payments');
        $journal = $payment['journal_entry_id'] ? $this->db()->select('SELECT jl.*, a.code, a.name account_name, p.display_name party_name FROM journal_lines jl JOIN accounts a ON a.id=jl.account_id LEFT JOIN parties p ON p.id=jl.party_id WHERE journal_entry_id=? ORDER BY jl.id', [$payment['journal_entry_id']]) : [];
        $this->view('payments/show', [
            'title' => $payment['number'], 'payment' => $payment, 'journal' => $journal,
            'allocations' => $this->db()->select('SELECT pa.*, i.number invoice_number FROM payment_allocations pa JOIN invoices i ON i.id=pa.invoice_id WHERE payment_id=?', [$id]),
            'check' => $this->db()->one('SELECT * FROM checks WHERE payment_id=?', [$id]),
        ]);
    }

    public function void(int $id): void
    {
        try {
            (new PaymentService())->void($id, trim((string) ($_POST['reason'] ?? 'ابطال توسط کاربر')));
            (new AuditService())->log('void', 'payment', $id, null, null, 'ابطال تراکنش با سند معکوس');
            $this->success('تراکنش با سند معکوس باطل شد.', 'payments/' . $id);
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'payments/' . $id);
        }
    }

    private function paymentDate(mixed $value, string $label, bool $required): ?string
    {
        if (!is_string($value)) throw new \InvalidArgumentException("$label شمسی معتبر نیست.");
        if (trim($value) === '' && !$required) return null;
        $parsed = Jalali::parse($value);
        if (!$parsed || !preg_match('/^\d{4}-\d{2}-\d{2} /', $parsed) || (int) substr($parsed, 0, 4) < 1000) throw new \InvalidArgumentException("$label شمسی معتبر نیست.");
        return substr($parsed, 0, 10);
    }

    private function paymentMoney(mixed $value, string $label, bool $required): int
    {
        if (!is_string($value)) throw new \InvalidArgumentException("$label معتبر نیست.");
        if (trim($value) === '') {
            if ($required) throw new \InvalidArgumentException("$label الزامی است.");
            return 0;
        }
        $normalized = str_replace(',', '', en_number($value));
        if ($normalized === '' || !is_numeric($normalized) || str_starts_with($normalized, '-')) throw new \InvalidArgumentException("$label معتبر نیست.");
        $rials = to_rial($value);
        // Non-zero allocations below half a rial must not disappear silently.
        $mantissa = preg_split('/[eE]/', $normalized, 2)[0];
        if ($rials === 0 && preg_match('/[1-9]/', $mantissa)) throw new \InvalidArgumentException("$label کمتر از حد قابل ثبت است.");
        if ($required && $rials <= 0) throw new \InvalidArgumentException("$label باید بیشتر از صفر باشد.");
        return $rials;
    }

    private function claimRequest(string $route): string|false
    {
        $key = $_POST['request_key'] ?? null;
        if (!is_string($key) || !preg_match('/\A[a-f0-9]{40}\z/D', $key)) throw new \InvalidArgumentException('شناسه درخواست معتبر نیست؛ فرم جدید را باز کنید.');
        try {
            $this->db()->insert('idempotency_keys', ['user_id' => Auth::id(), 'request_key' => $key, 'route' => $route, 'created_at' => now()]);
            return $key;
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) return false;
            throw $e;
        }
    }
}
