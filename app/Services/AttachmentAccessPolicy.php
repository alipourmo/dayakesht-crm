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
        $permission = self::PERMISSIONS[$entityType] ?? null;
        return $permission !== null && (bool) $can($permission);
    }
}
