<?php
require dirname(__DIR__) . '/bootstrap/cli.php';
$service = new \Dayakesht\Services\BackupService();
$path = $service->create();
echo "Backup created: {$path}\n";
// نگهداری ۱۴ نسخه آخر؛ حذف فقط فایل‌های قدیمی الگوی پشتیبان.
$files = $service->files();
foreach (array_slice($files, 14) as $old) {
    if (is_file($old) && str_starts_with(basename($old), 'dayakesht-')) {
        unlink($old);
    }
}
