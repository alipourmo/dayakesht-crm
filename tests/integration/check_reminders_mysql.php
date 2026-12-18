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
    // Simulate an old notification recipient who never had check access.
    $db->insert('notification_recipients', ['notification_id' => $notification, 'user_id' => $notificationsOnly]);
    if ($service->forUser($notificationsOnly) !== [] || $service->unreadForUser($notificationsOnly) !== [] || $service->unreadCount($notificationsOnly) !== 0) throw new RuntimeException('Legacy check recipient can read private details');
    if (count($service->forUser($both)) !== 1 || $service->unreadCount($both) !== 1) throw new RuntimeException('Eligible recipient cannot read notification');
    // A revoked grant must take effect on old notifications, not only new ones.
    $db->execute("DELETE rp FROM role_permissions rp JOIN user_roles ur ON ur.role_id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=? AND p.code='checks.view'", [$both]);
    if ($service->forUser($both) !== [] || $service->unreadForUser($both) !== [] || $service->unreadCount($both) !== 0) throw new RuntimeException('Revoked check permission still exposes notification');
    $db->execute("INSERT INTO role_permissions (role_id, permission_id) SELECT ur.role_id, p.id FROM user_roles ur JOIN permissions p ON p.code='checks.view' WHERE ur.user_id=?", [$both]);
    if (count($service->forUser($both)) !== 1) throw new RuntimeException('Restored check permission not applied');
    // Consultation notifications also require current consultation access.
    $caseNotice = $db->insert('notifications', ['type' => 'consultation_assigned', 'title' => 'Test', 'body' => 'Private case', 'entity_type' => 'consultation', 'entity_id' => 1, 'created_at' => now()]);
    $db->insert('notification_recipients', ['notification_id' => $caseNotice, 'user_id' => $both]);
    if (count($service->forUser($both)) !== 1 || $service->unreadCount($both) !== 1) throw new RuntimeException('Consultation notification visible without permission');
    $service->markRead($caseNotice, $both);
    $service->markAllRead($both);
    if ($db->value('SELECT read_at FROM notification_recipients WHERE notification_id=? AND user_id=?', [$caseNotice, $both]) !== null) throw new RuntimeException('Hidden notification marked read');
    if ($service->unreadCount($both) !== 0) throw new RuntimeException('Visible notification not marked read');
    $db->execute('UPDATE notification_recipients SET read_at=NULL WHERE notification_id=? AND user_id=?', [$notification, $both]);
    $db->execute("INSERT IGNORE INTO permissions (code, name, module) VALUES ('consultations.view','Test','test')");
    $db->execute("INSERT INTO role_permissions (role_id, permission_id) SELECT ur.role_id, p.id FROM user_roles ur JOIN permissions p ON p.code='consultations.view' WHERE ur.user_id=?", [$both]);
    if (count($service->forUser($both)) !== 2 || $service->unreadCount($both) !== 2) throw new RuntimeException('Consultation notification not visible with permission');
    $db->update('users', ['is_active' => 0], 'id=?', [$both]);
    if ($service->forUser($both) !== [] || $service->unreadCount($both) !== 0) throw new RuntimeException('Inactive user can see notifications');
    $db->update('users', ['is_active' => 1], 'id=?', [$both]);
    $service->generateCheckReminders();
    if ((int) $db->value('SELECT COUNT(*) FROM notifications WHERE event_key = ?', [$todayKey]) !== 1) throw new RuntimeException('Reminder duplicated');
    $setting('check_overdue_reminder', '1');
    $service->generateCheckReminders();
    if (!$find($pastKey)) throw new RuntimeException('Enabled overdue reminder missing');
    echo "PASS: check reminder settings, permissions and sequential idempotency\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
