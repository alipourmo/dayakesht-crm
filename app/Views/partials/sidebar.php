<?php
$nav = [
    ['dashboard', 'داشبورد', 'bi-grid-1x2', 'dashboard.view'],
    ['parties', 'اشخاص و CRM', 'bi-people', 'parties.view'],
    ['farms', 'مزارع', 'bi-tree', 'farms.view'],
    ['consultations', 'مشاوره گیاه‌پزشکی', 'bi-clipboard2-pulse', 'consultations.view'],
    ['products', 'محصولات و قیمت', 'bi-box-seam', 'products.view'],
    ['invoices', 'فروش و فاکتور', 'bi-receipt', 'invoices.view'],
    ['payments', 'دریافت و پرداخت', 'bi-arrow-left-right', 'payments.view'],
    ['commissions', 'پورسانت همکاران', 'bi-percent', 'commissions.view'],
    ['accounting/journal', 'دفتر حساب', 'bi-journal-text', 'accounting.view'],
    ['checks', 'چک‌ها', 'bi-credit-card-2-front', 'checks.view'],
    ['expenses', 'هزینه‌ها', 'bi-wallet2', 'expenses.view'],
    ['reports', 'گزارش‌ها', 'bi-bar-chart', 'reports.view'],
    ['notifications', 'اعلان‌ها', 'bi-bell', 'notifications.view'],
];
$adminNav = [
    ['users', 'کاربران', 'bi-person-gear', 'users.manage'],
    ['audit', 'سوابق فعالیت', 'bi-clock-history', 'audit.view'],
    ['backups', 'پشتیبان‌گیری', 'bi-database-down', 'backups.manage'],
    ['settings', 'تنظیمات', 'bi-sliders', 'settings.manage'],
];
$path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
?>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <span class="brand-mark"><i class="bi bi-flower1"></i></span>
        <span><strong>دایا‌کشت</strong><small>مدیریت داخلی</small></span>
    </div>
    <nav class="nav flex-column">
        <?php foreach ($nav as [$url, $label, $icon, $permission]): ?>
            <?php if (\Dayakesht\Core\Auth::can($permission)): ?>
                <a class="nav-link <?= str_starts_with($path, $url) ? 'active' : '' ?>" href="<?= e(url($url)) ?>"><i class="bi <?= e($icon) ?>"></i><span><?= e($label) ?></span></a>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (array_filter($adminNav, fn($item) => \Dayakesht\Core\Auth::can($item[3]))): ?><div class="nav-section">مدیریت سامانه</div><?php endif; ?>
        <?php foreach ($adminNav as [$url, $label, $icon, $permission]): ?>
            <?php if (\Dayakesht\Core\Auth::can($permission)): ?>
                <a class="nav-link <?= str_starts_with($path, $url) ? 'active' : '' ?>" href="<?= e(url($url)) ?>"><i class="bi <?= e($icon) ?>"></i><span><?= e($label) ?></span></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-note"><i class="bi bi-shield-check"></i> دسترسی‌ها در سمت سرور کنترل می‌شوند.</div>
</aside>
