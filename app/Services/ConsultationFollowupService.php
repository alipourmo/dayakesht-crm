<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use DomainException;
use InvalidArgumentException;

final class ConsultationFollowupService
{
    public const STATUSES = ['open' => 'باز', 'done' => 'انجام‌شده', 'cancelled' => 'لغوشده'];
    private const FINAL_CASE_STATUSES = ['resolved', 'closed', 'cancelled'];

    private function authorize(): void
    {
        if (!Auth::can('consultations.view') || !Auth::can('consultations.manage_followups')) {
            throw new DomainException('شما مجوز مدیریت پیگیری را ندارید.');
        }
    }

    public function myOpenFollowups(): array
    {
        if (!Auth::can('consultations.view')) throw new DomainException('شما مجوز مشاهده پرونده را ندارید.');
        return App::db()->select("SELECT f.id, f.consultation_id, f.description, f.due_on, c.code, c.title, c.status case_status FROM consultation_followups f JOIN consultations c ON c.id = f.consultation_id WHERE f.assigned_user_id = ? AND f.status = 'open' ORDER BY f.due_on, f.id LIMIT 200", [Auth::id()]);
    }

    /** Cross-user management queue; case permissions apply to all records. */
    public function search(string $search = '', string $status = 'open', int $page = 1): array
    {
        $this->authorize();
        $search = mb_substr(trim($search), 0, 100);
        if ($status !== '' && !isset(self::STATUSES[$status])) throw new InvalidArgumentException('وضعیت پیگیری معتبر نیست.');
        $conditions = []; $params = [];
        if ($status !== '') { $conditions[] = 'f.status = ?'; $params[] = $status; }
        if ($search !== '') {
            $needle = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            $conditions[] = "(c.code LIKE ? ESCAPE '!' OR c.title LIKE ? ESCAPE '!' OR u.name LIKE ? ESCAPE '!')";
            array_push($params, $needle, $needle, $needle);
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $from = ' FROM consultation_followups f JOIN consultations c ON c.id = f.consultation_id JOIN users u ON u.id = f.assigned_user_id';
        $db = App::db();
        $total = (int) $db->value('SELECT COUNT(*)' . $from . $where, $params);
        $perPage = 25; $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $rows = $db->select('SELECT f.id, f.description, f.due_on, f.status, c.id case_id, c.code case_code, c.title case_title, c.status case_status, u.name assignee_name' . $from . $where . ' ORDER BY f.due_on, f.id LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $params);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'search' => $search, 'status' => $status];
    }

    public function create(int $caseId, string $description, string $jalaliDueDate, mixed $assignedUser): int
    {
        $this->authorize();
        $description = trim($description);
        $user = filter_var($assignedUser, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $due = Jalali::parse($jalaliDueDate);
        if ($caseId < 1 || $description === '' || mb_strlen($description) > 2000 || !$user || !$due || (int) substr($due, 0, 4) < 1000 || (int) substr($due, 0, 4) > 9999) {
            throw new InvalidArgumentException('شرح، تاریخ شمسی یا مسئول پیگیری معتبر نیست.');
        }
        $db = App::db();
        return $db->transaction(function () use ($db, $caseId, $description, $user, $due): int {
            $case = $db->one('SELECT status, code FROM consultations WHERE id = ? FOR UPDATE', [$caseId]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], self::FINAL_CASE_STATUSES, true)) throw new InvalidArgumentException('برای ثبت پیگیری ابتدا پرونده را بازگشایی کنید.');
            if (!$db->value("SELECT u.id FROM users u WHERE u.id = ? AND u.is_active = 1 AND EXISTS (SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE ur.user_id = u.id AND p.code IN ('*', 'consultations.view'))", [$user])) {
                throw new InvalidArgumentException('مسئول پیگیری باید فعال و دارای مجوز مشاهده پرونده باشد.');
            }
            $followupId = $db->insert('consultation_followups', [
                'consultation_id' => $caseId, 'description' => $description, 'due_on' => substr($due, 0, 10),
                'assigned_user_id' => $user, 'status' => 'open', 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            $notification = $db->insert('notifications', [
                'type' => 'consultation_followup_assigned', 'title' => 'پیگیری مشاوره به شما تخصیص یافت',
                'body' => 'پیگیری پرونده ' . $case['code'] . ' به شما تخصیص یافت.', 'entity_type' => 'consultation',
                'entity_id' => $caseId, 'event_key' => 'consultation-followup:' . $followupId, 'created_at' => now(),
            ]);
            $db->insert('notification_recipients', ['notification_id' => $notification, 'user_id' => $user]);
            $db->insert('notification_logs', ['notification_id' => $notification, 'channel' => 'panel', 'status' => 'created', 'created_at' => now()]);
            (new AuditService())->log('create_followup', 'consultation', $caseId, null, ['followup_id' => $followupId, 'assigned_user_id' => $user, 'due_on' => substr($due, 0, 10)], 'ثبت پیگیری مشاوره');
            return $followupId;
        });
    }

    public function finish(int $caseId, int $followupId, string $status): void
    {
        $this->authorize();
        if ($caseId < 1 || $followupId < 1 || !in_array($status, ['done', 'cancelled'], true)) throw new InvalidArgumentException('وضعیت پیگیری معتبر نیست.');
        $db = App::db();
        $db->transaction(function () use ($db, $caseId, $followupId, $status): void {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$caseId]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], self::FINAL_CASE_STATUSES, true)) throw new InvalidArgumentException('برای تغییر پیگیری ابتدا پرونده را بازگشایی کنید.');
            $followup = $db->one('SELECT status FROM consultation_followups WHERE id = ? AND consultation_id = ? FOR UPDATE', [$followupId, $caseId]);
            if (!$followup || $followup['status'] !== 'open') throw new InvalidArgumentException('پیگیری باز برای این پرونده یافت نشد.');
            $db->update('consultation_followups', ['status' => $status, 'completed_by' => Auth::id(), 'completed_at' => now()], 'id = ?', [$followupId]);
            (new AuditService())->log('finish_followup', 'consultation', $caseId, ['followup_id' => $followupId, 'status' => 'open'], ['followup_id' => $followupId, 'status' => $status], 'تعیین وضعیت پیگیری مشاوره');
        });
    }
}
