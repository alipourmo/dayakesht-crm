# معماری نرم‌افزار

## انتخاب فنی

یک **modular monolith** مستقل PHP با ساختار MVC-like؛ بدون فریم‌ورک سنگین. دلیل: اجرای ساده روی cPanel، خوانایی برای تیم PHP، امکان تست منطق مالی و کاهش وابستگی. Composer فقط برای PDF/Excel و autoload است؛ منطق اصلی به package خارجی وابسته نیست.

جریان درخواست:

```text
public/index.php → bootstrap/.env/session → SecurityHeaders → Router
→ Auth + permission + CSRF → Controller → Service (DB transaction)
→ Ledger/Invoice/Commission/... → View/JSON/file
```

Controllerها مجاز به حذف مستقیم اسناد مالی نیستند. منطق چندمرحله‌ای در Service و `Database::transaction()` انجام می‌شود. `LedgerService::post()` پیش از insert، تراز بودن، علامت سطرها و idempotency key را کنترل می‌کند.

## مرز ماژول‌ها

| ماژول | مسئولیت |
|---|---|
| CRM | party مرکزی، نقش‌ها و پروفایل‌ها |
| Farm | اطلاعات CRM مزرعه؛ بدون اتصال مستقیم به حسابداری |
| Catalog | محصول، variant، price list، price/cost history |
| Sales | فاکتور، اقلام snapshot، وضعیت و credit note |
| Treasury | پرداخت/دریافت، تخصیص، چک و ابطال |
| Commission | تطبیق قاعده، محاسبه، eligibility، adjustment و payout |
| Accounting | account، journal entry/line، دفتر شخص و تراز |
| Expense | هزینه و اتصال به حساب/دفتر |
| Report | queryهای خواندنی و export |
| Security | users، roles، permissions، sessions، audit |

## قواعد مهم طراحی

1. **فاکتور صادرشده immutable است.** اصلاح با `credit_notes` یا reverse entry است. پیش‌نویس تنها وضعیت قابل ویرایش/حذف اقلام است.
2. **مانده شخص stored field نیست.** از `journal_lines` محاسبه می‌شود.
3. **پرداخت و فاکتور many-to-many** با `payment_allocations`؛ پیش‌دریافت در حساب `2103` می‌ماند.
4. **پورسانت per invoice once** با `UNIQUE(invoice_id)` و `event_key` یکتا. فرمول و قاعده در `formula_snapshot` ذخیره می‌شود.
5. **فقط یک قاعده برای هر فاکتور** بر اساس priority و specificity انتخاب می‌شود. برای قواعد متفاوت محصولی، چندقاعده‌ای per item در نسخه بعد با جدول detail قابل توسعه است.
6. **سیاست وصول:** چک تا قبل از وصول، پورسانت واجد شرایط ایجاد نمی‌کند. انتقال چک وصول محسوب نمی‌شود.
7. **inventory intentionally absent.** `invoice_items.variant_id` nullable و `title` آزاد است تا خدمت/قلم آینده اضافه شود.
8. **حذف آبشاری مالی ممنوع.** FKها عمدتاً RESTRICT و سوابق تاریخی حفظ می‌شوند. حذف نقش شخص یا کاربر به اسناد مالی منتقل نمی‌شود.
9. **درخواست مالی تکراری** با `idempotency_keys` و `duplicate_hash` کنترل می‌شود.
10. **附件 private** و دانلود با احراز هویت؛ مسیر مستقیم storage وجود ندارد.

## توسعه ماژول آینده

- انبار: افزودن `warehouses`، `stock_moves` و اتصال event به `invoice issued/credit note`؛ نیازی به بازنویسی فاکتور نیست.
- خدمات: جدول `services` و `invoice_items.item_type/service_id`.
- SMS: پیاده‌سازی driver جدید برای `notification_logs`؛ در نسخه ۱ فقط panel.
- API سایت عمومی: token-scoped controller و rate limit جدا؛ دیتابیس مشترک اجباری نیست.
- اشتراک/مشاوره: products/services قابل فروش و invoice items.

## Migration

فایل‌های `database/migrations/*.sql` نسخه‌بندی‌شده‌اند و جدول `migrations` از اجرای مجدد جلوگیری می‌کند. seed پایه idempotent است و دسترسی نقش‌های موجود را بازنویسی نمی‌کند. تغییرات بعدی باید migration جدید باشند، نه ویرایش migration اجراشده.
