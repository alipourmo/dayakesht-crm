<?php
require dirname(__DIR__) . '/bootstrap/cli.php';
$count = (new \Dayakesht\Services\NotificationService())->generateCheckReminders();
echo "Created {$count} notifications at " . date('c') . "\n";
