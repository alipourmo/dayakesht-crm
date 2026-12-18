<?php
namespace Dayakesht\Controllers;

use Dayakesht\Services\AuditService;
use Dayakesht\Services\BackupService;
use Throwable;

final class BackupController extends Controller
{
    public function index(): void
    {
        $service = new BackupService();
        $files = array_map(fn($path) => ['name' => basename($path), 'size' => filesize($path), 'date' => date('Y-m-d H:i:s', filemtime($path))], $service->files());
        $this->view('backups/index', ['title' => 'نسخه پشتیبان و بازیابی', 'files' => $files]);
    }

    public function create(): void
    {
        $path = (new BackupService())->create();
        (new AuditService())->log('backup', 'database', null, null, ['file' => basename($path)], 'تهیه نسخه پشتیبان');
        $this->success('نسخه پشتیبان در فضای خصوصی ساخته شد.', 'backups');
    }

    public function download(string $file): void
    {
        $path = (new BackupService())->pathFor($file);
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    public function restore(): void
    {
        $temporary = null;
        $error = null;
        $restored = false;
        try {
            $confirmation = $_POST['confirmation'] ?? null;
            if (!is_string($confirmation) || $confirmation !== 'بازیابی') throw new \RuntimeException('عبارت تأیید بازیابی صحیح نیست.');
            $service = new BackupService();
            $upload = $_FILES['backup'] ?? null;
            if ($upload !== null && (!is_array($upload) || !is_int($upload['error'] ?? null))) throw new \RuntimeException('فایل پشتیبان نامعتبر است.');
            $uploadError = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($uploadError !== UPLOAD_ERR_NO_FILE) {
                if ($uploadError !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null) || !is_int($upload['size'] ?? null) || $upload['size'] < 1 || $upload['size'] > 100 * 1024 * 1024 || !is_uploaded_file($upload['tmp_name'])) throw new \RuntimeException('بارگذاری فایل پشتیبان ناموفق یا نامعتبر است.');
                $directory = dirname(__DIR__, 2) . '/storage/exports';
                if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) throw new \RuntimeException('ایجاد پوشه پشتیبان ناموفق بود.');
                $directory = realpath($directory);
                if ($directory === false) throw new \RuntimeException('پوشه پشتیبان معتبر نیست.');
                $temporary = tempnam($directory, '.restore-upload-');
                if ($temporary === false) { $temporary = null; throw new \RuntimeException('ایجاد فایل موقت ناموفق بود.'); }
                if (dirname($temporary) !== $directory) throw new \RuntimeException('ایجاد فایل موقت در پوشه پشتیبان ناموفق بود.');
                $oldUmask = umask(0077);
                try { $moved = move_uploaded_file($upload['tmp_name'], $temporary); } finally { umask($oldUmask); }
                if (!$moved || !chmod($temporary, 0600)) throw new \RuntimeException('انتقال امن فایل پشتیبان ناموفق بود.');
                $path = $temporary;
            } else {
                $file = $_POST['file'] ?? '';
                if (!is_string($file)) throw new \RuntimeException('نام فایل پشتیبان معتبر نیست.');
                $path = $service->pathFor($file);
            }
            $pre = $service->restore($path, $confirmation);
            $restored = true;
            (new AuditService())->log('restore', 'database', null, null, ['pre_restore_backup' => basename($pre)], 'بازیابی پایگاه داده');
        } catch (Throwable $e) {
            $error = ($restored ? 'بازیابی انجام شد اما ثبت حسابرسی ناموفق بود. ' : '') . $e->getMessage();
        } finally {
            if (is_string($temporary) && is_file($temporary) && !@unlink($temporary)) {
                $error = ($error ? $error . ' ' : ($restored ? 'بازیابی انجام شد. ' : '')) . 'حذف فایل موقت ناموفق بود؛ مسئول سامانه باید فایل ' . basename($temporary) . ' را بررسی کند.';
            }
        }
        if ($error !== null) $this->fail($error, 'backups');
        $this->success('بازیابی انجام شد. یک نسخه پشتیبان خودکار پیش از بازیابی نگهداری شد.', 'backups');
    }
}
