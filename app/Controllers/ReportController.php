<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Jalali;
use Dayakesht\Services\ReportService;
use Throwable;

final class ReportController extends Controller
{
    private const REPORTS = [
        'sales' => ['فروش و سود', 'bi-receipt'], 'products' => ['فروش محصولات', 'bi-box-seam'],
        'customers' => ['فروش مشتریان', 'bi-people'], 'receivables' => ['حساب‌های دریافتنی', 'bi-arrow-down-left'],
        'payables' => ['حساب‌های پرداختنی', 'bi-arrow-up-right'], 'payments' => ['دریافت‌ها و پرداخت‌ها', 'bi-arrow-left-right'],
        'party-ledger' => ['دفتر حساب شخص', 'bi-person-lines-fill'], 'commissions' => ['پورسانت همکاران', 'bi-percent'],
        'checks' => ['چک‌ها', 'bi-credit-card'], 'expenses' => ['هزینه‌ها', 'bi-wallet2'],
        'adjustments' => ['اسناد اصلاحی', 'bi-arrow-counterclockwise'],
    ];

    public function index(): void
    {
        $this->view('reports/index', ['title' => 'گزارش‌های مالی و عملیاتی', 'reports' => self::REPORTS]);
    }

    public function show(string $type): void
    {
        [$from, $to, $filters] = $this->filters();
        $report = (new ReportService())->build($type, $filters);
        $this->view('reports/show', [
            'title' => $report['title'], 'type' => $type, 'report' => $report, 'from' => $from, 'to' => $to,
            'parties' => $this->db()->select('SELECT id,display_name FROM parties ORDER BY display_name'),
            'partyId' => (int) ($_GET['party_id'] ?? 0),
        ]);
    }

    public function export(string $type, string $format): void
    {
        [, , $filters] = $this->filters();
        $report = (new ReportService())->build($type, $filters);
        if ($format === 'xlsx') {
            if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
                flash('error', 'خروجی Excel نیازمند اجرای composer install روی هاست است. فعلاً خروجی CSV دریافت کنید.');
                redirect('reports/' . $type . '?' . http_build_query($_GET));
            }
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setRightToLeft(true);
            $sheet->fromArray($report['columns'], null, 'A1');
            $rowNumber = 2;
            foreach ($report['rows'] as $row) {
                $sheet->fromArray(array_values($this->displayRow($row, $report)), null, 'A' . $rowNumber++);
            }
            $sheet->getStyle('A1:' . $sheet->getHighestColumn() . '1')->getFont()->setBold(true);
            foreach (range('A', $sheet->getHighestColumn()) as $column) $sheet->getColumnDimension($column)->setAutoSize(true);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="dayakesht-' . $type . '-' . date('Ymd') . '.xlsx"');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
            exit;
        }
        if ($format === 'pdf') {
            if (!class_exists(\Dompdf\Dompdf::class)) {
                flash('error', 'خروجی PDF نیازمند اجرای composer install روی هاست است.');
                redirect('reports/' . $type . '?' . http_build_query($_GET));
            }
            ob_start();
            $this->view('reports/pdf', ['report' => $report], null);
            $html = ob_get_clean();
            $pdf = new \Dompdf\Dompdf();
            $pdf->loadHtml($html, 'UTF-8');
            $pdf->setPaper('A4', 'landscape');
            $pdf->render();
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="dayakesht-' . $type . '-' . date('Ymd') . '.pdf"');
            echo $pdf->output();
            exit;
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="dayakesht-' . $type . '-' . date('Ymd') . '.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($out, $report['columns']);
        foreach ($report['rows'] as $row) fputcsv($out, array_values($this->displayRow($row, $report)));
        fclose($out);
        exit;
    }

    private function displayRow(array $row, array $report): array
    {
        $result = [];
        foreach ($row as $key => $value) {
            if (in_array($key, $report['moneyColumns'], true)) {
                $value = money((int) $value, false);
            } elseif (str_contains($key, 'date') || in_array($key, ['created_at','posted_at'], true)) {
                $value = jalali_date($value);
            }
            $result[$key] = $value;
        }
        return $result;
    }

    private function filters(): array
    {
        $from = !empty($_GET['from']) ? (Jalali::parse($_GET['from']) ?: date('Y-01-01')) : date('Y-01-01');
        $to = !empty($_GET['to']) ? (Jalali::parse($_GET['to']) ?: today()) : today();
        return [$from, $to, ['from' => substr($from,0,10), 'to' => substr($to,0,10), 'party_id' => $_GET['party_id'] ?? 0]];
    }
}
