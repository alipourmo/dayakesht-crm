<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Jalali;
use Dayakesht\Services\AuditService;
use Dayakesht\Services\InvoiceService;
use InvalidArgumentException;
use Throwable;

final class InvoiceController extends Controller
{
    public function index(): void
    {
        $db = $this->db();
        $where = ['1=1'];
        $params = [];
        if (!empty($_GET['q'])) {
            $where[] = '(i.number LIKE ? OR p.display_name LIKE ?)';
            $params[] = '%' . $_GET['q'] . '%';
            $params[] = '%' . $_GET['q'] . '%';
        }
        if (!empty($_GET['status'])) { $where[] = 'i.status=?'; $params[] = $_GET['status']; }
        if (!empty($_GET['channel'])) { $where[] = 'i.channel=?'; $params[] = $_GET['channel']; }
        if (!empty($_GET['from'])) { $where[] = 'i.issue_date>=?'; $params[] = Jalali::parse($_GET['from']) ?: '1900-01-01'; }
        if (!empty($_GET['to'])) { $where[] = 'i.issue_date<=?'; $params[] = Jalali::parse($_GET['to']) ?: '2999-12-31'; }
        if (!empty($_GET['unpaid'])) { $where[] = "i.status IN ('issued','partial')"; }
        $whereSql = implode(' AND ', $where);
        $total = (int) $db->value("SELECT COUNT(*) FROM invoices i JOIN parties p ON p.id=i.party_id WHERE $whereSql", $params);
        $meta = paginate_meta($total, (int) ($_GET['page'] ?? 1), (int) config('app.per_page', 25));
        $invoices = $db->select("SELECT i.*, p.display_name party_name, partner.display_name partner_name,
            (SELECT COALESCE(SUM(pa.amount),0) FROM payment_allocations pa JOIN payments pay ON pay.id=pa.payment_id AND pay.status='posted' WHERE pa.invoice_id=i.id) allocated,
            (SELECT COALESCE(SUM(cn.amount),0) FROM credit_notes cn WHERE cn.invoice_id=i.id) credited
            FROM invoices i JOIN parties p ON p.id=i.party_id LEFT JOIN parties partner ON partner.id=i.partner_id
            WHERE $whereSql ORDER BY i.id DESC LIMIT {$meta['limit']} OFFSET {$meta['offset']}", $params);
        $this->view('invoices/index', ['title' => 'فروش و فاکتورها', 'invoices' => $invoices, 'meta' => $meta]);
    }

    public function create(): void
    {
        unset($_SESSION['_old']);
        $this->view('invoices/form', ['title' => 'فاکتور جدید', 'invoice' => null, 'items' => [], 'formInput' => $this->takeInvoiceFormInput('invoices/create'), 'formData' => $this->formData()]);
    }

    public function store(): void
    {
        try {
            $id = (new InvoiceService())->createDraft($this->invoiceData(), $this->invoiceItems());
            (new AuditService())->log('create', 'invoice', $id, null, null, 'ایجاد پیش‌نویس فاکتور');
            unset($_SESSION['_invoice_form_input']);
            $this->success('پیش‌نویس فاکتور ذخیره شد.', 'invoices/' . $id);
        } catch (Throwable $e) {
            $this->invoiceFormFail($e->getMessage(), 'invoices/create');
        }
    }

    public function show(int $id): void
    {
        $invoice = $this->invoice($id);
        if (!$invoice) redirect('invoices');
        $service = new InvoiceService();
        $this->view('invoices/show', [
            'title' => 'فاکتور ' . ($invoice['number'] ?: '#' . $id), 'invoice' => $invoice,
            'items' => $this->db()->select('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order,id', [$id]),
            'amounts' => $service->amounts($id),
            'allocations' => $this->db()->select('SELECT pa.*, p.number payment_number, p.payment_date, p.method, p.status payment_status FROM payment_allocations pa JOIN payments p ON p.id=pa.payment_id WHERE pa.invoice_id=? ORDER BY p.payment_date', [$id]),
            'history' => $this->db()->select('SELECT h.*, u.name user_name FROM invoice_status_history h LEFT JOIN users u ON u.id=h.created_by WHERE invoice_id=? ORDER BY h.id DESC', [$id]),
            'creditNotes' => $this->db()->select('SELECT * FROM credit_notes WHERE invoice_id=? ORDER BY id DESC', [$id]),
            'commission' => $this->db()->one('SELECT cc.*, p.display_name partner_name FROM commission_calculations cc JOIN parties p ON p.id=cc.partner_id WHERE invoice_id=?', [$id]),
        ]);
    }

    public function edit(int $id): void
    {
        unset($_SESSION['_old']);
        $invoice = $this->invoice($id);
        if (!$invoice || $invoice['status'] !== 'draft') $this->fail('فقط پیش‌نویس قابل ویرایش است.', 'invoices/' . $id);
        $this->view('invoices/form', [
            'title' => 'ویرایش پیش‌نویس', 'invoice' => $invoice,
            'items' => $this->db()->select('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order,id', [$id]),
            'formInput' => $this->takeInvoiceFormInput('invoices/' . $id . '/edit'),
            'formData' => $this->formData(),
        ]);
    }

    public function update(int $id): void
    {
        try {
            $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
            if ($version === false) throw new InvalidArgumentException('نسخه پیش‌نویس معتبر نیست؛ آخرین نسخه را باز کنید.');
            (new InvoiceService())->updateDraft($id, $this->invoiceData(), $this->invoiceItems(), $version);
            (new AuditService())->log('update', 'invoice', $id, null, null, 'ویرایش پیش‌نویس فاکتور');
            unset($_SESSION['_invoice_form_input']);
            $this->success('پیش‌نویس به‌روزرسانی شد.', 'invoices/' . $id);
        } catch (Throwable $e) {
            $this->invoiceFormFail($e->getMessage(), 'invoices/' . $id . '/edit');
        }
    }

    public function issue(int $id): void
    {
        try {
            $version = filter_var($_POST['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
            if ($version === false) throw new InvalidArgumentException('نسخه پیش‌نویس معتبر نیست؛ آخرین نسخه را باز کنید.');
            (new InvoiceService())->issue($id, $version);
            (new AuditService())->log('issue', 'invoice', $id, null, null, 'صدور قطعی فاکتور');
            $this->success('فاکتور صادر و سند حسابداری آن ثبت شد.', 'invoices/' . $id);
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'invoices/' . $id);
        }
    }

    public function cancel(int $id): void
    {
        try {
            (new InvoiceService())->cancel($id, trim((string) ($_POST['reason'] ?? 'لغو توسط کاربر')));
            (new AuditService())->log('cancel', 'invoice', $id, null, null, 'لغو فاکتور با سند معکوس');
            $this->success('فاکتور لغو و سند معکوس ثبت شد.', 'invoices/' . $id);
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'invoices/' . $id);
        }
    }

    public function creditNote(int $id): void
    {
        try {
            $creditId = (new InvoiceService())->creditNote($id, to_rial($_POST['amount'] ?? 0), trim((string) ($_POST['reason'] ?? '')));
            (new AuditService())->log('credit_note', 'invoice', $id, null, ['credit_note_id' => $creditId], 'ثبت سند اصلاحی فاکتور');
            $this->success('سند اصلاحی و اصلاح پورسانت ثبت شد.', 'invoices/' . $id);
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'invoices/' . $id);
        }
    }

    public function print(int $id): void
    {
        $invoice = $this->invoice($id);
        if (!$invoice) redirect('invoices');
        $this->view('invoices/print', $this->printData($invoice) + ['title' => 'چاپ فاکتور'], null);
    }

    public function pdf(int $id): void
    {
        $invoice = $this->invoice($id);
        if (!$invoice) redirect('invoices');
        if (!class_exists(\Dompdf\Dompdf::class)) {
            flash('error', 'کتابخانه PDF نصب نشده است. روی هاست composer install را اجرا کنید؛ نسخه چاپی مرورگر در دسترس است.');
            redirect('invoices/' . $id . '/print');
        }
        ob_start();
        $this->view('invoices/print', $this->printData($invoice) + ['title' => 'فاکتور ' . $invoice['number'], 'pdfMode' => true], null);
        $html = ob_get_clean();
        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="invoice-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $invoice['number']) . '.pdf"');
        echo $dompdf->output();
        exit;
    }

    private function printData(array $invoice): array
    {
        $service = new InvoiceService();
        $settings = [];
        foreach ($this->db()->select('SELECT * FROM settings') as $row) $settings[$row['setting_key']] = $row['setting_value'];
        return [
            'invoice' => $invoice,
            'items' => $this->db()->select('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order,id', [$invoice['id']]),
            'amounts' => $service->amounts((int) $invoice['id']),
            'allocations' => $this->db()->select('SELECT pa.*, p.number payment_number, p.payment_date, p.method FROM payment_allocations pa JOIN payments p ON p.id=pa.payment_id WHERE pa.invoice_id=? AND p.status="posted"', [$invoice['id']]),
            'settings' => $settings,
        ];
    }

    private function invoice(int $id): ?array
    {
        return $this->db()->one('SELECT i.*, p.display_name party_name, p.mobile party_mobile, p.phone party_phone, p.address party_address, p.national_id party_national_id, partner.display_name partner_name FROM invoices i JOIN parties p ON p.id=i.party_id LEFT JOIN parties partner ON partner.id=i.partner_id WHERE i.id=?', [$id]);
    }

    private function formData(): array
    {
        return [
            'parties' => $this->db()->select("SELECT p.id,p.display_name FROM parties p JOIN party_roles pr ON pr.party_id=p.id WHERE pr.role_code IN ('customer','store','distributor','farmer') AND p.is_active=1 GROUP BY p.id ORDER BY p.display_name"),
            'partners' => $this->db()->select("SELECT p.id,p.display_name FROM parties p JOIN party_roles pr ON pr.party_id=p.id WHERE pr.role_code='sales_partner' AND p.is_active=1 ORDER BY p.display_name"),
            'variants' => $this->db()->select('SELECT v.id, v.title, p.name product_name, u.name unit_name FROM product_variants v JOIN products p ON p.id=v.product_id JOIN units u ON u.id=v.unit_id WHERE v.is_active=1 AND p.is_active=1 ORDER BY p.name,v.title'),
        ];
    }

    private function invoiceData(): array
    {
        return [
            'party_id' => (int) ($_POST['party_id'] ?? 0), 'channel' => $_POST['channel'] ?? 'direct',
            'partner_id' => (int) ($_POST['partner_id'] ?? 0) ?: null,
            'issue_date' => $this->invoiceDate($_POST['issue_date'] ?? '', 'تاریخ فاکتور', true),
            'due_date' => $this->invoiceDate($_POST['due_date'] ?? '', 'سررسید', false),
            'discount_total' => $this->invoiceMoney($_POST['discount_total'] ?? '', 'تخفیف کل'),
            'shipping_cost' => $this->invoiceMoney($_POST['shipping_cost'] ?? '', 'هزینه حمل'),
            'other_cost' => $this->invoiceMoney($_POST['other_cost'] ?? '', 'سایر هزینه‌ها'),
            'notes' => trim((string) ($_POST['notes'] ?? '')) ?: null,
        ];
    }

    private function invoiceDate(mixed $value, string $label, bool $required): ?string
    {
        if (!is_string($value)) throw new InvalidArgumentException("$label شمسی معتبر نیست.");
        if (trim($value) === '' && !$required) return null;
        $parsed = Jalali::parse($value);
        // MySQL DATE is limited to years 1000–9999. Reject malformed dates,
        // rather than silently substituting today or dropping the due date.
        if (!$parsed || !preg_match('/^\d{4}-\d{2}-\d{2} /', $parsed) || (int) substr($parsed, 0, 4) < 1000) {
            throw new InvalidArgumentException("$label شمسی معتبر نیست.");
        }
        return substr($parsed, 0, 10);
    }

    private function invoiceFormFail(string $message, string $path): never
    {
        // Retain only form fields, in their original units; never store CSRF or
        // treat raw toman/Jalali values as database rials/Gregorian dates.
        $input = [];
        foreach (['version', 'party_id', 'channel', 'partner_id', 'issue_date', 'due_date', 'notes', 'discount_total', 'shipping_cost', 'other_cost'] as $key) {
            $input[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
        }
        $input['items'] = [];
        foreach (is_array($_POST['items'] ?? null) ? $_POST['items'] : [] as $row) {
            $safeRow = [];
            foreach (['variant_id', 'title', 'quantity', 'unit_price', 'discount'] as $key) {
                $safeRow[$key] = is_array($row) && is_string($row[$key] ?? null) ? $row[$key] : '';
            }
            $input['items'][] = $safeRow;
        }
        unset($_SESSION['_old']);
        $_SESSION['_invoice_form_input'] = ['path' => $path, 'input' => $input];
        flash('error', $message . ' تغییرات ذخیره نشد؛ اطلاعات فرم را بررسی کنید.');
        redirect($path);
    }

    private function takeInvoiceFormInput(string $path): ?array
    {
        $saved = $_SESSION['_invoice_form_input'] ?? null;
        // Consume once, even on a mismatch, so a different invoice cannot
        // inherit stale data in a later visit or another tab.
        unset($_SESSION['_invoice_form_input']);
        if (!is_array($saved) || ($saved['path'] ?? null) !== $path) return null;
        return $saved['input'];
    }

    /** Empty optional amounts remain zero; non-empty malformed input never silently becomes zero. */
    private function invoiceMoney(mixed $value, string $label): int
    {
        if (!is_string($value) && !is_int($value)) throw new InvalidArgumentException("مبلغ $label معتبر نیست.");
        if (trim((string) $value) === '') return 0;
        $normalized = str_replace(',', '', en_number((string) $value));
        if ($normalized === '' || !is_numeric($normalized)) throw new InvalidArgumentException("مبلغ $label معتبر نیست.");
        return to_rial($value);
    }

    private function invoiceItems(): array
    {
        $items = [];
        $input = $_POST['items'] ?? [];
        if (!is_array($input)) throw new InvalidArgumentException('اقلام فاکتور معتبر نیست.');
        foreach ($input as $item) {
            if (!is_array($item) || !is_string($item['title'] ?? '') || !is_string($item['quantity'] ?? '0') || !is_string($item['variant_id'] ?? '')) throw new InvalidArgumentException('اقلام فاکتور معتبر نیست.');
            if (empty($item['variant_id']) && trim($item['title'] ?? '') === '') continue;
            $price = $item['unit_price'] ?? '';
            if (!is_string($price)) throw new InvalidArgumentException('مبلغ قیمت واحد معتبر نیست.');
            $items[] = [
                'variant_id' => ($item['variant_id'] ?? '') ?: null,
                'title' => $item['title'] ?? '',
                'quantity' => en_number($item['quantity'] ?? '0'),
                'unit_price' => trim($price) === '' ? '' : $this->invoiceMoney($price, 'قیمت واحد'),
                'discount' => $this->invoiceMoney($item['discount'] ?? '', 'تخفیف ردیف'),
            ];
        }
        return $items;
    }
}
