<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use InvalidArgumentException;

final class ConsultationService
{
    public const TYPES = ['disease' => 'بیماری', 'pest' => 'آفت', 'nutrition' => 'تغذیه', 'soil' => 'خاک', 'water' => 'آب', 'environment' => 'تنش محیطی', 'other' => 'سایر'];
    public const SOURCES = ['phone' => 'تلفن', 'website' => 'سایت', 'in_person' => 'مراجعه حضوری', 'social' => 'شبکه اجتماعی', 'referral' => 'ارجاع', 'other' => 'سایر'];
    public const PRIORITIES = ['low' => 'کم', 'normal' => 'عادی', 'high' => 'بالا', 'urgent' => 'فوری'];

    public function create(array $data): int
    {
        $partyId = filter_var($data['party_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $farmRaw = $data['farm_id'] ?? null;
        $farmId = ($farmRaw === null || $farmRaw === '') ? null : filter_var($farmRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $title = trim((string) ($data['title'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $type = (string) ($data['request_type'] ?? '');
        $source = (string) ($data['source'] ?? '');
        $priority = (string) ($data['priority'] ?? '');
        if (!$partyId || $farmId === false || $title === '' || mb_strlen($title) > 255 || $description === '' || mb_strlen($description) > 20000 ||
            !isset(self::TYPES[$type], self::SOURCES[$source], self::PRIORITIES[$priority])) {
            throw new InvalidArgumentException('اطلاعات پرونده مشاوره معتبر یا کامل نیست.');
        }
        $db = App::db();
        return $db->transaction(function () use ($db, $partyId, $farmId, $title, $description, $type, $source, $priority): int {
            if (!$db->value('SELECT id FROM parties WHERE id = ? AND is_active = 1', [$partyId])) {
                throw new InvalidArgumentException('شخص انتخاب‌شده فعال یا معتبر نیست.');
            }
            if ($farmId !== null && !$db->value('SELECT id FROM farms WHERE id = ? AND is_active = 1', [$farmId])) {
                throw new InvalidArgumentException('مزرعه انتخاب‌شده فعال یا معتبر نیست.');
            }
            $id = $db->insert('consultations', [
                'code' => 'CON-' . strtoupper(bin2hex(random_bytes(12))), 'party_id' => $partyId, 'farm_id' => $farmId,
                'title' => $title, 'request_type' => $type, 'source' => $source, 'description' => $description,
                'priority' => $priority, 'status' => 'new', 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            $db->insert('consultation_status_history', [
                'consultation_id' => $id, 'from_status' => null, 'to_status' => 'new',
                'note' => 'ثبت پرونده', 'changed_by' => Auth::id(), 'created_at' => now(),
            ]);
            (new AuditService())->log('create', 'consultation', $id, null, ['party_id' => $partyId, 'farm_id' => $farmId], 'ثبت پرونده مشاوره');
            return $id;
        });
    }
}
