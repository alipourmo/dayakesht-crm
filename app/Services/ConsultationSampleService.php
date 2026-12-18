<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use DomainException;
use InvalidArgumentException;

final class ConsultationSampleService
{
    public const TYPES = ['soil' => 'خاک', 'water' => 'آب', 'plant' => 'گیاه', 'other' => 'سایر'];

    private function canView(): bool
    {
        return Auth::can('consultations.view') && Auth::can('samples.view');
    }

    public function listForCase(int $caseId): array
    {
        if (!$this->canView()) throw new DomainException('شما مجوز مشاهده نمونه‌ها را ندارید.');
        if ($caseId < 1) throw new InvalidArgumentException('پرونده معتبر نیست.');
        return App::db()->select('SELECT s.*, u.name creator_name FROM consultation_samples s LEFT JOIN users u ON u.id = s.created_by WHERE s.consultation_id = ? ORDER BY s.id DESC', [$caseId]);
    }

    public function create(int $caseId, string $type, string $description, string $jalaliCollectedOn): int
    {
        if (!$this->canView() || !Auth::can('samples.create')) throw new DomainException('شما مجوز ثبت نمونه را ندارید.');
        $description = trim($description);
        $dateText = trim($jalaliCollectedOn);
        $date = $dateText === '' ? null : Jalali::parse($dateText);
        if ($caseId < 1 || !isset(self::TYPES[$type]) || mb_strlen($description) > 2000 || ($dateText !== '' && ($date === null || (int) substr($date, 0, 4) < 1000 || (int) substr($date, 0, 4) > 9999 || substr($date, 0, 10) > today()))) {
            throw new InvalidArgumentException('نوع، شرح یا تاریخ نمونه‌گیری معتبر نیست.');
        }
        $db = App::db();
        return $db->transaction(function () use ($db, $caseId, $type, $description, $date): int {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$caseId]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], ['resolved', 'closed', 'cancelled'], true)) throw new InvalidArgumentException('برای ثبت نمونه ابتدا پرونده را بازگشایی کنید.');
            $sample = $db->insert('consultation_samples', [
                'code' => 'SMP-' . strtoupper(bin2hex(random_bytes(12))), 'consultation_id' => $caseId,
                'sample_type' => $type, 'description' => $description === '' ? null : $description,
                'collected_on' => $date === null ? null : substr($date, 0, 10), 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            (new AuditService())->log('register_sample', 'consultation', $caseId, null, ['sample_id' => $sample, 'sample_type' => $type], 'ثبت نمونه پرونده مشاوره');
            return $sample;
        });
    }
}
