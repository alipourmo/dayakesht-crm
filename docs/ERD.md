# ERD و مدل داده

## روابط اصلی

```mermaid
erDiagram
    USERS ||--o{ USER_ROLES : has
    ROLES ||--o{ USER_ROLES : has
    ROLES ||--o{ ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : grants
    USERS ||--o{ AUDIT_LOGS : writes

    PARTIES ||--o{ PARTY_ROLES : has
    PARTIES ||--o| CUSTOMER_PROFILES : customer
    PARTIES ||--o| PARTNER_PROFILES : partner
    PARTIES ||--o| SUPPLIER_PROFILES : supplier
    PARTIES ||--o{ PARTY_CONTACTS : has
    PARTIES ||--o{ PARTY_ADDRESSES : has
    PARTIES ||--o{ PARTY_NOTES : has
    PARTIES ||--o{ FARMS : owns
    FARMS ||--o{ FARM_ACTIVITIES : records
    FARMS ||--o{ FARM_VISITS : has

    PRODUCT_CATEGORIES ||--o{ PRODUCTS : groups
    PRODUCTS ||--o{ PRODUCT_VARIANTS : has
    UNITS ||--o{ PRODUCT_VARIANTS : measures
    PRICE_LISTS ||--o{ PRODUCT_PRICES : contains
    PRODUCT_VARIANTS ||--o{ PRODUCT_PRICES : priced
    PRODUCT_VARIANTS ||--o{ PRODUCT_COST_HISTORY : costed

    PARTIES ||--o{ INVOICES : buys
    PARTIES ||--o{ INVOICES : partner_for
    INVOICES ||--o{ INVOICE_ITEMS : contains
    PRODUCT_VARIANTS ||--o{ INVOICE_ITEMS : snapshot
    INVOICES ||--o{ INVOICE_STATUS_HISTORY : tracks
    INVOICES ||--o{ CREDIT_NOTES : corrected_by

    PARTIES ||--o{ PAYMENTS : party
    PAYMENTS ||--o{ PAYMENT_ALLOCATIONS : allocates
    INVOICES ||--o{ PAYMENT_ALLOCATIONS : settles
    PAYMENTS ||--o| CHECKS : instrument

    COMMISSION_RULES ||--o{ COMMISSION_CALCULATIONS : applied
    INVOICES ||--o| COMMISSION_CALCULATIONS : one
    COMMISSION_CALCULATIONS ||--o{ COMMISSION_ADJUSTMENTS : adjusts
    COMMISSION_PAYOUTS ||--o{ COMMISSION_PAYOUT_ITEMS : contains
    COMMISSION_CALCULATIONS ||--o{ COMMISSION_PAYOUT_ITEMS : paid_by
    PAYMENTS ||--o| COMMISSION_PAYOUTS : settles

    ACCOUNTS ||--o{ JOURNAL_LINES : posts
    JOURNAL_ENTRIES ||--o{ JOURNAL_LINES : contains
    PARTIES ||--o{ JOURNAL_LINES : subsidiary
    JOURNAL_ENTRIES ||--o{ JOURNAL_ENTRIES : reverses

    EXPENSE_CATEGORIES ||--o{ EXPENSES : classifies
    EXPENSES ||--o| PAYMENTS : paid_by
    CHECKS ||--o{ CHECK_EVENTS : tracks
    NOTIFICATIONS ||--o{ NOTIFICATION_RECIPIENTS : delivers
```

## Domain notes

### Identity

- `parties.type`: person/organization
- `party_roles.role_code`: نقش‌های چندگانه بدون تکرار party
- `customer_profiles`، `partner_profiles`، `supplier_profiles`: اطلاعات تخصصی one-to-one
- مانده در profile ذخیره نمی‌شود.

### Financial documents

- `invoices` سربرگ، `invoice_items` اقلام و `invoice_status_history` تاریخچه.
- `payments` نوع receipt/payment و method دارد؛ `payment_allocations` تنها برای فاکتورهای فروش است.
- `journal_entries` با `event_key` یکتا idempotent است؛ `reversal_of` سند معکوس را مشخص می‌کند.
- `journal_lines` جمع بدهکار/بستانکار را در سطح سند enforce می‌کند؛ CHECK و Service.
- `checks.status` وضعیت جاری و `check_events` تاریخچه تغییر است.
- `commission_calculations.invoice_id` یکتا است؛ `formula_snapshot` جزئیات قاعده و نرخ را نگه می‌دارد.

### Money and dates

تمام ستون‌های پولی `BIGINT` با واحد **ریال** و تعداد `DECIMAL(18,4)` است. تاریخ شمسی در دیتابیس وجود ندارد. `created_at/updated_at` و `created_by` برای ردیابی هستند.

### Attachments

`attachments` polymorphism با `entity_type/entity_id` دارد؛ `stored_name` مسیر تصادفی خصوصی است و دانلود از route احراز هویت‌شده انجام می‌شود.

### Settings and notifications

`settings` کلید/مقدار است. `notifications.event_key` از تکراری شدن یادآوری جلوگیری می‌کند. `notification_logs` برای driverهای آینده (SMS و غیره) channel/status/payload دارد.
