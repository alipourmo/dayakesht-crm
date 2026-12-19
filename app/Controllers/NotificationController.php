<?php
namespace Dayakesht\Controllers;

use Dayakesht\Core\Auth;
use Dayakesht\Services\NotificationService;

final class NotificationController extends Controller
{
    public function index(): void
    {
        $notifications = (new NotificationService())->forUser((int) Auth::id());
        $this->view('notifications/index', ['title' => 'اعلان‌ها و یادآوری‌ها', 'notifications' => $notifications]);
    }

    public function read(int $id): void
    {
        (new NotificationService())->markRead($id, (int) Auth::id());
        redirect('notifications');
    }

    public function readAll(): void
    {
        (new NotificationService())->markAllRead((int) Auth::id());
        $this->success('همه اعلان‌ها خوانده شد.', 'notifications');
    }

    public function generate(): void
    {
        $count = (new NotificationService())->generateCheckReminders();
        $this->success(fa_number($count) . ' اعلان جدید ایجاد شد.', 'notifications');
    }
}
