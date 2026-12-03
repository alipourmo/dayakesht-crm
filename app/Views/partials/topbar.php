<?php
$unread = 0;
if (\Dayakesht\Core\Auth::check()) {
    $unread = (new \Dayakesht\Services\NotificationService())->unreadCount((int) \Dayakesht\Core\Auth::id());
}
?>
<header class="topbar">
    <button class="btn btn-icon d-lg-none" id="sidebarToggle" aria-label="منو"><i class="bi bi-list"></i></button>
    <div class="topbar-title">
        <h1><?= e($title ?? '') ?></h1>
        <?php if (!empty($subtitle)): ?><p><?= e($subtitle) ?></p><?php endif; ?>
    </div>
    <div class="topbar-actions">
        <span class="today d-none d-md-inline"><i class="bi bi-calendar3"></i> <?= e(\Dayakesht\Core\Jalali::today()) ?></span>
        <a class="btn btn-icon position-relative" href="<?= e(url('notifications')) ?>" title="اعلان‌ها"><i class="bi bi-bell"></i><?php if ($unread): ?><span class="notification-dot"><?= e(fa_number($unread)) ?></span><?php endif; ?></a>
        <div class="dropdown">
            <button class="btn user-button dropdown-toggle" data-bs-toggle="dropdown"><span class="avatar"><?= e(mb_substr($currentUser['name'] ?? 'ک', 0, 1)) ?></span><span class="d-none d-sm-inline"><?= e($currentUser['name'] ?? '') ?></span></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><span class="dropdown-item-text text-muted small"><?= e($currentUser['username'] ?? '') ?></span></li>
                <li><hr class="dropdown-divider"></li>
                <li><form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right"></i> خروج</button></form></li>
            </ul>
        </div>
    </div>
</header>
