<?php use Dayakesht\Services\ConsultationService; use Dayakesht\Core\Auth; ?>
<div class="page-actions"><div><h2 class="h5 fw-bold"><?= e($case['title']) ?></h2><p class="text-muted small"><?= e($case['code']) ?></p></div><a class="btn btn-outline-secondary" href="<?= e(url('consultations')) ?>">بازگشت</a></div>
<div class="card mb-3"><div class="card-header">خلاصه درخواست</div><div class="card-body"><div class="row g-3">
<div class="col-md-4"><strong>درخواست‌دهنده:</strong> <?= e($case['party_name']) ?></div><div class="col-md-4"><strong>مزرعه:</strong> <?= e($case['farm_name'] ?: '—') ?></div><div class="col-md-4"><strong>کارشناس:</strong> <?= e($case['assignee_name'] ?: 'تخصیص نیافته') ?></div><div class="col-md-4"><strong>وضعیت:</strong> <?= e(ConsultationService::STATUSES[$case['status']] ?? $case['status']) ?></div>
<div class="col-md-4"><strong>نوع:</strong> <?= e(ConsultationService::TYPES[$case['request_type']] ?? $case['request_type']) ?></div><div class="col-md-4"><strong>کانال:</strong> <?= e(ConsultationService::SOURCES[$case['source']] ?? $case['source']) ?></div><div class="col-md-4"><strong>اولویت:</strong> <?= e(ConsultationService::PRIORITIES[$case['priority']] ?? $case['priority']) ?></div>
<div class="col-12"><strong>شرح مسئله</strong><p class="mt-2 mb-0" style="white-space:pre-wrap"><?= e($case['description']) ?></p></div></div></div></div>
<div class="card mb-3"><div class="card-header">خط زمانی پرونده</div><div class="card-body"><p class="small text-muted">حداکثر ۲۰۰ رویداد اخیر؛ متن بررسی‌ها و فایل‌ها در بخش مربوط نمایش داده می‌شود.</p><?php foreach ($timeline as $event): ?><div class="border-bottom py-2"><span><?= e(jalali_date($event['created_at'], true)) ?></span> — <?= e($event['label']) ?> <span class="text-muted">(<?= e($event['actor']) ?>)</span></div><?php endforeach; ?><?php if (!$timeline): ?><p class="text-muted">رویدادی موجود نیست.</p><?php endif; ?></div></div>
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
<?php if (Auth::can('consultations.assign') && !in_array($case['status'], ['resolved','closed','cancelled'], true)): ?>
<div class="card mt-3"><div class="card-header">تخصیص کارشناس</div><div class="card-body"><form method="post" action="<?= e(url('consultations/'.$case['id'].'/assign')) ?>"><?= csrf_field() ?><label class="form-label" for="assigned_user_id">کارشناس مسئول</label><select id="assigned_user_id" name="assigned_user_id" class="form-select"><option value="">بدون کارشناس</option><?php foreach ($assignees as $assignee): ?><option value="<?= (int)$assignee['id'] ?>" <?= selected($case['assigned_user_id'], $assignee['id']) ?>><?= e($assignee['name']) ?></option><?php endforeach; ?></select><p class="small text-muted mt-2">برای مشاهده اعلان، کارشناس باید مجوز اعلان‌ها را هم داشته باشد.</p><button class="btn btn-primary">ثبت تخصیص</button></form></div></div>
<?php endif; ?>
<?php if ($assignments): ?><div class="card mt-3"><div class="card-header">تاریخچه تخصیص</div><div class="card-body"><?php foreach ($assignments as $assignment): ?><div class="border-bottom py-2"><?= e(jalali_date($assignment['created_at'], true)) ?> — <?= e($assignment['from_name'] ?: 'بدون کارشناس') ?> ← <?= e($assignment['to_name'] ?: 'بدون کارشناس') ?> <span class="text-muted">(<?= e($assignment['actor_name'] ?: '—') ?>)</span></div><?php endforeach; ?></div></div><?php endif; ?>
<div class="card mt-3"><div class="card-header">بررسی تخصصی و پیگیری</div><div class="card-body">
<?php foreach ($notes as $note): ?><div class="border-bottom py-3"><strong><?= e(ConsultationService::NOTE_TYPES[$note['note_type']] ?? $note['note_type']) ?></strong><?php if ($note['is_internal']): ?> <span class="badge text-bg-warning">داخلی</span><?php endif; ?><small class="text-muted d-block"><?= e(jalali_date($note['created_at'], true)) ?> — <?= e($note['user_name'] ?: '—') ?></small><p class="mb-0 mt-2" style="white-space:pre-wrap"><?= e($note['body']) ?></p></div><?php endforeach; ?>
<?php if (!$notes): ?><p class="text-muted">بررسی یا پیگیری‌ای ثبت نشده است.</p><?php endif; ?>
<?php if (Auth::can('consultations.edit') && !in_array($case['status'], ['resolved','closed','cancelled'], true)): ?>
<form method="post" action="<?= e(url('consultations/'.$case['id'].'/notes')) ?>" class="mt-3"><?= csrf_field() ?><label class="form-label" for="note_type">نوع بررسی</label><select id="note_type" name="note_type" class="form-select" required><?php foreach (ConsultationService::NOTE_TYPES as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select><label class="form-label mt-2" for="note_body">متن</label><textarea id="note_body" name="body" class="form-control" maxlength="20000" required></textarea><?php if (Auth::can('consultations.view_internal_notes')): ?><label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="is_internal" value="1"> یادداشت داخلی</label><?php endif; ?><button class="btn btn-primary mt-3">ثبت بررسی</button></form>
<?php endif; ?></div></div>
<?php if (Auth::can('consultations.update') && !in_array($case['status'], ['resolved','closed','cancelled'], true)): ?>
<div class="card mt-3"><div class="card-header">ویرایش اطلاعات پرونده</div><div class="card-body"><p class="small text-muted">شخص و مزرعه از این فرم قابل تغییر نیستند.</p>
<form method="post" action="<?= e(url('consultations/'.$case['id'].'/update')) ?>"><?= csrf_field() ?><input type="hidden" name="version" value="<?= e(ConsultationService::detailsVersion($case)) ?>">
<label class="form-label" for="edit_title">عنوان</label><input id="edit_title" name="title" class="form-control" value="<?= e($case['title']) ?>" maxlength="255" required>
<label class="form-label mt-2" for="edit_description">شرح مسئله</label><textarea id="edit_description" name="description" class="form-control" maxlength="20000" required><?= e($case['description']) ?></textarea>
<?php foreach (['request_type' => ['نوع', ConsultationService::TYPES], 'source' => ['کانال', ConsultationService::SOURCES], 'priority' => ['اولویت', ConsultationService::PRIORITIES]] as $field => [$label, $options]): ?>
<label class="form-label mt-2" for="edit_<?= e($field) ?>"><?= e($label) ?></label><select id="edit_<?= e($field) ?>" name="<?= e($field) ?>" class="form-select" required><?php foreach ($options as $key => $option): ?><option value="<?= e($key) ?>" <?= selected($case[$field], $key) ?>><?= e($option) ?></option><?php endforeach; ?></select>
<?php endforeach; ?><button class="btn btn-primary mt-3">ذخیره تغییرات</button></form></div></div>
<?php endif; ?>
<?php $canManageFollowups = Auth::can('consultations.manage_followups') && !in_array($case['status'], ['resolved','closed','cancelled'], true); ?>
<div class="card mt-3"><div class="card-header">پیگیری‌های زمان‌دار</div><div class="card-body">
<?php if (!$followups): ?><p class="text-muted">پیگیری ثبت نشده است.</p><?php endif; ?>
<?php foreach ($followups as $followup): ?><div class="border-bottom py-3"><strong><?= e(\Dayakesht\Services\ConsultationFollowupService::STATUSES[$followup['status']] ?? $followup['status']) ?></strong> — سررسید <?= e(jalali_date($followup['due_on'])) ?> — مسئول: <?= e($followup['assignee_name']) ?><p class="mt-2 mb-1" style="white-space:pre-wrap"><?= e($followup['description']) ?></p>
<?php if ($canManageFollowups && $followup['status'] === 'open'): ?><form method="post" action="<?= e(url('consultations/'.$case['id'].'/followups/'.$followup['id'])) ?>"><?= csrf_field() ?><button name="status" value="done" class="btn btn-sm btn-outline-success">انجام شد</button> <button name="status" value="cancelled" class="btn btn-sm btn-outline-danger">لغو پیگیری</button></form><?php endif; ?></div><?php endforeach; ?>
<?php if ($canManageFollowups): ?><form method="post" action="<?= e(url('consultations/'.$case['id'].'/followups')) ?>" class="mt-3"><?= csrf_field() ?>
<label class="form-label" for="followup_description">شرح پیگیری</label><textarea id="followup_description" name="description" class="form-control" maxlength="2000" required></textarea>
<label class="form-label mt-2" for="followup_due">تاریخ سررسید شمسی</label><input id="followup_due" name="due_on" class="form-control" placeholder="۱۴۰۵/۰۹/۱۲" required>
<label class="form-label mt-2" for="followup_assignee">مسئول</label><select id="followup_assignee" name="assigned_user_id" class="form-select" required><option value="">انتخاب کنید</option><?php foreach ($assignees as $assignee): ?><option value="<?= (int) $assignee['id'] ?>"><?= e($assignee['name']) ?></option><?php endforeach; ?></select>
<p class="small text-muted mt-2">اعلان تخصیص در پنل ایجاد می‌شود. یادآوری سررسید به اجرای زمان‌بندی‌شده اعلان‌ها و مجوز مشاهده پرونده و اعلان‌ها برای گیرنده وابسته است.</p><button class="btn btn-primary">ثبت پیگیری</button></form><?php endif; ?></div></div>
<div class="card mt-3"><div class="card-header">پیوست‌های خصوصی پرونده</div><div class="card-body">
<p class="small text-muted">پیوست‌ها برای همه کاربران دارای مجوز مشاهده مشاوره قابل دریافت هستند؛ فایل محرمانه‌تر را در این بخش ثبت نکنید.</p>
<?php if (!$attachments): ?><p class="text-muted">پیوستی ثبت نشده است.</p><?php endif; ?>
<?php foreach ($attachments as $attachment): ?><div class="border-bottom py-2"><a href="<?= e(url('attachments/'.$attachment['id'])) ?>"><?= e($attachment['original_name']) ?></a> <small class="text-muted">— <?= e(jalali_date($attachment['created_at'], true)) ?> — <?= e((string) $attachment['size']) ?> بایت</small></div><?php endforeach; ?>
<?php if (Auth::can('consultations.upload') && !in_array($case['status'], ['resolved','closed','cancelled'], true)): ?><form method="post" enctype="multipart/form-data" action="<?= e(url('consultations/'.$case['id'].'/attachments')) ?>" class="mt-3"><?= csrf_field() ?><label class="form-label" for="attachment">فایل (حداکثر ۸ مگابایت، تصویر، PDF یا Excel)</label><input id="attachment" class="form-control" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.xls,.xlsx" required><button class="btn btn-primary mt-2">بارگذاری</button></form><?php endif; ?></div></div>
