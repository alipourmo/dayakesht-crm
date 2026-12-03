<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;

final class NotificationService
{
    public function generateCheckReminders(): int
    {
        $db = App::db();
        $days = array_filter(array_map('intval', explode(',', (string) ($db->value("SELECT setting_value FROM settings WHERE setting_key='check_reminder_days'") ?: '7,3,1,0'))), fn($day) => $day >= 0);
        $overdue = (bool) (int) ($db->value("SELECT setting_value FROM settings WHERE setting_key='check_overdue_reminder'") ?: 1);
        $checks = $db->select("SELECT c.*, p.display_name party_name FROM checks c JOIN parties p ON p.id=c.party_id WHERE c.status IN ('registered','pending')");
        $created = 0;
        foreach ($checks as $check) {
            $daysLeft = (int) floor((strtotime($check['due_date'] . ' 00:00:00') - strtotime(today() . ' 00:00:00')) / 86400);
            $shouldNotify = in_array($daysLeft, $days, true) || ($overdue && $daysLeft < 0);
            if (!$shouldNotify) {
                continue;
            }
            $eventKey = 'check-reminder:' . $check['id'] . ':' . $check['due_date'] . ':' . ($daysLeft < 0 ? 'overdue' : $daysLeft);
            if ($db->value('SELECT id FROM notifications WHERE event_key = ?', [$eventKey])) {
                continue;
            }
            $title = $daysLeft < 0 ? 'چک سررسیدگذشته تعیین تکلیف نشده' : ($daysLeft === 0 ? 'سررسید چک امروز است' : 'یادآوری سررسید چک');
            $body = sprintf('چک %s به مبلغ %s — %s — سررسید %s', $check['number'], money((int) $check['amount']), $check['party_name'], jalali_date($check['due_date']));
            $notificationId = $db->insert('notifications', [
                'type' => 'check_due', 'title' => $title, 'body' => $body, 'entity_type' => 'check',
                'entity_id' => $check['id'], 'due_at' => $check['due_date'] . ' 09:00:00',
                'event_key' => $eventKey, 'created_at' => now(),
            ]);
            $users = $db->select("SELECT DISTINCT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE u.is_active=1 AND p.code IN ('*','checks.view','notifications.view')");
            foreach ($users as $user) {
                $db->execute('INSERT IGNORE INTO notification_recipients (notification_id, user_id) VALUES (?,?)', [$notificationId, $user['id']]);
            }
            $db->insert('notification_logs', ['notification_id' => $notificationId, 'channel' => 'panel', 'status' => 'created', 'created_at' => now()]);
            $created++;
        }
        return $created;
    }

    public function unreadForUser(int $userId, int $limit = 10): array
    {
        return App::db()->select('SELECT n.*, nr.read_at FROM notification_recipients nr JOIN notifications n ON n.id=nr.notification_id WHERE nr.user_id=? AND nr.read_at IS NULL ORDER BY n.id DESC LIMIT ' . (int) $limit, [$userId]);
    }

    public function unreadCount(int $userId): int
    {
        return (int) App::db()->value('SELECT COUNT(*) FROM notification_recipients WHERE user_id=? AND read_at IS NULL', [$userId]);
    }

    public function markRead(int $notificationId, int $userId): void
    {
        App::db()->execute('UPDATE notification_recipients SET read_at=? WHERE notification_id=? AND user_id=? AND read_at IS NULL', [now(), $notificationId, $userId]);
    }

    public function markAllRead(int $userId): void
    {
        App::db()->execute('UPDATE notification_recipients SET read_at=? WHERE user_id=? AND read_at IS NULL', [now(), $userId]);
    }
}
