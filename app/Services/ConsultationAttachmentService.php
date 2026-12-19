<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use DomainException;
use InvalidArgumentException;
use RuntimeException;

final class ConsultationAttachmentService
{
    public function upload(int $caseId, array $file): int
    {
        if (!Auth::can('consultations.view') || !Auth::can('consultations.upload')) throw new DomainException('شما مجوز بارگذاری پیوست را ندارید.');
        if ($caseId < 1) throw new InvalidArgumentException('پرونده معتبر نیست.');
        $db = App::db();
        $pdo = $db->pdo();
        // Cleanup cannot be safely coordinated with a caller's later rollback.
        if ($pdo->inTransaction()) throw new RuntimeException('بارگذاری در تراکنش تو در تو مجاز نیست.');
        $path = null;
        $commitAttempted = false;
        $pdo->beginTransaction();
        try {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$caseId]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], ['resolved', 'closed', 'cancelled'], true)) throw new InvalidArgumentException('برای افزودن پیوست ابتدا پرونده را بازگشایی کنید.');
            $attachmentId = (new AttachmentService())->store($file, 'consultation', $caseId, function (string $movedPath) use (&$path): void { $path = $movedPath; });
            if (!$attachmentId) throw new InvalidArgumentException('فایل را انتخاب کنید.');
            (new AuditService())->log('upload_attachment', 'consultation', $caseId, null, ['attachment_id' => $attachmentId], 'ثبت پیوست پرونده مشاوره');
            $commitAttempted = true;
            $pdo->commit();
            return $attachmentId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // A failed commit can have an unknown outcome. Preserve the private
            // file rather than risk deleting one whose database row committed.
            if (!$commitAttempted && $path !== null && is_file($path)) unlink($path);
            throw $e;
        }
    }
}
