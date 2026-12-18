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
    public const NOTE_TYPES = ['initial_diagnosis' => 'تشخیص اولیه', 'final_diagnosis' => 'تشخیص نهایی', 'recommendation' => 'توصیه کارشناسی', 'follow_up' => 'پیگیری', 'note' => 'یادداشت'];
    private const FINAL_STATUSES = ['resolved', 'closed', 'cancelled'];

    public function listCases(string $search = '', string $status = '', int $page = 1): array
    {
        if (!Auth::can('consultations.view')) throw new \DomainException('شما مجوز مشاهده پرونده را ندارید.');
        $search = mb_substr(trim($search), 0, 100);
        if ($status !== '' && !isset(self::STATUSES[$status])) throw new InvalidArgumentException('وضعیت انتخاب‌شده معتبر نیست.');
        $conditions = []; $params = [];
        if ($status !== '') { $conditions[] = 'c.status = ?'; $params[] = $status; }
        if ($search !== '') {
            $needle = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            $conditions[] = "(c.code LIKE ? ESCAPE '!' OR c.title LIKE ? ESCAPE '!' OR p.display_name LIKE ? ESCAPE '!')";
            array_push($params, $needle, $needle, $needle);
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $db = App::db();
        $total = (int) $db->value('SELECT COUNT(*) FROM consultations c JOIN parties p ON p.id = c.party_id' . $where, $params);
        $perPage = 25;
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;
        $rows = $db->select('SELECT c.id, c.code, c.title, c.status, c.priority, c.created_at, p.display_name party_name FROM consultations c JOIN parties p ON p.id = c.party_id' . $where . ' ORDER BY c.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset, $params);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'search' => $search, 'status' => $status];
    }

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

    public static function detailsVersion(array $case): string
    {
        return hash('sha256', json_encode(array_map(static fn($key) => $case[$key], ['title', 'description', 'request_type', 'source', 'priority']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function updateDetails(int $id, array $data): void
    {
        if (!Auth::can('consultations.view') || !Auth::can('consultations.update')) throw new \DomainException('شما مجوز ویرایش پرونده را ندارید.');
        $title = trim((string) ($data['title'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $type = (string) ($data['request_type'] ?? '');
        $source = (string) ($data['source'] ?? '');
        $priority = (string) ($data['priority'] ?? '');
        $version = (string) ($data['version'] ?? '');
        if ($id < 1 || $title === '' || mb_strlen($title) > 255 || $description === '' || mb_strlen($description) > 20000 || !isset(self::TYPES[$type], self::SOURCES[$source], self::PRIORITIES[$priority])) {
            throw new InvalidArgumentException('اطلاعات پرونده مشاوره معتبر یا کامل نیست.');
        }
        $db = App::db();
        $db->transaction(function () use ($db, $id, $title, $description, $type, $source, $priority, $version): void {
            $case = $db->one('SELECT status, title, description, request_type, source, priority FROM consultations WHERE id = ? FOR UPDATE', [$id]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], self::FINAL_STATUSES, true)) throw new InvalidArgumentException('برای ویرایش ابتدا پرونده را بازگشایی کنید.');
            if (!hash_equals(self::detailsVersion($case), $version)) throw new InvalidArgumentException('اطلاعات پرونده تغییر کرده است؛ صفحه را تازه‌سازی و دوباره تلاش کنید.');
            unset($case['status']);
            $new = ['title' => $title, 'description' => $description, 'request_type' => $type, 'source' => $source, 'priority' => $priority];
            $oldChanges = []; $newChanges = [];
            foreach ($new as $key => $value) {
                if ($case[$key] !== $value) { $oldChanges[$key] = $case[$key]; $newChanges[$key] = $value; }
            }
            if (!$newChanges) return;
            $db->update('consultations', $newChanges + ['updated_at' => now()], 'id = ?', [$id]);
            (new AuditService())->log('update', 'consultation', $id, $oldChanges, $newChanges, 'ویرایش اطلاعات پرونده مشاوره');
        });
    }

    public function notes(int $id): array
    {
        if (!Auth::can('consultations.view')) throw new \DomainException('شما مجوز مشاهده پرونده را ندارید.');
        $sql = 'SELECT n.*, u.name user_name FROM consultation_notes n LEFT JOIN users u ON u.id = n.created_by WHERE n.consultation_id = ?';
        if (!Auth::can('consultations.view_internal_notes')) $sql .= ' AND n.is_internal = 0';
        return App::db()->select($sql . ' ORDER BY n.id DESC', [$id]);
    }

    public function addNote(int $id, string $type, string $body, bool $internal): int
    {
        if (!Auth::can('consultations.view') || !Auth::can('consultations.edit')) throw new \DomainException('شما مجوز ثبت بررسی مشاوره را ندارید.');
        if ($internal && !Auth::can('consultations.view_internal_notes')) throw new \DomainException('ثبت یادداشت داخلی نیازمند مجوز جداگانه است.');
        $body = trim($body);
        if ($id < 1 || !isset(self::NOTE_TYPES[$type]) || $body === '' || mb_strlen($body) > 20000) throw new InvalidArgumentException('نوع یا متن یادداشت معتبر نیست.');
        $db = App::db();
        return $db->transaction(function () use ($db, $id, $type, $body, $internal): int {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$id]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], self::FINAL_STATUSES, true)) throw new InvalidArgumentException('برای ثبت بررسی ابتدا پرونده را بازگشایی کنید.');
            $note = $db->insert('consultation_notes', ['consultation_id' => $id, 'note_type' => $type, 'body' => $body, 'is_internal' => $internal ? 1 : 0, 'created_by' => Auth::id(), 'created_at' => now()]);
            (new AuditService())->log('add_note', 'consultation', $id, null, ['note_id' => $note, 'note_type' => $type, 'is_internal' => $internal], 'ثبت بررسی یا پیگیری مشاوره');
            return $note;
        });
    }

    public function assign(int $id, ?int $assignee): void
    {
        if (!Auth::can('consultations.assign')) throw new \DomainException('شما مجوز تخصیص پرونده را ندارید.');
        if ($id < 1 || ($assignee !== null && $assignee < 1)) throw new InvalidArgumentException('کارشناس انتخاب‌شده معتبر نیست.');
        $db = App::db();
        $db->transaction(function () use ($db, $id, $assignee): void {
            $case = $db->one('SELECT code, status, assigned_user_id FROM consultations WHERE id = ? FOR UPDATE', [$id]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], self::FINAL_STATUSES, true)) throw new InvalidArgumentException('برای تغییر کارشناس ابتدا پرونده را بازگشایی کنید.');
            $previous = $case['assigned_user_id'] === null ? null : (int) $case['assigned_user_id'];
            if ($assignee === $previous) return;
            if ($assignee !== null && !$db->value("SELECT u.id FROM users u WHERE u.id = ? AND u.is_active = 1 AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE ur.user_id = u.id AND p.code IN ('*', 'consultations.view'))", [$assignee])) {
                throw new InvalidArgumentException('کارشناس باید فعال و دارای مجوز مشاهده مشاوره باشد.');
            }
            $db->update('consultations', ['assigned_user_id' => $assignee, 'updated_at' => now()], 'id = ?', [$id]);
            $event = $db->insert('consultation_assignment_history', ['consultation_id' => $id, 'from_user_id' => $previous, 'to_user_id' => $assignee, 'changed_by' => Auth::id(), 'created_at' => now()]);
            if ($assignee !== null) {
                $notification = $db->insert('notifications', [
                    'type' => 'consultation_assigned', 'title' => 'پرونده مشاوره به شما تخصیص یافت',
                    'body' => 'پرونده ' . $case['code'] . ' به شما ارجاع شد.', 'entity_type' => 'consultation',
                    'entity_id' => $id, 'event_key' => 'consultation-assignment:' . $event, 'created_at' => now(),
                ]);
                $db->insert('notification_recipients', ['notification_id' => $notification, 'user_id' => $assignee]);
                $db->insert('notification_logs', ['notification_id' => $notification, 'channel' => 'panel', 'status' => 'created', 'created_at' => now()]);
            }
            (new AuditService())->log('assign', 'consultation', $id, ['assigned_user_id' => $previous], ['assigned_user_id' => $assignee], 'تغییر کارشناس پرونده');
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
