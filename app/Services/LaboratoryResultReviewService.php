<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use DomainException;
use InvalidArgumentException;

/** An internal review is not laboratory authentication or medical approval. */
final class LaboratoryResultReviewService
{
    private function authorize(bool $review = false): void
    {
        if (!AttachmentAccessPolicy::allows('laboratory_result', [Auth::class, 'can']) || ($review && !Auth::can('lab_results.review'))) {
            throw new DomainException('شما مجوز بررسی نتیجه آزمایش را ندارید.');
        }
    }

    public function listForCase(int $caseId): array
    {
        $this->authorize();
        if ($caseId < 1) throw new InvalidArgumentException('پرونده معتبر نیست.');
        return App::db()->select('SELECT rev.*, u.name reviewer_name FROM laboratory_result_reviews rev JOIN laboratory_results v ON v.id = rev.result_id JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id JOIN users u ON u.id = rev.created_by WHERE s.consultation_id = ? ORDER BY rev.id DESC', [$caseId]);
    }

    public function review(int $caseId, int $resultId, string $note): int
    {
        $this->authorize(true);
        $note = trim($note);
        $userId = Auth::id();
        if ($caseId < 1 || $resultId < 1 || !$userId || $note === '' || mb_strlen($note) > 500) throw new InvalidArgumentException('نتیجه یا توضیح بررسی معتبر نیست.');
        $db = App::db();
        return $db->transaction(function () use ($db, $caseId, $resultId, $note, $userId): int {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$caseId]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], ['resolved', 'closed', 'cancelled'], true)) throw new InvalidArgumentException('برای بررسی ابتدا پرونده را بازگشایی کنید.');
            if (!$db->value('SELECT v.id FROM laboratory_results v JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id WHERE v.id = ? AND s.consultation_id = ? FOR UPDATE', [$resultId, $caseId])) throw new InvalidArgumentException('نتیجه متعلق به این پرونده نیست.');
            if ($db->value('SELECT id FROM laboratory_result_reviews WHERE result_id = ? FOR UPDATE', [$resultId])) throw new InvalidArgumentException('بررسی این نتیجه قبلاً ثبت شده است.');
            $id = $db->insert('laboratory_result_reviews', ['result_id' => $resultId, 'note' => $note, 'created_by' => $userId, 'created_at' => now()]);
            (new AuditService())->log('review_lab_result', 'consultation', $caseId, null, ['review_id' => $id, 'result_id' => $resultId], 'ثبت بررسی داخلی نتیجه آزمایش');
            return $id;
        });
    }
}
