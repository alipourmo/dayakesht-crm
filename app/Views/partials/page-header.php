<div class="page-actions">
    <div><h2 class="h5 fw-bold mb-1"><?= e($heading ?? $title ?? '') ?></h2><?php if (!empty($subtitle)): ?><p class="text-muted small mb-0"><?= e($subtitle) ?></p><?php endif; ?></div>
    <div class="d-flex gap-2 flex-wrap"><?= $actions ?? '' ?></div>
</div>
