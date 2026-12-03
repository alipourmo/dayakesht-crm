<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ورود | دایا‌کشت</title><link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"><link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>"></head><body>
<div class="login-page">
  <section class="login-form-side"><div class="login-box">
    <div class="brand mb-4" style="border:0"><span class="brand-mark"><i class="bi bi-flower1"></i></span><span><strong class="text-dark">دایا‌کشت</strong><small>سامانه مدیریت داخلی</small></span></div>
    <h1 class="h4 fw-bold">ورود به حساب کاربری</h1><p class="text-muted mb-4">برای دسترسی به عملیات داخلی، اطلاعات خود را وارد کنید.</p>
    <?php if ($message = flash('error')): ?><div class="alert alert-danger"><?= e($message) ?></div><?php endif; ?>
    <?php if ($message = flash('success')): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
    <form method="post" action="<?= e(url('login')) ?>"><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">نام کاربری یا ایمیل</label><input class="form-control" name="username" value="<?= e(old('username')) ?>" required autofocus autocomplete="username"></div>
      <div class="mb-3"><label class="form-label">رمز عبور</label><input type="password" class="form-control" name="password" required autocomplete="current-password"></div>
      <button class="btn btn-primary w-100 py-2 mt-2">ورود امن <i class="bi bi-arrow-left"></i></button>
    </form>
    <p class="text-muted small mt-4 mb-0"><i class="bi bi-shield-check"></i> نشست شما با کوکی امن و محدودیت تلاش ورود محافظت می‌شود.</p>
  </div></section>
  <section class="login-art"><div class="login-art-content"><span class="badge text-bg-light text-success mb-3">مدیریت یکپارچه کشاورزی</span><h2>از نیاز مزرعه تا فروش و تسویه</h2><p>ارتباط مشتری، مزرعه، محصول، فاکتور، پورسانت و دفتر مالی در یک سامانه واحد؛ با ردپای کامل عملیات.</p><div class="feature-list"><span><i class="bi bi-check2-circle"></i> دفتر مالی دوطرفه و قابل حسابرسی</span><span><i class="bi bi-check2-circle"></i> محاسبه پورسانت متناسب با وصول</span><span><i class="bi bi-check2-circle"></i> تاریخ شمسی، مبالغ تومان و رابط فارسی</span></div></div></section>
</div></body></html>
