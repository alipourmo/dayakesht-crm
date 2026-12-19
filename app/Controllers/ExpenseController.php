<?php
namespace Dayakesht\Controllers;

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
            $amount = $this->paymentMoney($_POST['amount'] ?? '', 'مبلغ هزینه', true);
            $date = $this->paymentDate($_POST['expense_date'] ?? '', 'تاریخ هزینه', true);
            $category = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$category || !$this->db()->value('SELECT id FROM expense_categories WHERE id=? AND is_active=1', [$category])) throw new \InvalidArgumentException('دسته‌بندی هزینه معتبر نیست.');
            $partyInput = $_POST['party_id'] ?? '';
            if (!is_string($partyInput)) throw new \InvalidArgumentException('طرف حساب معتبر نیست.');
            $party = $partyInput === '' ? null : filter_var($partyInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($party === false || ($party !== null && !$this->db()->value('SELECT id FROM parties WHERE id=? AND is_active=1', [$party]))) throw new \InvalidArgumentException('طرف حساب معتبر نیست.');
            $method = $_POST['payment_method'] ?? null;
            if (!is_string($method) || !in_array($method, ['cash', 'card', 'bank_transfer', 'online', 'cheque', 'other'], true)) throw new \InvalidArgumentException('روش پرداخت معتبر نیست.');
            if ($method === 'cheque' && $party === null) throw new \InvalidArgumentException('برای هزینه با چک، شخص/تأمین‌کننده را انتخاب کنید.');
            $values = [];
            foreach (['title' => 190, 'receipt_number' => 120, 'notes' => 65535] as $field => $limit) {
                $value = $_POST[$field] ?? '';
                if (!is_string($value) || mb_strlen($value) > $limit) throw new \InvalidArgumentException('اطلاعات هزینه معتبر نیست.');
                $values[$field] = trim($value);
            }
            if ($values['title'] === '') throw new \InvalidArgumentException('عنوان هزینه الزامی است.');
            $data = [
                'category_id' => $category, 'party_id' => $party,
                'title' => $values['title'], 'amount' => $amount, 'expense_date' => $date,
                'payment_method' => $method, 'treasury_account_id' => null,
                'receipt_number' => $values['receipt_number'] ?: null, 'notes' => $values['notes'] ?: null,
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
            $this->db()->transaction(function () use ($id): void {
                (new ExpenseService())->post($id);
                (new AuditService())->log('post', 'expense', $id, null, null, 'قطعی‌سازی هزینه و ثبت سند');
            });
            $this->success('هزینه قطعی و به دفتر حساب متصل شد.', 'expenses');
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'expenses');
        }
    }
}
