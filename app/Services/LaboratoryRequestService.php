<?php
namespace Dayakesht\Services;

use Dayakesht\Core\App;
use Dayakesht\Core\Auth;
use Dayakesht\Core\Jalali;
use DomainException;
use InvalidArgumentException;

final class LaboratoryRequestService
{
    private function authorize(bool $create = false): void
    {
        if (!Auth::can('consultations.view') || !Auth::can('samples.view') || !Auth::can('lab_requests.view') || ($create && !Auth::can('lab_requests.create'))) {
            throw new DomainException('شما مجوز دسترسی به درخواست آزمایش را ندارید.');
        }
    }

    public function listForCase(int $caseId): array
    {
        $this->authorize();
        if ($caseId < 1) throw new InvalidArgumentException('پرونده معتبر نیست.');
        return App::db()->select('SELECT r.*, s.code sample_code, p.display_name laboratory_name FROM laboratory_requests r JOIN consultation_samples s ON s.id = r.sample_id JOIN parties p ON p.id = r.laboratory_party_id WHERE s.consultation_id = ? ORDER BY r.id DESC', [$caseId]);
    }

    /** Paginated index deliberately excludes result, delivery and review data. */
    public function search(string $search = '', int $page = 1): array
    {
        $this->authorize();
        $search = mb_substr(trim($search), 0, 100);
        $params = []; $where = '';
        if ($search !== '') {
            $needle = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
            $where = " WHERE (r.code LIKE ? ESCAPE '!' OR s.code LIKE ? ESCAPE '!' OR c.code LIKE ? ESCAPE '!' OR p.display_name LIKE ? ESCAPE '!')";
            $params = [$needle, $needle, $needle, $needle];
        }
        $from = ' FROM laboratory_requests r JOIN consultation_samples s ON s.id = r.sample_id JOIN consultations c ON c.id = s.consultation_id JOIN parties p ON p.id = r.laboratory_party_id';
        $db = App::db();
        $total = (int) $db->value('SELECT COUNT(*)' . $from . $where, $params);
        $perPage = 25; $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $rows = $db->select('SELECT r.id, r.code, r.requested_on, s.code sample_code, c.id case_id, c.code case_code, p.display_name laboratory_name' . $from . $where . ' ORDER BY r.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $params);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'search' => $search];
    }

    public function create(int $caseId, mixed $sampleId, mixed $laboratoryId, string $requestedTests, string $jalaliDate): int
    {
        $this->authorize(true);
        $sample = filter_var($sampleId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $lab = filter_var($laboratoryId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $tests = trim($requestedTests);
        $date = Jalali::parse(trim($jalaliDate));
        if ($caseId < 1 || !$sample || !$lab || $tests === '' || mb_strlen($tests) > 2000 || $date === null || (int) substr($date, 0, 4) < 1000 || (int) substr($date, 0, 4) > 9999 || substr($date, 0, 10) > today()) {
            throw new InvalidArgumentException('نمونه، آزمایشگاه، شرح آزمایش یا تاریخ درخواست معتبر نیست.');
        }
        $db = App::db();
        return $db->transaction(function () use ($db, $caseId, $sample, $lab, $tests, $date): int {
            $case = $db->one('SELECT status FROM consultations WHERE id = ? FOR UPDATE', [$caseId]);
            if (!$case) throw new InvalidArgumentException('پرونده یافت نشد.');
            if (in_array($case['status'], ['resolved', 'closed', 'cancelled'], true)) throw new InvalidArgumentException('برای ثبت درخواست ابتدا پرونده را بازگشایی کنید.');
            if (!$db->value('SELECT id FROM consultation_samples WHERE id = ? AND consultation_id = ? FOR UPDATE', [$sample, $caseId])) throw new InvalidArgumentException('نمونه متعلق به این پرونده نیست.');
            if (!$db->value("SELECT p.id FROM parties p JOIN party_roles pr ON pr.party_id = p.id AND pr.role_code = 'laboratory' WHERE p.id = ? AND p.is_active = 1 FOR UPDATE", [$lab])) throw new InvalidArgumentException('آزمایشگاه باید فعال و دارای نقش آزمایشگاه باشد.');
            $request = $db->insert('laboratory_requests', [
                'code' => 'LAB-' . strtoupper(bin2hex(random_bytes(12))), 'sample_id' => $sample,
                'laboratory_party_id' => $lab, 'requested_tests' => $tests, 'requested_on' => substr($date, 0, 10),
                'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            (new AuditService())->log('create_lab_request', 'consultation', $caseId, null, ['request_id' => $request, 'sample_id' => $sample, 'laboratory_party_id' => $lab], 'ثبت درخواست آزمایش');
            return $request;
        });
    }
}
