<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use DomainException;
use InvalidArgumentException;

final class LaboratoryResultService
{
    public const TYPES = ['result' => 'نتیجه', 'correction' => 'اصلاحیه'];

    private function authorize(bool $create = false): void
    {
        if (!Auth::can('consultations.view') || !Auth::can('samples.view') || !Auth::can('lab_requests.view') || !Auth::can('lab_results.view') || ($create && !Auth::can('lab_results.create'))) {
            throw new DomainException('شما مجوز دسترسی به نتیجه آزمایش را ندارید.');
        }
    }

    public function listForCase(int $caseId): array
    {
        $this->authorize();
        if ($caseId < 1) throw new InvalidArgumentException('پرونده معتبر نیست.');
        return App::db()->select('SELECT r.*, req.code request_code, prior.code corrects_code, u.name creator_name FROM laboratory_results r JOIN laboratory_requests req ON req.id = r.laboratory_request_id JOIN consultation_samples s ON s.id = req.sample_id LEFT JOIN laboratory_results prior ON prior.id = r.corrects_result_id LEFT JOIN users u ON u.id = r.created_by WHERE s.consultation_id = ? ORDER BY r.id DESC', [$caseId]);
    }

    public function create(int $caseId, mixed $requestId, string $type, mixed $correctsId, string $jalaliDate, string $text): int
    {
        $this->authorize(true);
        $request = filter_var($requestId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $corrects = ($correctsId === null || $correctsId === '') ? null : filter_var($correctsId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $date = Jalali::parse(trim($jalaliDate));
        $text = trim($text);
        if ($caseId < 1 || !$request || !isset(self::TYPES[$type]) || $corrects === false || ($type === 'result' && $corrects !== null) || ($type === 'correction' && $corrects === null) || $date === null || (int) substr($date, 0, 4) < 1000 || (int) substr($date, 0, 4) > 9999 || substr($date, 0, 10) > today() || $text === '' || mb_strlen($text) > 20000) {
            throw new InvalidArgumentException('نوع، درخواست، تاریخ یا متن نتیجه معتبر نیست.');
        }
        $db = App::db();
        return $db->transaction(function () use ($db, $caseId, $request, $type, $corrects, $date, $text): int {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$caseId]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], ['resolved', 'closed', 'cancelled'], true)) throw new InvalidArgumentException('برای ثبت نتیجه ابتدا پرونده را بازگشایی کنید.');
            if (!$db->value('SELECT r.id FROM laboratory_requests r JOIN consultation_samples s ON s.id = r.sample_id WHERE r.id = ? AND s.consultation_id = ? FOR UPDATE', [$request, $caseId])) throw new InvalidArgumentException('درخواست آزمایش متعلق به این پرونده نیست.');
            if ($corrects !== null && !$db->value('SELECT id FROM laboratory_results WHERE id = ? AND laboratory_request_id = ? FOR UPDATE', [$corrects, $request])) throw new InvalidArgumentException('نتیجه اصلاح‌شونده متعلق به این درخواست نیست.');
            $id = $db->insert('laboratory_results', [
                'code' => 'RES-' . strtoupper(bin2hex(random_bytes(12))), 'laboratory_request_id' => $request,
                'entry_type' => $type, 'corrects_result_id' => $corrects, 'reported_on' => substr($date, 0, 10),
                'result_text' => $text, 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            (new AuditService())->log('record_lab_result', 'consultation', $caseId, null, ['result_id' => $id, 'request_id' => $request, 'entry_type' => $type, 'corrects_result_id' => $corrects], 'ثبت نتیجه یا اصلاحیه آزمایش');
            return $id;
        });
    }
}
