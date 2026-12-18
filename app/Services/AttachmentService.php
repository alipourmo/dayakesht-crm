<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;

final class AttachmentService
{
    private const ALLOWED = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.ms-excel' => 'xls',
    ];

    public function store(array $file, string $entityType, int $entityId, ?callable $onMoved = null): ?int
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new AttachmentUploadException('بارگذاری فایل ناموفق بود.');
        }
        if (($file['size'] ?? 0) > 8 * 1024 * 1024) {
            throw new AttachmentUploadException('حداکثر حجم فایل ۸ مگابایت است.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::ALLOWED[$mime])) {
            throw new AttachmentUploadException('نوع فایل مجاز نیست.');
        }
        $extension = self::ALLOWED[$mime];
        $directory = dirname(__DIR__, 2) . '/storage/private-uploads/' . date('Y/m');
        if (!is_dir($directory)) {
            mkdir($directory, 0750, true);
        }
        $storedName = bin2hex(random_bytes(20)) . '.' . $extension;
        $destination = $directory . '/' . $storedName;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new AttachmentUploadException('ذخیره فایل ناموفق بود.');
        }
        try {
            if ($onMoved !== null) $onMoved($destination);
            if (!chmod($destination, 0640)) throw new AttachmentUploadException('تنظیم دسترسی فایل ناموفق بود.');
            return App::db()->insert('attachments', [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'original_name' => mb_substr((string) $file['name'], 0, 255),
                'stored_name' => date('Y/m') . '/' . $storedName,
                'mime_type' => $mime,
                'size' => (int) $file['size'],
                'uploaded_by' => Auth::id(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            if (is_file($destination)) unlink($destination);
            throw $e;
        }
    }
}
