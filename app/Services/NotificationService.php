<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;

final class NotificationService
{
    public function generateCheckReminders(): int
    {
        $db = App::db();
        $configuredDays = $db->value("SELECT setting_value FROM settings WHERE setting_key='check_reminder_days'");
        $configuredOverdue = $db->value("SELECT setting_value FROM settings WHERE setting_key='check_overdue_reminder'");
        // The string '0' is a valid setting, not a missing value.
        $days = array_filter(array_map('intval', explode(',', (string) (($configuredDays === false || $configuredDays === null || $configuredDays === '') ? '7,3,1,0' : $configuredDays))), fn($day) => $day >= 0);
        $overdue = (bool) (int) (($configuredOverdue === false || $configuredOverdue === null || $configuredOverdue === '') ? 1 : $configuredOverdue);
        $date = today();
        $checks = $db->select("SELECT id FROM checks WHERE status IN ('registered','pending') ORDER BY id");
        $created = 0;
        foreach ($checks as $candidate) {
            $created += $db->transaction(function () use ($db, $candidate, $date, $days, $overdue): int {
                // Serialize competing reminder workers and recheck the current status.
                $check = $db->one('SELECT * FROM checks WHERE id=? FOR UPDATE', [$candidate['id']]);
                if (!$check || !in_array($check['status'], ['registered', 'pending'], true)) return 0;
                $daysLeft = (int) (new \DateTimeImmutable($date))->diff(new \DateTimeImmutable($check['due_date']))->format('%r%a');
                if (!in_array($daysLeft, $days, true) && !($overdue && $daysLeft < 0)) return 0;
                $eventKey = 'check-reminder:' . $check['id'] . ':' . $check['due_date'] . ':' . ($daysLeft < 0 ? 'overdue' : $daysLeft);
                // A locking read sees commits even inside an older repeatable-read snapshot.
                if ($db->value('SELECT id FROM notifications WHERE event_key = ? FOR UPDATE', [$eventKey])) return 0;
                $partyName = $db->value('SELECT display_name FROM parties WHERE id=?', [$check['party_id']]);
                if ($partyName === false) throw new \RuntimeException('شخص مرتبط با چک یافت نشد.');
                $title = $daysLeft < 0 ? 'چک سررسیدگذشته تعیین تکلیف نشده' : ($daysLeft === 0 ? 'سررسید چک امروز است' : 'یادآوری سررسید چک');
                $body = sprintf('چک %s به مبلغ %s — %s — سررسید %s', $check['number'], money((int) $check['amount']), $partyName, jalali_date($check['due_date']));
                $notificationId = $db->insert('notifications', [
                    'type' => 'check_due', 'title' => $title, 'body' => $body, 'entity_type' => 'check',
                    'entity_id' => $check['id'], 'due_at' => $check['due_date'] . ' 09:00:00',
                    'event_key' => $eventKey, 'created_at' => now(),
                ]);
                // Viewing notifications alone must not grant access to financial details.
                $users = $db->select("SELECT u.id FROM users u WHERE u.is_active=1 AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=u.id AND p.code IN ('*','checks.view')) AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=u.id AND p.code IN ('*','notifications.view'))");
                foreach ($users as $user) {
                    $db->insert('notification_recipients', ['notification_id' => $notificationId, 'user_id' => $user['id']]);
                }
                $db->insert('notification_logs', ['notification_id' => $notificationId, 'channel' => 'panel', 'status' => 'created', 'created_at' => now()]);
                return 1;
            });
        }
        return $created;
    }

    /** One panel reminder per eligible overdue/open follow-up per local calendar day. */
    public function generateConsultationFollowupReminders(): int
    {
        $db = App::db();
        $date = today();
        $candidates = $db->select("SELECT f.id, f.consultation_id FROM consultation_followups f JOIN consultations c ON c.id = f.consultation_id WHERE f.status = 'open' AND f.due_on <= ? AND c.status NOT IN ('resolved','closed','cancelled') ORDER BY f.id", [$date]);
        $created = 0;
        foreach ($candidates as $candidate) {
            $created += $db->transaction(function () use ($db, $candidate, $date): int {
                // Follow the same case-then-follow-up lock order as finish().
                $case = $db->one('SELECT code, status FROM consultations WHERE id = ? FOR UPDATE', [$candidate['consultation_id']]);
                if (!$case || in_array($case['status'], ['resolved', 'closed', 'cancelled'], true)) return 0;
                $followup = $db->one('SELECT status, due_on, assigned_user_id FROM consultation_followups WHERE id = ? AND consultation_id = ? FOR UPDATE', [$candidate['id'], $candidate['consultation_id']]);
                if (!$followup || $followup['status'] !== 'open' || $followup['due_on'] > $date) return 0;
                $user = (int) $followup['assigned_user_id'];
                $eligible = $db->value("SELECT u.id FROM users u WHERE u.id = ? AND u.is_active = 1 AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE ur.user_id = u.id AND p.code IN ('*','consultations.view')) AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE ur.user_id = u.id AND p.code IN ('*','notifications.view'))", [$user]);
                if (!$eligible) return 0;
                $eventKey = 'consultation-followup-due:' . $candidate['id'] . ':' . $date;
                if ($db->value('SELECT id FROM notifications WHERE event_key = ?', [$eventKey])) return 0;
                $notification = $db->insert('notifications', [
                    'type' => 'consultation_followup_due', 'title' => 'یادآوری پیگیری مشاوره',
                    'body' => 'پیگیری پرونده ' . $case['code'] . ' سررسید شده است.', 'entity_type' => 'consultation',
                    'entity_id' => $candidate['consultation_id'], 'event_key' => $eventKey, 'created_at' => now(),
                ]);
                $db->insert('notification_recipients', ['notification_id' => $notification, 'user_id' => $user]);
                $db->insert('notification_logs', ['notification_id' => $notification, 'channel' => 'panel', 'status' => 'created', 'created_at' => now()]);
                return 1;
            });
        }
        return $created;
    }

    // Existing recipients can outlive a grant or predate recipient restrictions.
    // Check current permissions whenever notification content is read.
    private function visibleWhere(): string
    {
        return "nr.user_id = ? AND EXISTS (SELECT 1 FROM users u WHERE u.id=nr.user_id AND u.is_active=1)
            AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=nr.user_id AND p.code IN ('*','notifications.view'))
            AND (n.entity_type IS NULL OR n.entity_type NOT IN ('check','consultation') OR
                (n.entity_type='check' AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=nr.user_id AND p.code IN ('*','checks.view'))) OR
                (n.entity_type='consultation' AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id=ur.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=nr.user_id AND p.code IN ('*','consultations.view'))))";
    }

    public function forUser(int $userId, int $limit = 200, bool $unreadOnly = false): array
    {
        $limit = max(1, min(200, $limit));
        $where = $this->visibleWhere() . ($unreadOnly ? ' AND nr.read_at IS NULL' : '');
        return App::db()->select('SELECT n.*, nr.read_at FROM notification_recipients nr JOIN notifications n ON n.id=nr.notification_id WHERE ' . $where . ' ORDER BY n.id DESC LIMIT ' . $limit, [$userId]);
    }

    public function unreadForUser(int $userId, int $limit = 10): array
    {
        return $this->forUser($userId, $limit, true);
    }

    public function unreadCount(int $userId): int
    {
        return (int) App::db()->value('SELECT COUNT(*) FROM notification_recipients nr JOIN notifications n ON n.id=nr.notification_id WHERE ' . $this->visibleWhere() . ' AND nr.read_at IS NULL', [$userId]);
    }

    public function markRead(int $notificationId, int $userId): void
    {
        App::db()->execute('UPDATE notification_recipients nr JOIN notifications n ON n.id=nr.notification_id SET nr.read_at=? WHERE ' . $this->visibleWhere() . ' AND nr.notification_id=? AND nr.read_at IS NULL', [now(), $userId, $notificationId]);
    }

    public function markAllRead(int $userId): void
    {
        App::db()->execute('UPDATE notification_recipients nr JOIN notifications n ON n.id=nr.notification_id SET nr.read_at=? WHERE ' . $this->visibleWhere() . ' AND nr.read_at IS NULL', [now(), $userId]);
    }
}
