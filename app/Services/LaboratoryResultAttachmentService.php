<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use DomainException;
use InvalidArgumentException;
use RuntimeException;

final class LaboratoryResultAttachmentService
{
    private function authorize(bool $upload = false): void
    {
        if (!AttachmentAccessPolicy::allows('laboratory_result', [Auth::class, 'can']) || ($upload && !Auth::can('lab_results.upload'))) {
            throw new DomainException('شما مجوز دسترسی به فایل نتیجه را ندارید.');
        }
    }

    public function listForCase(int $caseId): array
    {
        $this->authorize();
        if ($caseId < 1) throw new InvalidArgumentException('پرونده معتبر نیست.');
        return App::db()->select("SELECT a.id, a.entity_id result_id, a.original_name, a.created_at FROM attachments a JOIN laboratory_results v ON v.id = a.entity_id JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id WHERE a.entity_type = 'laboratory_result' AND s.consultation_id = ? ORDER BY a.id DESC", [$caseId]);
    }

    public function upload(int $caseId, int $resultId, array $file): int
    {
        $this->authorize(true);
        if ($caseId < 1 || $resultId < 1) throw new InvalidArgumentException('پرونده یا نتیجه معتبر نیست.');
        $db = App::db();
        $pdo = $db->pdo();
        if ($pdo->inTransaction()) throw new RuntimeException('بارگذاری در تراکنش تو در تو مجاز نیست.');
        $path = null; $commitAttempted = false;
        $pdo->beginTransaction();
        try {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$caseId]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], ['resolved', 'closed', 'cancelled'], true)) throw new InvalidArgumentException('برای افزودن فایل ابتدا پرونده را بازگشایی کنید.');
            if (!$db->value('SELECT v.id FROM laboratory_results v JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id WHERE v.id = ? AND s.consultation_id = ? FOR UPDATE', [$resultId, $caseId])) throw new InvalidArgumentException('نتیجه متعلق به این پرونده نیست.');
            $id = (new AttachmentService())->store($file, 'laboratory_result', $resultId, function (string $movedPath) use (&$path): void { $path = $movedPath; });
            if (!$id) throw new InvalidArgumentException('فایل را انتخاب کنید.');
            (new AuditService())->log('upload_lab_result_file', 'consultation', $caseId, null, ['result_id' => $resultId, 'attachment_id' => $id], 'ثبت فایل نتیجه آزمایش');
            $commitAttempted = true; $pdo->commit();
            return $id;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (!$commitAttempted && $path !== null && is_file($path)) unlink($path);
            throw $e;
        }
    }
}
