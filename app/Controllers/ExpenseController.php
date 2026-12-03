<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Jalali;
use Dayakesht\Services\AttachmentService;
use Dayakesht\Services\AuditService;
use Dayakesht\Services\ExpenseService;
use Throwable;

final class ExpenseController extends Controller
{
    public function index(): void
    {
        $expenses = $this->db()->select('SELECT e.*, c.name category_name, p.display_name party_name FROM expenses e JOIN expense_categories c ON c.id=e.category_id LEFT JOIN parties p ON p.id=e.party_id ORDER BY e.id DESC LIMIT 250');
        $this->view('expenses/index', ['title' => 'هزینه‌ها', 'expenses' => $expenses]);
    }

    public function create(): void
    {
        $this->view('expenses/form', [
            'title' => 'ثبت هزینه', 'categories' => $this->db()->select('SELECT * FROM expense_categories WHERE is_active=1 ORDER BY name'),
            'parties' => $this->db()->select('SELECT id,display_name FROM parties WHERE is_active=1 ORDER BY display_name'),
        ]);
    }

    public function store(): void
    {
        try {
            $amount = to_rial($_POST['amount'] ?? 0);
            $date = Jalali::parse($_POST['expense_date'] ?? '') ?: today();
            if ($amount <= 0 || empty($_POST['category_id']) || trim((string) ($_POST['title'] ?? '')) === '') throw new \InvalidArgumentException('عنوان، دسته‌بندی و مبلغ هزینه الزامی است.');
            if (($_POST['payment_method'] ?? '') === 'cheque' && empty($_POST['party_id'])) throw new \InvalidArgumentException('برای هزینه با چک، شخص/تأمین‌کننده را انتخاب کنید.');
            $data = [
                'category_id' => (int) $_POST['category_id'], 'party_id' => (int) ($_POST['party_id'] ?? 0) ?: null,
                'title' => trim($_POST['title']), 'amount' => $amount, 'expense_date' => substr($date, 0, 10),
                'payment_method' => $_POST['payment_method'] ?? 'cash', 'treasury_account_id' => null,
                'receipt_number' => $_POST['receipt_number'] ?: null, 'notes' => $_POST['notes'] ?: null,
            ];
            $id = $this->db()->transaction(function ($db) use ($data) {
                $id = (new ExpenseService())->create($data);
                if (!empty($_FILES['attachment'])) (new AttachmentService())->store($_FILES['attachment'], 'expense', $id);
                return $id;
            });
            (new AuditService())->log('create', 'expense', $id, null, $data, 'ثبت هزینه');
            $this->success('هزینه به‌صورت پیش‌نویس ثبت شد.', 'expenses');
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'expenses/create');
        }
    }

    public function post(int $id): void
    {
        try {
            (new ExpenseService())->post($id);
            (new AuditService())->log('post', 'expense', $id, null, null, 'قطعی‌سازی هزینه و ثبت سند');
            $this->success('هزینه قطعی و به دفتر حساب متصل شد.', 'expenses');
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'expenses');
        }
    }
}
