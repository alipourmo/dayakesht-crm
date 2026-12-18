<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use DomainException;
use InvalidArgumentException;

/** Manual attestation only; no claim of laboratory verification or chain of custody. */
final class LaboratoryDeliveryService
{
    private function authorize(bool $create = false): void
    {
        if (!Auth::can('consultations.view') || !Auth::can('samples.view') || !Auth::can('lab_requests.view') || !Auth::can('lab_deliveries.view') || ($create && !Auth::can('lab_deliveries.create'))) {
            throw new DomainException('شما مجوز دسترسی به تحویل نمونه را ندارید.');
        }
    }

    public function listForCase(int $caseId): array
    {
        $this->authorize();
        if ($caseId < 1) throw new InvalidArgumentException('پرونده معتبر نیست.');
        return App::db()->select('SELECT d.*, r.code request_code, s.code sample_code, p.display_name laboratory_name, u.name creator_name FROM laboratory_deliveries d JOIN laboratory_requests r ON r.id = d.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id JOIN parties p ON p.id = r.laboratory_party_id LEFT JOIN users u ON u.id = d.created_by WHERE s.consultation_id = ? ORDER BY d.id DESC', [$caseId]);
    }

    public function create(int $caseId, mixed $requestId, string $deliveredOn, string $recipient): int
    {
        $this->authorize(true);
        $request = filter_var($requestId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $date = Jalali::parse(trim($deliveredOn));
        $recipient = trim($recipient);
        if ($caseId < 1 || !$request || $date === null || (int) substr($date, 0, 4) < 1000 || (int) substr($date, 0, 4) > 9999 || substr($date, 0, 10) > today() || $recipient === '' || mb_strlen($recipient) > 190) {
            throw new InvalidArgumentException('درخواست، تاریخ تحویل یا نام تحویل‌گیرنده معتبر نیست.');
        }
        $db = App::db();
        return $db->transaction(function () use ($db, $caseId, $request, $date, $recipient): int {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$caseId]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], ['resolved', 'closed', 'cancelled'], true)) throw new InvalidArgumentException('برای ثبت تحویل ابتدا پرونده را بازگشایی کنید.');
            $labRequest = $db->one('SELECT r.id, r.requested_on FROM laboratory_requests r JOIN consultation_samples s ON s.id = r.sample_id WHERE r.id = ? AND s.consultation_id = ? FOR UPDATE', [$request, $caseId]);
            if (!$labRequest) throw new InvalidArgumentException('درخواست متعلق به این پرونده نیست.');
            if (substr($date, 0, 10) < $labRequest['requested_on']) throw new InvalidArgumentException('تاریخ تحویل نمی‌تواند پیش از درخواست باشد.');
            if ($db->value('SELECT id FROM laboratory_deliveries WHERE laboratory_request_id = ? FOR UPDATE', [$request])) throw new InvalidArgumentException('تحویل این درخواست قبلاً ثبت شده است.');
            $id = $db->insert('laboratory_deliveries', ['laboratory_request_id' => $request, 'delivered_on' => substr($date, 0, 10), 'recipient_name' => $recipient, 'created_by' => Auth::id(), 'created_at' => now()]);
            (new AuditService())->log('create_lab_delivery', 'consultation', $caseId, null, ['delivery_id' => $id, 'request_id' => $request], 'ثبت تحویل نمونه');
            return $id;
        });
    }
}
