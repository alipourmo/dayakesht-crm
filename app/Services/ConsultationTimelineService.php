<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use DomainException;
use InvalidArgumentException;

final class ConsultationTimelineService
{
    /** Metadata only; private note events are omitted unless the viewer has their permission. */
    public function events(int $caseId): array
    {
        if (!Auth::can('consultations.view')) throw new DomainException('شما مجوز مشاهده پرونده را ندارید.');
        if ($caseId < 1) throw new InvalidArgumentException('پرونده معتبر نیست.');
        $db = App::db();
        $events = [];
        $add = static function (string $kind, array $rows, callable $label) use (&$events): void {
            foreach ($rows as $row) {
                $events[] = ['kind' => $kind, 'id' => (int) $row['id'], 'created_at' => $row['event_at'], 'actor' => $row['actor'] ?: '—', 'label' => $label($row)];
            }
        };
        $rows = $db->select('SELECT h.id, h.created_at event_at, h.from_status, h.to_status, u.name actor FROM consultation_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.consultation_id = ? ORDER BY h.id DESC LIMIT 200', [$caseId]);
        $add('status', $rows, static function (array $r): string {
            $to = ConsultationService::STATUSES[$r['to_status']] ?? $r['to_status'];
            return $r['from_status'] === null ? 'ثبت پرونده — ' . $to : 'تغییر وضعیت: ' . (ConsultationService::STATUSES[$r['from_status']] ?? $r['from_status']) . ' ← ' . $to;
        });
        $rows = $db->select('SELECT h.id, h.created_at event_at, u.name actor, a.name from_name, b.name to_name FROM consultation_assignment_history h LEFT JOIN users u ON u.id = h.changed_by LEFT JOIN users a ON a.id = h.from_user_id LEFT JOIN users b ON b.id = h.to_user_id WHERE h.consultation_id = ? ORDER BY h.id DESC LIMIT 200', [$caseId]);
        $add('assignment', $rows, static fn(array $r): string => 'تخصیص کارشناس: ' . ($r['from_name'] ?: 'بدون کارشناس') . ' ← ' . ($r['to_name'] ?: 'بدون کارشناس'));
        $sql = 'SELECT n.id, n.created_at event_at, n.note_type, n.is_internal, u.name actor FROM consultation_notes n LEFT JOIN users u ON u.id = n.created_by WHERE n.consultation_id = ?';
        if (!Auth::can('consultations.view_internal_notes')) $sql .= ' AND n.is_internal = 0';
        $rows = $db->select($sql . ' ORDER BY n.id DESC LIMIT 200', [$caseId]);
        $add('note', $rows, static fn(array $r): string => 'ثبت ' . (ConsultationService::NOTE_TYPES[$r['note_type']] ?? $r['note_type']) . ($r['is_internal'] ? ' (داخلی)' : ''));
        $rows = $db->select('SELECT f.id, f.created_at event_at, u.name actor FROM consultation_followups f LEFT JOIN users u ON u.id = f.created_by WHERE f.consultation_id = ? ORDER BY f.id DESC LIMIT 200', [$caseId]);
        $add('followup_created', $rows, static fn(array $r): string => 'ثبت پیگیری');
        $rows = $db->select('SELECT f.id, f.completed_at event_at, f.status, u.name actor FROM consultation_followups f LEFT JOIN users u ON u.id = f.completed_by WHERE f.consultation_id = ? AND f.completed_at IS NOT NULL ORDER BY f.completed_at DESC, f.id DESC LIMIT 200', [$caseId]);
        $add('followup_finished', $rows, static fn(array $r): string => 'پیگیری ' . (ConsultationFollowupService::STATUSES[$r['status']] ?? $r['status']));
        $rows = $db->select("SELECT a.id, a.created_at event_at, u.name actor FROM attachments a LEFT JOIN users u ON u.id = a.uploaded_by WHERE a.entity_type = 'consultation' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 200", [$caseId]);
        $add('attachment', $rows, static fn(array $r): string => 'ثبت پیوست');
        if (Auth::can('samples.view')) {
            $rows = $db->select('SELECT s.id, s.created_at event_at, u.name actor FROM consultation_samples s LEFT JOIN users u ON u.id = s.created_by WHERE s.consultation_id = ? ORDER BY s.id DESC LIMIT 200', [$caseId]);
            $add('sample', $rows, static fn(array $r): string => 'ثبت نمونه');
            if (Auth::can('lab_requests.view')) {
                $rows = $db->select('SELECT r.id, r.created_at event_at, u.name actor FROM laboratory_requests r JOIN consultation_samples s ON s.id = r.sample_id LEFT JOIN users u ON u.id = r.created_by WHERE s.consultation_id = ? ORDER BY r.id DESC LIMIT 200', [$caseId]);
                $add('lab_request', $rows, static fn(array $r): string => 'ثبت درخواست آزمایش');
                if (Auth::can('lab_deliveries.view')) {
                    $rows = $db->select('SELECT d.id, d.created_at event_at, u.name actor FROM laboratory_deliveries d JOIN laboratory_requests r ON r.id = d.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id LEFT JOIN users u ON u.id = d.created_by WHERE s.consultation_id = ? ORDER BY d.id DESC LIMIT 200', [$caseId]);
                    $add('lab_delivery', $rows, static fn(array $r): string => 'ثبت تحویل نمونه');
                    $rows = $db->select('SELECT c.id, c.created_at event_at, u.name actor FROM laboratory_delivery_corrections c JOIN laboratory_deliveries d ON d.id = c.delivery_id JOIN laboratory_requests r ON r.id = d.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id LEFT JOIN users u ON u.id = c.created_by WHERE s.consultation_id = ? ORDER BY c.id DESC LIMIT 200', [$caseId]);
                    $add('lab_delivery_correction', $rows, static fn(array $r): string => 'ثبت اصلاحیه تحویل نمونه');
                }
                if (Auth::can('lab_results.view')) {
                    $rows = $db->select('SELECT v.id, v.created_at event_at, u.name actor FROM laboratory_results v JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id LEFT JOIN users u ON u.id = v.created_by WHERE s.consultation_id = ? ORDER BY v.id DESC LIMIT 200', [$caseId]);
                    $add('lab_result', $rows, static fn(array $r): string => 'ثبت نتیجه یا اصلاحیه آزمایش');
                    $rows = $db->select("SELECT a.id, a.created_at event_at, u.name actor FROM attachments a JOIN laboratory_results v ON v.id = a.entity_id JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id LEFT JOIN users u ON u.id = a.uploaded_by WHERE a.entity_type = 'laboratory_result' AND s.consultation_id = ? ORDER BY a.id DESC LIMIT 200", [$caseId]);
                    $add('lab_result_attachment', $rows, static fn(array $r): string => 'ثبت فایل نتیجه آزمایش');
                    $rows = $db->select('SELECT rev.id, rev.created_at event_at, u.name actor FROM laboratory_result_reviews rev JOIN laboratory_results v ON v.id = rev.result_id JOIN laboratory_requests r ON r.id = v.laboratory_request_id JOIN consultation_samples s ON s.id = r.sample_id JOIN users u ON u.id = rev.created_by WHERE s.consultation_id = ? ORDER BY rev.id DESC LIMIT 200', [$caseId]);
                    $add('lab_result_review', $rows, static fn(array $r): string => 'ثبت بررسی داخلی نتیجه آزمایش');
                }
            }
        }
        $rows = $db->select("SELECT a.id, a.created_at event_at, u.name actor FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.entity_type = 'consultation' AND a.entity_id = ? AND a.action = 'update' ORDER BY a.id DESC LIMIT 200", [$caseId]);
        $add('details_updated', $rows, static fn(array $r): string => 'ویرایش اطلاعات پرونده');
        usort($events, static fn(array $a, array $b): int => strcmp($b['created_at'], $a['created_at']) ?: strcmp($a['kind'], $b['kind']) ?: ($b['id'] <=> $a['id']));
        return array_slice($events, 0, 200);
    }
}
