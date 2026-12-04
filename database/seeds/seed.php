<?php
use Dayakesht\Core\Database;

function seed_base(Database $db, ?array $admin = null): void
{
    $now = date('Y-m-d H:i:s');
    $permissions = [
        'dashboard.view' => ['مشاهده داشبورد', 'dashboard'],
        'parties.view' => ['مشاهده اشخاص', 'parties'],
        'parties.create' => ['ایجاد شخص', 'parties'],
        'parties.edit' => ['ویرایش شخص', 'parties'],
        'parties.delete' => ['حذف شخص', 'parties'],
        'farms.view' => ['مشاهده مزارع', 'farms'],
        'farms.manage' => ['مدیریت مزارع', 'farms'],
        'products.view' => ['مشاهده محصولات', 'products'],
        'products.manage' => ['مدیریت محصولات', 'products'],
        'prices.manage' => ['مدیریت قیمت‌ها', 'products'],
        'invoices.view' => ['مشاهده فاکتورها', 'invoices'],
        'invoices.create' => ['ایجاد فاکتور', 'invoices'],
        'invoices.issue' => ['صدور و لغو فاکتور', 'invoices'],
        'invoices.adjust' => ['ثبت سند اصلاحی فاکتور', 'invoices'],
        'payments.view' => ['مشاهده دریافت و پرداخت', 'payments'],
        'payments.create' => ['ثبت دریافت و پرداخت', 'payments'],
        'payments.post' => ['قطعی‌سازی دریافت و پرداخت', 'payments'],
        'commissions.view' => ['مشاهده پورسانت', 'commissions'],
        'commissions.manage' => ['مدیریت قواعد پورسانت', 'commissions'],
        'commissions.payout' => ['پرداخت پورسانت', 'commissions'],
        'accounting.view' => ['مشاهده دفتر حساب', 'accounting'],
        'accounting.manage' => ['عملیات حسابداری', 'accounting'],
        'expenses.view' => ['مشاهده هزینه‌ها', 'expenses'],
        'expenses.manage' => ['ثبت و قطعی‌سازی هزینه', 'expenses'],
        'checks.view' => ['مشاهده چک‌ها', 'checks'],
        'checks.manage' => ['مدیریت وضعیت چک', 'checks'],
        'reports.view' => ['مشاهده گزارش‌ها', 'reports'],
        'notifications.view' => ['مشاهده اعلان‌ها', 'notifications'],
        'users.manage' => ['مدیریت کاربران', 'users'],
        'roles.manage' => ['مدیریت نقش‌ها و دسترسی', 'users'],
        'settings.manage' => ['تغییر تنظیمات', 'settings'],
        'audit.view' => ['مشاهده سوابق فعالیت', 'audit'],
        'backups.manage' => ['پشتیبان‌گیری و بازیابی', 'backups'],
    ];
    $permissionIds = [];
    foreach ($permissions as $code => [$name, $module]) {
        $id = $db->value('SELECT id FROM permissions WHERE code = ?', [$code]);
        if (!$id) {
            $id = $db->insert('permissions', ['code' => $code, 'name' => $name, 'module' => $module]);
        }
        $permissionIds[$code] = (int) $id;
    }
    $permissionIds['*'] = (int) ($db->value("SELECT id FROM permissions WHERE code = '*'") ?: $db->insert('permissions', [
        'code' => '*', 'name' => 'دسترسی کامل', 'module' => 'system',
    ]));

    $roles = [
        'admin' => ['مدیر کل', array_keys($permissionIds)],
        'sales_manager' => ['مدیر فروش', ['dashboard.view','parties.view','parties.create','parties.edit','farms.view','products.view','invoices.view','invoices.create','invoices.issue','invoices.adjust','payments.view','commissions.view','reports.view','notifications.view']],
        'sales_expert' => ['کارشناس فروش', ['dashboard.view','parties.view','parties.create','parties.edit','farms.view','farms.manage','products.view','invoices.view','invoices.create','notifications.view']],
        'finance' => ['مسئول مالی', ['dashboard.view','parties.view','products.view','invoices.view','payments.view','payments.create','payments.post','commissions.view','commissions.payout','accounting.view','accounting.manage','expenses.view','expenses.manage','checks.view','checks.manage','reports.view','notifications.view']],
        'crm' => ['کارشناس CRM', ['dashboard.view','parties.view','parties.create','parties.edit','farms.view','farms.manage','products.view','notifications.view']],
        'viewer' => ['کاربر مشاهده‌گر', ['dashboard.view','parties.view','farms.view','products.view','invoices.view','reports.view']],
    ];
    foreach ($roles as $code => [$name, $codes]) {
        $roleId = $db->value('SELECT id FROM roles WHERE code = ?', [$code]);
        if (!$roleId) {
            $roleId = $db->insert('roles', ['code' => $code, 'name' => $name, 'is_system' => 1, 'created_at' => $now]);
            foreach ($codes as $permissionCode) {
                if (isset($permissionIds[$permissionCode])) {
                    $db->execute('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$roleId, $permissionIds[$permissionCode]]);
                }
            }
        }
    }

    $accounts = [
        ['1000', 'دارایی‌ها', 'asset', null, 1],
        ['1101', 'صندوق', 'asset', '1000', 1],
        ['1102', 'بانک', 'asset', '1000', 1],
        ['1201', 'حساب‌های دریافتنی', 'asset', '1000', 1],
        ['1202', 'اسناد دریافتنی', 'asset', '1000', 1],
        ['2000', 'بدهی‌ها', 'liability', null, 1],
        ['2101', 'حساب‌های پرداختنی', 'liability', '2000', 1],
        ['2102', 'اسناد پرداختنی', 'liability', '2000', 1],
        ['2103', 'پیش‌دریافت مشتریان', 'liability', '2000', 1],
        ['2104', 'پورسانت پرداختنی', 'liability', '2000', 1],
        ['3000', 'حقوق مالکانه', 'equity', null, 1],
        ['3101', 'سرمایه و افتتاحیه', 'equity', '3000', 1],
        ['4000', 'درآمدها', 'income', null, 1],
        ['4101', 'درآمد فروش', 'income', '4000', 1],
        ['4102', 'درآمد حمل و خدمات', 'income', '4000', 1],
        ['4103', 'برگشت از فروش', 'income', '4000', 1],
        ['5000', 'هزینه‌ها', 'expense', null, 1],
        ['5101', 'بهای تمام‌شده فروش', 'expense', '5000', 1],
        ['5201', 'هزینه پورسانت', 'expense', '5000', 1],
        ['5301', 'هزینه‌های عملیاتی', 'expense', '5000', 1],
    ];
    $accountIds = [];
    foreach ($accounts as [$code, $name, $type, $parentCode, $system]) {
        $id = $db->value('SELECT id FROM accounts WHERE code = ?', [$code]);
        $parentId = $parentCode ? ($accountIds[$parentCode] ?? $db->value('SELECT id FROM accounts WHERE code = ?', [$parentCode])) : null;
        if (!$id) {
            $id = $db->insert('accounts', ['code' => $code, 'name' => $name, 'type' => $type, 'parent_id' => $parentId, 'is_system' => $system, 'is_active' => 1]);
        }
        $accountIds[$code] = (int) $id;
    }

    foreach ([['liter','لیتر'],['milliliter','میلی‌لیتر'],['kilogram','کیلوگرم'],['gram','گرم'],['package','بسته'],['piece','عدد'],['gallon','گالن'],['ton','تن']] as [$code, $name]) {
        if (!$db->value('SELECT id FROM units WHERE code = ?', [$code])) {
            $db->insert('units', ['code' => $code, 'name' => $name, 'allows_decimal' => in_array($code, ['package','piece'], true) ? 0 : 1]);
        }
    }
    foreach ([['consumer','قیمت مصرف‌کننده'],['smallholder','قیمت خرده‌مالک'],['large_owner','قیمت عمده‌مالک'],['collaboration','قیمت همکاری'],['producer','قیمت تولیدکننده / خرید عمده'],['custom','قیمت اختصاصی']] as [$code, $name]) {
        if (!$db->value('SELECT id FROM price_lists WHERE code = ?', [$code])) {
            $db->insert('price_lists', ['code' => $code, 'name' => $name, 'is_active' => 1]);
        }
    }
    foreach (['invoice' => ['INV-', 5], 'payment' => ['PAY-', 6], 'journal' => ['JRN-', 6], 'expense' => ['EXP-', 6], 'credit_note' => ['CN-', 5], 'payout' => ['COM-', 5]] as $name => [$prefix, $padding]) {
        if (!$db->value('SELECT name FROM document_sequences WHERE name = ?', [$name])) {
            $db->insert('document_sequences', ['name' => $name, 'prefix' => $prefix, 'current_number' => 0, 'padding' => $padding]);
        }
    }

    $categories = ['حمل‌ونقل','بسته‌بندی','بازاریابی','حقوق و دستمزد','اجاره','اینترنت و زیرساخت','خدمات تخصصی','نمایشگاه و رویداد','هزینه‌های اداری','سایر هزینه‌ها'];
    foreach ($categories as $name) {
        if (!$db->value('SELECT id FROM expense_categories WHERE name = ?', [$name])) {
            $db->insert('expense_categories', ['name' => $name, 'account_id' => $accountIds['5301'], 'is_active' => 1]);
        }
    }

    $settings = [
        'company_legal_name' => '', 'company_registration_no' => '', 'company_national_id' => '',
        'company_address' => '', 'company_phone' => '', 'company_logo' => '',
        'invoice_footer' => 'این سند صرفاً برای مدیریت داخلی صادر شده است.',
        'money_storage' => 'RIAL', 'money_display' => 'TOMAN',
        'commission_default_policy' => 'collection',
        'check_reminder_days' => '7,3,1,0', 'check_overdue_reminder' => '1',
        'notification_channels' => 'panel',
        'sms_enabled' => '0', 'sms_provider' => '',
    ];
    foreach ($settings as $key => $value) {
        $db->execute('INSERT INTO settings (setting_key, setting_value, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_key = VALUES(setting_key)', [$key, $value, $now]);
    }

    if ($admin && !$db->value('SELECT id FROM users WHERE username = ?', [$admin['username']])) {
        $userId = $db->insert('users', [
            'name' => $admin['name'], 'username' => $admin['username'], 'email' => $admin['email'] ?: null,
            'password_hash' => password_hash($admin['password'], PASSWORD_DEFAULT), 'is_active' => 1,
            'created_at' => $now,
        ]);
        $adminRoleId = $db->value("SELECT id FROM roles WHERE code = 'admin'");
        $db->execute('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)', [$userId, $adminRoleId]);
    }
}
