<?php $v=fn($k,$d='')=>old($k,$farm[$k]??$d); $selectedParty=old('party_id',$selectedParty); ?>
<div class="page-actions"><h2 class="h5 fw-bold mb-0"><?= $farm?'ویرایش مزرعه':'ثبت مزرعه جدید' ?></h2><a class="btn btn-outline-secondary" href="<?= e(url('farms')) ?>">بازگشت</a></div>
<form method="post" action="<?= e(url($farm?'farms/'.$farm['id'].'/update':'farms')) ?>"><?= csrf_field() ?><div class="card"><div class="card-body"><div class="row g-3">
<div class="col-md-4"><label class="form-label">مالک / بهره‌بردار *</label><select class="form-select" name="party_id" required><option value="">انتخاب کنید</option><?php foreach ($parties as $party): ?><option value="<?= $party['id'] ?>" <?= selected($selectedParty,$party['id']) ?>><?= e($party['display_name']) ?></option><?php endforeach; ?></select></div>
<div class="col-md-4"><label class="form-label">نام مزرعه *</label><input class="form-control" name="name" required value="<?= e($v('name')) ?>"></div>
<div class="col-md-2"><label class="form-label">استان</label><input class="form-control" name="province" value="<?= e($v('province')) ?>"></div>
<div class="col-md-2"><label class="form-label">شهرستان</label><input class="form-control" name="city" value="<?= e($v('city')) ?>"></div>
<div class="col-md-3"><label class="form-label">منطقه</label><input class="form-control" name="region" value="<?= e($v('region')) ?>"></div>
<div class="col-md-3"><label class="form-label">نوع محصول</label><input class="form-control" name="crop_type" value="<?= e($v('crop_type')) ?>" placeholder="پسته، انگور..."></div>
<div class="col-md-3"><label class="form-label">رقم</label><input class="form-control" name="variety" value="<?= e($v('variety')) ?>"></div>
<div class="col-md-3"><label class="form-label">نوع آبیاری</label><input class="form-control" name="irrigation_type" value="<?= e($v('irrigation_type')) ?>"></div>
<div class="col-md-2"><label class="form-label">مساحت</label><input class="form-control" name="area" value="<?= e($v('area')) ?>"></div>
<div class="col-md-2"><label class="form-label">واحد</label><select class="form-select" name="area_unit"><option value="hectare">هکتار</option><option value="square_meter" <?= selected($v('area_unit'),'square_meter') ?>>متر مربع</option></select></div>
<div class="col-md-2"><label class="form-label">سن درختان</label><input class="form-control" name="tree_age" value="<?= e($v('tree_age')) ?>"></div>
<div class="col-md-2"><label class="form-label">تعداد درختان</label><input class="form-control" name="tree_count" value="<?= e($v('tree_count')) ?>"></div>
<div class="col-md-2"><label class="form-label">عرض جغرافیایی</label><input class="form-control" dir="ltr" name="latitude" value="<?= e($v('latitude')) ?>"></div>
<div class="col-md-2"><label class="form-label">طول جغرافیایی</label><input class="form-control" dir="ltr" name="longitude" value="<?= e($v('longitude')) ?>"></div>
<div class="col-md-12"><label class="form-label">آدرس / موقعیت</label><textarea class="form-control" name="address"><?= e($v('address')) ?></textarea></div>
<div class="col-md-12"><label class="form-label">توضیحات</label><textarea class="form-control" name="description"><?= e($v('description')) ?></textarea></div>
<div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" <?= $v('is_active',1)?'checked':'' ?>> مزرعه فعال است</label></div>
</div><div class="mt-3"><button class="btn btn-primary">ذخیره</button></div></div></div></form>
