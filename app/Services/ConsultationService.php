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
    public const STATUSES = [
        'new' => 'جدید', 'reviewing' => 'در حال بررسی اولیه', 'awaiting_info' => 'نیازمند اطلاعات بیشتر',
        'awaiting_sample' => 'منتظر نمونه', 'awaiting_lab' => 'در انتظار آزمایش', 'assigned' => 'ارجاع‌شده',
        'in_progress' => 'در حال بررسی', 'follow_up' => 'نیازمند پیگیری', 'resolved' => 'حل‌شده',
        'closed' => 'بسته‌شده', 'cancelled' => 'لغوشده',
    ];
    private const FINAL_STATUSES = ['resolved', 'closed', 'cancelled'];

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
            if ($farmId !== null && !$db->value('SELECT id FROM farms WHERE id = ? AND party_id = ? AND is_active = 1', [$farmId, $partyId])) {
                throw new InvalidArgumentException('مزرعه باید فعال و متعلق به شخص درخواست‌دهنده باشد.');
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

    public function changeStatus(int $id, string $to, string $note = ''): void
    {
        if (!Auth::can('consultations.manage_status')) {
            throw new \DomainException('شما مجوز تغییر وضعیت پرونده را ندارید.');
        }
        $note = trim($note);
        if ($id < 1 || !isset(self::STATUSES[$to]) || mb_strlen($note) > 2000) {
            throw new InvalidArgumentException('وضعیت یا توضیح واردشده معتبر نیست.');
        }
        $db = App::db();
        $db->transaction(function () use ($db, $id, $to, $note): void {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$id]);
            if (!$case || !isset(self::STATUSES[$case['status']])) {
                throw new InvalidArgumentException('پرونده یا وضعیت فعلی معتبر نیست.');
            }
            $from = $case['status'];
            if ($from === $to) throw new InvalidArgumentException('وضعیت جدید با وضعیت فعلی یکسان است.');
            $fromFinal = in_array($from, self::FINAL_STATUSES, true);
            $toFinal = in_array($to, self::FINAL_STATUSES, true);
            if ($fromFinal && $toFinal && !($from === 'resolved' && $to === 'closed')) {
                throw new InvalidArgumentException('برای تغییر این وضعیت ابتدا پرونده را بازگشایی کنید.');
            }
            if ($fromFinal && !$toFinal && !Auth::can('consultations.reopen')) {
                throw new \DomainException('بازگشایی پرونده به مجوز جداگانه نیاز دارد.');
            }
            if ($toFinal && !Auth::can('consultations.close')) {
                throw new \DomainException('حل، بستن یا لغو پرونده به مجوز جداگانه نیاز دارد.');
            }
            $db->update('consultations', ['status' => $to, 'updated_at' => now()], 'id = ?', [$id]);
            $db->insert('consultation_status_history', [
                'consultation_id' => $id, 'from_status' => $from, 'to_status' => $to,
                'note' => $note ?: null, 'changed_by' => Auth::id(), 'created_at' => now(),
            ]);
            (new AuditService())->log('status_change', 'consultation', $id, ['status' => $from], ['status' => $to], 'تغییر وضعیت پرونده مشاوره');
        });
    }
}
