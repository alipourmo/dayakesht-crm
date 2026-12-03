# راهنمای نصب روی هاست اشتراکی cPanel

> دستورالعمل **گام‌به‌گام به زبان ساده** را در [DEPLOY-CPANEL.md](DEPLOY-CPANEL.md) ببینید؛ این فایل جزئیات فنی مکمل است.

## ۱. آماده‌سازی محلی

```bash
composer install --no-dev --optimize-autoloader
```

اگر Composer روی هاست نیست، پوشه `vendor` را همراه پروژه آپلود کنید. برای PDF و Excel به ترتیب `dompdf/dompdf` و `phpoffice/phpspreadsheet` لازم‌اند. بدون نصب vendor، چاپ مرورگر و CSV همچنان کار می‌کند و سامانه پیام راهنمای composer را نشان می‌دهد.

## ۲. ساخت دیتابیس

- یک دیتابیس `utf8mb4` و کاربر اختصاصی بسازید.
- کاربر را با privileges لازم به دیتابیس متصل کنید.
- از حساب root برای اجرا استفاده نکنید.

## ۳. آپلود و DocumentRoot

ریشه پروژه را مثلاً در `/home/USER/dayakesht-panel` قرار دهید. DocumentRoot زیردامنه `panel` باید `/home/USER/dayakesht-panel/public` باشد.

اگر cPanel اجازه DocumentRoot دلخواه نمی‌دهد:

- محتوای `public` را در `public_html/panel` قرار دهید.
- فایل `index.php` و `install.php` را ویرایش کنید تا `$basePath` به مسیر پروژه اشاره کند.
- مطمئن شوید `app`، `config`، `database`، `.env` و `storage` از URL قابل خواندن نیستند.

## ۴. نصب دیتابیس

### روش تحت وب

1. هنوز `.env` نسازید.
2. به `/install.php` بروید.
3. اطلاعات دیتابیس، URL و مدیر کل را وارد کنید.
4. installer فایل `.env`، migration و seed را اجرا و `storage/.installed` را می‌سازد.

### روش CLI

```bash
cp .env.example .env
# مقادیر .env را ویرایش کنید
php database/migrate.php \
  --admin-name='مدیر سامانه' \
  --admin-username='admin' \
  --admin-email='admin@example.com' \
  --admin-password='رمز-قوی-حداقل-۱۲-نویسه'
```

## ۵. HTTPS و تنظیمات

- روی دامنه SSL نصب و Force HTTPS را در cPanel فعال کنید.
- `APP_URL=https://panel.dayakesht.ir`
- `APP_ENV=production`، `APP_DEBUG=false`
- `APP_KEY` را با مقدار تصادفی طولانی جایگزین کنید.
- اگر پروکسی/Load Balancer دارید، هدر `X-Forwarded-Proto` باید توسط هاست قابل اعتماد ارسال شود.

## ۶. Cron

```cron
*/15 * * * * /usr/local/bin/php /home/USER/dayakesht-panel/cron/notifications.php >> /home/USER/dayakesht-panel/storage/logs/cron.log 2>&1
30 2 * * * /usr/local/bin/php /home/USER/dayakesht-panel/cron/backup.php >> /home/USER/dayakesht-panel/storage/logs/cron.log 2>&1
```

مسیر PHP را از cPanel یا `which php` بیابید. در هاست اشتراکی معمولاً `/usr/local/bin/php` است.

## ۷. اطلاعات شرکت

از «تنظیمات» نام حقوقی، شماره ثبت، شناسه ملی، نشانی، تلفن، لوگو و پانوشت فاکتور را وارد کنید. installer هیچ اطلاعات حقوقی یا بانکی ساختگی ایجاد نمی‌کند.

## ۸. عیب‌یابی

- **صفحه سفید/خطای ۵۰۰:** `storage/logs/app.log` و error_log هاست را ببینید؛ `APP_DEBUG=true` فقط موقت و در محیط غیرعملیاتی.
- **404 در مسیرها:** DocumentRoot و `mod_rewrite` و `.htaccess` را بررسی کنید.
- **PDF/Excel:** `composer install` و extensions `zip`، `gd`، `mbstring` را بررسی کنید.
- **پیوست آپلود نمی‌شود:** `upload_max_filesize`، `post_max_size` و writable بودن `storage/private-uploads` را بررسی کنید.
- **Cron اجرا نمی‌شود:** مسیر PHP و مجوز اجرای فایل را بررسی کنید.
- **قفل نصب:** حذف `.env` و `storage/.installed` فقط با پشتیبان و آگاهی از نصب مجدد مجاز است.
