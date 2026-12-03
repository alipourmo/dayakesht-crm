<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Jalali;
use Dayakesht\Services\DashboardService;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $from = Jalali::parse((string) ($_GET['from'] ?? '')) ?: date('Y-m-01');
        $to = Jalali::parse((string) ($_GET['to'] ?? '')) ?: today();
        $service = new DashboardService();
        $this->view('dashboard/index', [
            'title' => 'داشبورد مدیریتی',
            'metrics' => $service->metrics(substr($from, 0, 10), substr($to, 0, 10)),
            'charts' => $service->charts(substr($from, 0, 10), substr($to, 0, 10)),
            'activities' => $service->recentActivities(),
            'from' => substr($from, 0, 10),
            'to' => substr($to, 0, 10),
        ]);
    }
}
