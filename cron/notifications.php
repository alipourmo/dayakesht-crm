<?php
require dirname(__DIR__) . '/bootstrap/cli.php';
$service = new \Dayakesht\Services\NotificationService();
$checkCount = $service->generateCheckReminders();
$followupCount = $service->generateConsultationFollowupReminders();
echo "Created {$checkCount} check and {$followupCount} consultation follow-up notifications at " . date('c') . "\n";
