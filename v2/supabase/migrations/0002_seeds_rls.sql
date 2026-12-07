-- Dayakesht panel v2 — seeds, auth trigger, RLS
-- Seeds mirror database/seeds/seed.php (permissions, roles, chart of accounts,
-- units, price lists, document sequences, expense categories, settings).

-- ============ permissions ============

INSERT INTO permissions (code, name, module) VALUES
  ('dashboard.view', 'مشاهده داشبورد', 'dashboard'),
  ('parties.view', 'مشاهده اشخاص', 'parties'),
  ('parties.create', 'ایجاد شخص', 'parties'),
  ('parties.edit', 'ویرایش شخص', 'parties'),
  ('parties.delete', 'حذف شخص', 'parties'),
  ('farms.view', 'مشاهده مزارع', 'farms'),
  ('farms.manage', 'مدیریت مزارع', 'farms'),
  ('products.view', 'مشاهده محصولات', 'products'),
  ('products.manage', 'مدیریت محصولات', 'products'),
  ('prices.manage', 'مدیریت قیمت‌ها', 'products'),
  ('invoices.view', 'مشاهده فاکتورها', 'invoices'),
  ('invoices.create', 'ایجاد فاکتور', 'invoices'),
  ('invoices.issue', 'صدور و لغو فاکتور', 'invoices'),
  ('invoices.adjust', 'ثبت سند اصلاحی فاکتور', 'invoices'),
  ('payments.view', 'مشاهده دریافت و پرداخت', 'payments'),
  ('payments.create', 'ثبت دریافت و پرداخت', 'payments'),
  ('payments.post', 'قطعی‌سازی دریافت و پرداخت', 'payments'),
  ('commissions.view', 'مشاهده پورسانت', 'commissions'),
  ('commissions.manage', 'مدیریت قواعد پورسانت', 'commissions'),
  ('commissions.payout', 'پرداخت پورسانت', 'commissions'),
  ('accounting.view', 'مشاهده دفتر حساب', 'accounting'),
  ('accounting.manage', 'عملیات حسابداری', 'accounting'),
  ('expenses.view', 'مشاهده هزینه‌ها', 'expenses'),
  ('expenses.manage', 'ثبت و قطعی‌سازی هزینه', 'expenses'),
  ('checks.view', 'مشاهده چک‌ها', 'checks'),
  ('checks.manage', 'مدیریت وضعیت چک', 'checks'),
  ('reports.view', 'مشاهده گزارش‌ها', 'reports'),
  ('notifications.view', 'مشاهده اعلان‌ها', 'notifications'),
  ('users.manage', 'مدیریت کاربران', 'users'),
  ('roles.manage', 'مدیریت نقش‌ها و دسترسی', 'users'),
  ('settings.manage', 'تغییر تنظیمات', 'settings'),
  ('audit.view', 'مشاهده سوابق فعالیت', 'audit'),
  ('backups.manage', 'پشتیبان‌گیری و بازیابی', 'backups'),
  ('*', 'دسترسی کامل', 'system')
ON CONFLICT (code) DO NOTHING;

-- ============ roles & role_permissions ============

INSERT INTO roles (code, name, is_system, created_at)
SELECT 'admin', 'مدیر کل', true, now() WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='admin');
INSERT INTO roles (code, name, is_system, created_at)
SELECT 'sales_manager', 'مدیر فروش', true, now() WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='sales_manager');
INSERT INTO roles (code, name, is_system, created_at)
SELECT 'sales_expert', 'کارشناس فروش', true, now() WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='sales_expert');
INSERT INTO roles (code, name, is_system, created_at)
SELECT 'finance', 'مسئول مالی', true, now() WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='finance');
INSERT INTO roles (code, name, is_system, created_at)
SELECT 'crm', 'کارشناس CRM', true, now() WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='crm');
INSERT INTO roles (code, name, is_system, created_at)
SELECT 'viewer', 'کاربر مشاهده‌گر', true, now() WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='viewer');

-- admin gets every permission
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON true
WHERE r.code = 'admin'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'dashboard.view','parties.view','parties.create','parties.edit','farms.view','products.view',
  'invoices.view','invoices.create','invoices.issue','invoices.adjust','payments.view',
  'commissions.view','reports.view','notifications.view')
WHERE r.code = 'sales_manager'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'dashboard.view','parties.view','parties.create','parties.edit','farms.view','farms.manage',
  'products.view','invoices.view','invoices.create','notifications.view')
WHERE r.code = 'sales_expert'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'dashboard.view','parties.view','products.view','invoices.view','payments.view','payments.create',
  'payments.post','commissions.view','commissions.payout','accounting.view','accounting.manage',
  'expenses.view','expenses.manage','checks.view','checks.manage','reports.view','notifications.view')
WHERE r.code = 'finance'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'dashboard.view','parties.view','parties.create','parties.edit','farms.view','farms.manage',
  'products.view','notifications.view')
WHERE r.code = 'crm'
ON CONFLICT DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
  'dashboard.view','parties.view','farms.view','products.view','invoices.view','reports.view')
WHERE r.code = 'viewer'
ON CONFLICT DO NOTHING;

-- ============ chart of accounts (insert parents first) ============

INSERT INTO accounts (code, name, type, parent_id, is_system, is_active) VALUES
  ('1000', 'دارایی‌ها', 'asset', NULL, true, true),
  ('2000', 'بدهی‌ها', 'liability', NULL, true, true),
  ('3000', 'حقوق مالکانه', 'equity', NULL, true, true),
  ('4000', 'درآمدها', 'income', NULL, true, true),
  ('5000', 'هزینه‌ها', 'expense', NULL, true, true)
ON CONFLICT (code) DO NOTHING;

INSERT INTO accounts (code, name, type, parent_id, is_system, is_active)
SELECT v.code, v.name, v.type, p.id, true, true
FROM (VALUES
  ('1101', 'صندوق', 'asset', '1000'),
  ('1102', 'بانک', 'asset', '1000'),
  ('1201', 'حساب‌های دریافتنی', 'asset', '1000'),
  ('1202', 'اسناد دریافتنی', 'asset', '1000'),
  ('2101', 'حساب‌های پرداختنی', 'liability', '2000'),
  ('2102', 'اسناد پرداختنی', 'liability', '2000'),
  ('2103', 'پیش‌دریافت مشتریان', 'liability', '2000'),
  ('2104', 'پورسانت پرداختنی', 'liability', '2000'),
  ('3101', 'سرمایه و افتتاحیه', 'equity', '3000'),
  ('4101', 'درآمد فروش', 'income', '4000'),
  ('4102', 'درآمد حمل و خدمات', 'income', '4000'),
  ('4103', 'برگشت از فروش', 'income', '4000'),
  ('5101', 'بهای تمام‌شده فروش', 'expense', '5000'),
  ('5201', 'هزینه پورسانت', 'expense', '5000'),
  ('5301', 'هزینه‌های عملیاتی', 'expense', '5000')
) AS v(code, name, type, parent_code)
JOIN accounts p ON p.code = v.parent_code
ON CONFLICT (code) DO NOTHING;

-- ============ units, price lists, sequences, expense categories ============

INSERT INTO units (code, name, allows_decimal) VALUES
  ('liter', 'لیتر', true), ('milliliter', 'میلی‌لیتر', true), ('kilogram', 'کیلوگرم', true),
  ('gram', 'گرم', true), ('package', 'بسته', false), ('piece', 'عدد', false),
  ('gallon', 'گالن', true), ('ton', 'تن', true)
ON CONFLICT (code) DO NOTHING;

INSERT INTO price_lists (code, name, is_active) VALUES
  ('consumer', 'قیمت مصرف‌کننده', true),
  ('smallholder', 'قیمت خرده‌مالک', true),
  ('large_owner', 'قیمت عمده‌مالک', true),
  ('collaboration', 'قیمت همکاری', true),
  ('producer', 'قیمت تولیدکننده / خرید عمده', true),
  ('custom', 'قیمت اختصاصی', true)
ON CONFLICT (code) DO NOTHING;

INSERT INTO document_sequences (name, prefix, current_number, padding) VALUES
  ('invoice', 'INV-', 0, 5), ('payment', 'PAY-', 0, 6), ('journal', 'JRN-', 0, 6),
  ('expense', 'EXP-', 0, 6), ('credit_note', 'CN-', 0, 5), ('payout', 'COM-', 0, 5)
ON CONFLICT (name) DO NOTHING;

INSERT INTO expense_categories (name, account_id, is_active)
SELECT v.name, a.id, true
FROM (VALUES
  ('حمل‌ونقل'), ('بسته‌بندی'), ('بازاریابی'), ('حقوق و دستمزد'), ('اجاره'),
  ('اینترنت و زیرساخت'), ('خدمات تخصصی'), ('نمایشگاه و رویداد'),
  ('هزینه‌های اداری'), ('سایر هزینه‌ها')
) AS v(name)
JOIN accounts a ON a.code = '5301'
ON CONFLICT DO NOTHING;

-- ============ settings ============

INSERT INTO settings (setting_key, setting_value, updated_at) VALUES
  ('company_legal_name', '', now()),
  ('company_registration_no', '', now()),
  ('company_national_id', '', now()),
  ('company_address', '', now()),
  ('company_phone', '', now()),
  ('company_logo', '', now()),
  ('invoice_footer', 'این سند صرفاً برای مدیریت داخلی صادر شده است.', now()),
  ('money_storage', 'RIAL', now()),
  ('money_display', 'TOMAN', now()),
  ('commission_default_policy', 'collection', now()),
  ('check_reminder_days', '7,3,1,0', now()),
  ('check_overdue_reminder', '1', now()),
  ('notification_channels', 'panel', now()),
  ('sms_enabled', '0', now()),
  ('sms_provider', '', now())
ON CONFLICT (setting_key) DO NOTHING;

-- ============ auth bootstrap: users row per Supabase auth user ============

CREATE OR REPLACE FUNCTION public.handle_new_user()
RETURNS TRIGGER
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = public
AS $$
DECLARE
  v_username TEXT;
  v_name TEXT;
  v_count BIGINT;
BEGIN
  v_name := COALESCE(NULLIF(btrim(NEW.raw_user_meta_data->>'name'), ''), split_part(COALESCE(NEW.email, NEW.id::text), '@', 1));
  v_username := COALESCE(NULLIF(btrim(NEW.raw_user_meta_data->>'username'), ''), split_part(COALESCE(NEW.email, NEW.id::text), '@', 1));
  v_username := left(v_username, 80);
  IF EXISTS (SELECT 1 FROM users WHERE username = v_username) THEN
    v_username := left(v_username, 70) || '_' || left(replace(NEW.id::text, '-', ''), 6);
  END IF;

  INSERT INTO users (name, username, email, password_hash, is_active, auth_uid, created_at)
  VALUES (v_name, v_username, NEW.email, '', true, NEW.id, now());

  SELECT count(*) INTO v_count FROM users;
  IF v_count = 1 THEN
    INSERT INTO user_roles (user_id, role_id)
    SELECT u.id, r.id FROM users u JOIN roles r ON r.code = 'admin'
    WHERE u.auth_uid = NEW.id
    ON CONFLICT DO NOTHING;
  END IF;
  RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS on_auth_user_created ON auth.users;
CREATE TRIGGER on_auth_user_created
  AFTER INSERT ON auth.users
  FOR EACH ROW EXECUTE FUNCTION public.handle_new_user();

-- ============ RLS: lock everything down (service role bypasses; app server-side) ============

DO $$
DECLARE t TEXT;
BEGIN
  FOR t IN SELECT tablename FROM pg_tables WHERE schemaname = 'public' LOOP
    EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY', t);
  END LOOP;
END;
$$;
