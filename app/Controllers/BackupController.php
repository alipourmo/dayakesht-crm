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
        try {
            $service = new BackupService();
            $path = null;
            if (!empty($_FILES['backup']['tmp_name'])) {
                if (!is_uploaded_file($_FILES['backup']['tmp_name']) || $_FILES['backup']['size'] > 100 * 1024 * 1024) throw new \RuntimeException('فایل پشتیبان نامعتبر است.');
                $name = 'uploaded-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.sql';
                $path = dirname(__DIR__, 2) . '/storage/exports/' . $name;
                move_uploaded_file($_FILES['backup']['tmp_name'], $path);
            } else {
                $path = $service->pathFor((string) ($_POST['file'] ?? ''));
            }
            $pre = $service->restore($path, (string) ($_POST['confirmation'] ?? ''));
            (new AuditService())->log('restore', 'database', null, null, ['pre_restore_backup' => basename($pre)], 'بازیابی پایگاه داده');
            $this->success('بازیابی انجام شد. یک نسخه پشتیبان خودکار پیش از بازیابی نگهداری شد.', 'backups');
        } catch (Throwable $e) {
            $this->fail($e->getMessage(), 'backups');
        }
    }
}
