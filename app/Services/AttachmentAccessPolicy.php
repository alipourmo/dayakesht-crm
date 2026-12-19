<?php
namespace Dayakesht\Services;

final class AttachmentAccessPolicy
{
    private const PERMISSIONS = [
        'consultation' => 'consultations.view',
        'farm' => 'farms.view',
        'farm_activity' => 'farms.view',
        'expense' => 'expenses.view',
        'check' => 'checks.view',
        'setting' => 'settings.manage',
    ];

    /** Unknown entity types are denied until an explicit permission is defined. */
    public static function allows(string $entityType, callable $can): bool
    {
        if ($entityType === 'laboratory_result') {
            foreach (['consultations.view', 'samples.view', 'lab_requests.view', 'lab_results.view'] as $permission) {
                if (!$can($permission)) return false;
            }
            return true;
        }
        $permission = self::PERMISSIONS[$entityType] ?? null;
        return $permission !== null && (bool) $can($permission);
    }
}
