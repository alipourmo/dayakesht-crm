<?php use Dayakesht\Services\ConsultationService; use Dayakesht\Core\Auth; ?>
<div class="page-actions"><div><h2 class="h5 fw-bold"><?= e($case['title']) ?></h2><p class="text-muted small"><?= e($case['code']) ?></p></div><a class="btn btn-outline-secondary" href="<?= e(url('consultations')) ?>">بازگشت</a></div>
<div class="card mb-3"><div class="card-header">خلاصه درخواست</div><div class="card-body"><div class="row g-3">
<div class="col-md-4"><strong>درخواست‌دهنده:</strong> <?= e($case['party_name']) ?></div><div class="col-md-4"><strong>مزرعه:</strong> <?= e($case['farm_name'] ?: '—') ?></div><div class="col-md-4"><strong>وضعیت:</strong> <?= e(ConsultationService::STATUSES[$case['status']] ?? $case['status']) ?></div>
<div class="col-md-4"><strong>نوع:</strong> <?= e(ConsultationService::TYPES[$case['request_type']] ?? $case['request_type']) ?></div><div class="col-md-4"><strong>کانال:</strong> <?= e(ConsultationService::SOURCES[$case['source']] ?? $case['source']) ?></div><div class="col-md-4"><strong>اولویت:</strong> <?= e(ConsultationService::PRIORITIES[$case['priority']] ?? $case['priority']) ?></div>
<div class="col-12"><strong>شرح مسئله</strong><p class="mt-2 mb-0" style="white-space:pre-wrap"><?= e($case['description']) ?></p></div></div></div></div>
<div class="card"><div class="card-header">تاریخچه وضعیت</div><div class="card-body"><?php foreach ($history as $entry): ?><div class="border-bottom py-2"><?= e(jalali_date($entry['created_at'], true)) ?> — <?= e($entry['note'] ?: $entry['to_status']) ?> <span class="text-muted"><?= e($entry['user_name'] ?: '—') ?></span></div><?php endforeach; ?></div></div>

<?php if (Auth::can('consultations.manage_status')):
  $finalStatuses = ['resolved', 'closed', 'cancelled'];
  $fromFinal = in_array($case['status'], $finalStatuses, true);
  $options = [];
  foreach (ConsultationService::STATUSES as $key => $label) {
    if ($key === $case['status']) continue;
    $toFinal = in_array($key, $finalStatuses, true);
    if ($fromFinal && $toFinal && !($case['status'] === 'resolved' && $key === 'closed')) continue;
    if ($fromFinal && !$toFinal && !Auth::can('consultations.reopen')) continue;
    if ($toFinal && !Auth::can('consultations.close')) continue;
    $options[$key] = $label;
  }
  if ($options): ?>
<div class="card mt-3"><div class="card-header">تغییر وضعیت</div><div class="card-body"><form method="post" action="<?= e(url('consultations/'.$case['id'].'/status')) ?>"><?= csrf_field() ?>
<label class="form-label" for="status">وضعیت جدید</label><select id="status" class="form-select" name="status" required><option value="">انتخاب کنید</option><?php foreach ($options as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select>
<label class="form-label mt-2" for="status_note">توضیح</label><textarea id="status_note" class="form-control" name="note" maxlength="2000"></textarea><button class="btn btn-primary mt-3">ثبت تغییر</button></form></div></div>
<?php endif; endif; ?>
