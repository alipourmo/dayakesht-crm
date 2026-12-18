# امنیت و حسابرسی

## کنترل‌های پیاده‌سازی‌شده

- PDO با prepared statements و `ATTR_EMULATE_PREPARES=false`
- RBAC سمت سرور برای همه routeها؛ مخفی‌کردن دکمه جایگزین مجوز نیست
- CSRF برای تمام درخواست‌های تغییردهنده؛ توکن پس از ورود rotate می‌شود
- `password_hash`/`password_verify` و حداقل ۱۲ نویسه برای رمز کاربر
- محدودیت ۵ ورود ناموفق در ۱۵ دقیقه برای ترکیب username/IP
- session cookie با `HttpOnly`، `SameSite=Lax`، `Secure` در HTTPS و `session.use_strict_mode`
- timeout نشست و `session_regenerate_id` پس از ورود
- Security headers: CSP، HSTS روی HTTPS، X-Frame-Options، nosniff، Referrer-Policy و Permissions-Policy
- اعتبارسنجی سمت سرور و escape خروجی با `e()`
- آپلود: بررسی `is_uploaded_file`، حجم ۸MB، MIME با `finfo`، نام تصادفی، مجوز `0640`، نگهداری خارج از public
- دانلود پیوست با احراز هویت و کنترل مجوز موجودیت؛ مسیر واقعی با `realpath` کنترل می‌شود
- Audit Log عملیات حساس با کاربر، IP، User-Agent، old/new و پوشاندن فیلدهای حساس
- transaction دیتابیس برای عملیات چندمرحله‌ای و کنترل تراز
- idempotency برای پرداخت و event key برای اسناد
- فرم دریافت/پرداخت مستقیماً سند را قطعی می‌کند؛ ارسال آن علاوه بر `payments.create` به `payments.post` نیاز دارد. مجوزهای سایر گردش‌های مالی مانند چک و هزینه مستقل‌اند و همچنان باید جداگانه بررسی شوند.
- جلوگیری از نمایش خطا در production و ثبت در `storage/logs/app.log`
- `.env`، app، config، database و storage خارج از DocumentRoot؛ `.htaccess` مکمل است
- Force HTTPS با پشتیبانی از proxy header

## چک‌لیست استقرار

- [ ] `APP_DEBUG=false` و `APP_ENV=production`
- [ ] HTTPS فعال و `APP_URL` با https
- [ ] رمز دیتابیس و `APP_KEY` قوی و خارج از git
- [ ] DocumentRoot دقیقاً `public`
- [ ] `storage` فقط writable؛ سایر فایل‌ها تا حد امکان read-only
- [ ] فایل `.env` با دسترسی `0640` و خارج از public
- [ ] حساب admin اولیه با رمز قوی و نام غیرقابل حدس
- [ ] دسترسی `roles.manage`، `backups.manage` و `settings.manage` محدود
- [ ] دانلود دوره‌ای backup به خارج هاست و تست restore روی محیط جدا
- [ ] cron فقط از CLI و با کاربر محدود
- [ ] غیرفعال/حذف حساب کاربران خروجی
- [ ] بررسی لاگ ورود و audit

## هشدارها

- بازیابی دیتابیس عملیات مخرب است و در UI عبارت تأیید می‌خواهد؛ پیش از آن نسخه خودکار می‌سازد.
- پشتیبان SQL فعلی فقط پایگاه داده را پوشش می‌دهد و فایل‌های `storage/private-uploads` را شامل نمی‌شود؛ این فایل‌ها باید جداگانه و هماهنگ با نسخه دیتابیس پشتیبان گرفته و در محیط مستقل بازیابی و بررسی شوند. راهنمای `BACKUP-PRIVATE-FILES.md` را ببینید.
- `backup` شامل اطلاعات حساس است؛ فایل را در public یا git قرار ندهید.
- Security headerها مکمل patch منظم PHP و سیستم‌عامل هستند.
- `APP_KEY` برای رمزنگاری future استفاده می‌شود؛ در نسخه ۱ نباید افشا شود.
- اگر هاست reverse proxy دارد، فقط proxy مورد اعتماد باید `X-Forwarded-Proto` را تنظیم کند.

## پاسخ به رخداد

1. دسترسی کاربر/هاست را محدود و sessionها را باطل کنید.
2. لاگ `storage/logs` و `audit_logs` و `login_attempts` را نگه دارید.
3. از آخرین نسخه سالم خارج از هاست نسخه بگیرید.
4. رمزها و `APP_KEY` را rotate و وابستگی‌ها را به‌روز کنید.
5. پیش از restore، علت رخداد را برطرف کنید.
