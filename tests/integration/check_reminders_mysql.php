<?php
declare(strict_types=1);
require __DIR__ . '/test_db.php';

use Dayakesht\Services\NotificationService;

$pdo = $db->pdo();
$pdo->beginTransaction();
try {
    $tag = bin2hex(random_bytes(6));
    $party = $db->insert('parties', ['name' => 'Reminder test', 'created_at' => now()]);
    $check = function (string $date) use ($db, $party, $tag): int {
        return $db->insert('checks', ['type' => 'received', 'number' => $tag . $date, 'amount' => 1000, 'due_date' => $date, 'party_id' => $party, 'status' => 'registered', 'created_at' => now()]);
    };
    $today = today();
    $past = date('Y-m-d', strtotime($today . ' -1 day'));
    $week = date('Y-m-d', strtotime($today . ' +7 days'));
    $pastId = $check($past); $todayId = $check($today); $weekId = $check($week);
    foreach (['checks.view', 'notifications.view'] as $code) {
        $db->execute('INSERT IGNORE INTO permissions (code, name, module) VALUES (?, ?, ?)', [$code, $code, 'test']);
    }
    $makeUser = function (array $codes) use ($db, $tag): int {
        static $n = 0; $n++;
        $user = $db->insert('users', ['name' => 'Test', 'username' => "reminder_{$tag}_{$n}", 'password_hash' => 'not-a-login-password', 'created_at' => now()]);
        $role = $db->insert('roles', ['code' => "reminder_{$tag}_{$n}", 'name' => 'Test', 'created_at' => now()]);
        $db->insert('user_roles', ['user_id' => $user, 'role_id' => $role]);
        foreach ($codes as $code) $db->insert('role_permissions', ['role_id' => $role, 'permission_id' => $db->value('SELECT id FROM permissions WHERE code = ?', [$code])]);
        return $user;
    };
    $both = $makeUser(['checks.view', 'notifications.view']);
    $checksOnly = $makeUser(['checks.view']);
    $notificationsOnly = $makeUser(['notifications.view']);
    $setting = function (string $key, string $value) use ($db): void {
        $db->execute('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$key, $value]);
    };
    $setting('check_reminder_days', '0');
    $setting('check_overdue_reminder', '0');
    $service = new NotificationService();
    $service->generateCheckReminders();
    $find = fn(string $key) => $db->value('SELECT id FROM notifications WHERE event_key = ?', [$key]);
    $todayKey = "check-reminder:$todayId:$today:0";
    $pastKey = "check-reminder:$pastId:$past:overdue";
    $weekKey = "check-reminder:$weekId:$week:7";
    $notification = $find($todayKey);
    if (!$notification || $find($pastKey) || $find($weekKey)) throw new RuntimeException('Reminder zero settings not respected');
    $recipients = array_map('intval', array_column($db->select('SELECT user_id FROM notification_recipients WHERE notification_id = ?', [$notification]), 'user_id'));
    if (!in_array($both, $recipients, true) || in_array($checksOnly, $recipients, true) || in_array($notificationsOnly, $recipients, true)) throw new RuntimeException('Check reminder recipient access incorrect');
    $service->generateCheckReminders();
    if ((int) $db->value('SELECT COUNT(*) FROM notifications WHERE event_key = ?', [$todayKey]) !== 1) throw new RuntimeException('Reminder duplicated');
    $setting('check_overdue_reminder', '1');
    $service->generateCheckReminders();
    if (!$find($pastKey)) throw new RuntimeException('Enabled overdue reminder missing');
    echo "PASS: check reminder settings, permissions and sequential idempotency\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
