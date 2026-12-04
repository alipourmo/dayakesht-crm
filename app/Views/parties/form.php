<?php
$isEdit = (bool) $party;
$value = fn($key,$default='') => old($key, $party[$key] ?? $default);
$profileValue = fn($profile,$key,$default='') => old($key, $profiles[$profile][$key] ?? $default);
?>
<div class="page-actions"><div><h2 class="h5 fw-bold mb-1"><?= $isEdit?'ویرایش شخص':'ثبت شخص جدید' ?></h2><p class="text-muted small mb-0">مشخصات پایه و نقش‌ها را ثبت کنید؛ اطلاعات تخصصی هر نقش در ادامه ظاهر می‌شود.</p></div><a class="btn btn-outline-secondary" href="<?= e(url($isEdit?'parties/'.$party['id']:'parties')) ?>">بازگشت</a></div>
<form method="post" action="<?= e(url($isEdit?'parties/'.$party['id'].'/update':'parties')) ?>"><?= csrf_field() ?>
<div class="card mb-3"><div class="card-header">مشخصات پایه</div><div class="card-body"><div class="row g-3">
  <div class="col-md-3"><label class="form-label">نوع شخص</label><select class="form-select" name="type"><option value="person" <?= selected($value('type'),'person') ?>>حقیقی</option><option value="organization" <?= selected($value('type'),'organization') ?>>حقوقی</option></select></div>
  <div class="col-md-3"><label class="form-label">نام / نام مجموعه *</label><input class="form-control" name="name" required value="<?= e($value('name')) ?>"></div>
  <div class="col-md-3"><label class="form-label">نام خانوادگی</label><input class="form-control" name="family" value="<?= e($value('family')) ?>"></div>
  <div class="col-md-3"><label class="form-label">موبایل</label><input class="form-control" name="mobile" dir="ltr" value="<?= e($value('mobile')) ?>"></div>
  <div class="col-md-3"><label class="form-label">تلفن</label><input class="form-control" name="phone" dir="ltr" value="<?= e($value('phone')) ?>"></div>
  <div class="col-md-3"><label class="form-label">کد ملی / شناسه ملی</label><input class="form-control" name="national_id" value="<?= e($value('national_id')) ?>"></div>
  <div class="col-md-3"><label class="form-label">کد اقتصادی</label><input class="form-control" name="economic_code" value="<?= e($value('economic_code')) ?>"></div>
  <div class="col-md-3"><label class="form-label">استان</label><input class="form-control" name="province" value="<?= e($value('province')) ?>"></div>
  <div class="col-md-3"><label class="form-label">شهر</label><input class="form-control" name="city" value="<?= e($value('city')) ?>"></div>
  <div class="col-md-9"><label class="form-label">نشانی</label><input class="form-control" name="address" value="<?= e($value('address')) ?>"></div>
  <div class="col-12"><label class="form-label">توضیحات</label><textarea class="form-control" name="description" rows="2"><?= e($value('description')) ?></textarea></div>
</div></div></div>
<div class="card mb-3"><div class="card-header">نقش‌ها</div><div class="card-body"><div class="row g-2">
  <?php foreach ($roles as $code=>$label): ?><div class="col-6 col-md-3 col-xl-2"><label class="form-check border rounded-3 p-3 h-100"><input class="form-check-input" type="checkbox" name="roles[]" value="<?= e($code) ?>" <?= in_array($code,$selectedRoles,true)?'checked':'' ?>><span class="form-check-label"><?= e($label) ?></span></label></div><?php endforeach; ?>
</div></div></div>
<div class="card mb-3"><div class="card-header">پروفایل مشتری</div><div class="card-body"><div class="row g-3">
  <div class="col-md-3"><label class="form-label">نوع مشتری</label><select class="form-select" name="customer_type"><option value="">—</option><?php foreach (['smallholder'=>'خرده‌مالک','large_owner'=>'عمده‌مالک','store'=>'فروشگاه','distributor'=>'توزیع‌کننده','household'=>'مشتری خانگی','other'=>'سایر'] as $k=>$v): ?><option value="<?= $k ?>" <?= selected($profileValue('customer','customer_type'),$k) ?>><?= $v ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label">گروه قیمت</label><select class="form-select" name="price_list_id"><option value="">پیش‌فرض</option><?php foreach ($priceLists as $list): ?><option value="<?= $list['id'] ?>" <?= selected($profileValue('customer','price_list_id'),$list['id']) ?>><?= e($list['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label">سقف اعتبار (تومان)</label><input class="form-control" name="credit_limit" data-money value="<?= e($profileValue('customer','credit_limit') ? money_input($profileValue('customer','credit_limit')) : '') ?>"></div>
  <div class="col-md-3"><label class="form-label">شرایط تسویه</label><input class="form-control" name="settlement_terms" value="<?= e($profileValue('customer','settlement_terms')) ?>"></div>
  <div class="col-12"><label class="form-label">توضیحات تجاری</label><textarea class="form-control" name="commercial_notes" rows="2"><?= e($profileValue('customer','commercial_notes')) ?></textarea></div>
</div></div></div>
<div class="card mb-3"><div class="card-header">پروفایل همکار فروش</div><div class="card-body"><div class="row g-3">
  <div class="col-md-3"><label class="form-label">نوع همکاری</label><input class="form-control" name="cooperation_type" value="<?= e($profileValue('partner','cooperation_type')) ?>"></div>
  <div class="col-md-3"><label class="form-label">شروع همکاری (شمسی)</label><input class="form-control" name="partner_starts_on" value="<?= e($profileValue('partner','starts_on') ? jalali_date($profileValue('partner','starts_on')) : '') ?>" placeholder="1403/01/01"></div>
  <div class="col-md-3"><label class="form-label">پایان همکاری (شمسی)</label><input class="form-control" name="partner_ends_on" value="<?= e($profileValue('partner','ends_on') ? jalali_date($profileValue('partner','ends_on')) : '') ?>"></div>
  <div class="col-md-3"><label class="form-label">وضعیت قرارداد</label><select class="form-select" name="contract_status"><?php foreach (['active'=>'فعال','draft'=>'پیش‌نویس','suspended'=>'معلق','ended'=>'پایان‌یافته'] as $k=>$v): ?><option value="<?= $k ?>" <?= selected($profileValue('partner','contract_status','active'),$k) ?>><?= $v ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label">مبنای پیش‌فرض پورسانت</label><select class="form-select" name="default_commission_policy"><option value="collection" <?= selected($profileValue('partner','default_commission_policy','collection'),'collection') ?>>متناسب با وصول</option><option value="invoice" <?= selected($profileValue('partner','default_commission_policy'),'invoice') ?>>هنگام صدور فاکتور</option></select></div>
  <div class="col-12"><label class="form-label">یادداشت قرارداد</label><textarea class="form-control" name="partner_notes" rows="2"><?= e($profileValue('partner','notes')) ?></textarea></div>
</div></div></div>
<div class="card mb-3"><div class="card-header">پروفایل تأمین‌کننده</div><div class="card-body"><div class="row g-3"><div class="col-md-4"><label class="form-label">نوع کالا یا خدمات</label><input class="form-control" name="supply_type" value="<?= e($profileValue('supplier','supply_type')) ?>"></div><div class="col-md-4"><label class="form-label">شرایط خرید</label><input class="form-control" name="purchase_terms" value="<?= e($profileValue('supplier','purchase_terms')) ?>"></div><div class="col-md-4"><label class="form-label">یادداشت</label><input class="form-control" name="supplier_notes" value="<?= e($profileValue('supplier','notes')) ?>"></div></div></div></div>
<div class="d-flex gap-2"><button class="btn btn-primary px-4"><i class="bi bi-check2"></i> ذخیره</button><a class="btn btn-outline-secondary" href="<?= e(url('parties')) ?>">انصراف</a></div>
</form>
