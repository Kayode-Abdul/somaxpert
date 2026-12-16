<?php

namespace App\Support;

class LabPermissions
{
    /**
     * Keep in sync with resources/js/constants/permissions.ts
     */
    public const ALL = [
        'dashboard.view',
        'patients.view',
        'patients.create',
        'patients.edit',
        'patients.delete',
        'orders.view',
        'orders.create',
        'orders.edit',
        'orders.edit_patient',
        'orders.alter_past',
        'orders.delete',
        'samples.collect',
        'qc.enter',
        'qc.manage',
        'instruments.inbox',
        'instruments.manage',
        'results.enter',
        'results.edit',
        'results.amend',
        'results.verify',
        'results.critical.ack',
        'results.delete',
        'results.download',
        'results.print',
        'studies.view',
        'studies.worklist',
        'studies.acquire',
        'studies.report',
        'studies.finalize',
        'accounting.view',
        'accounting.view_sensitive',
        'billing.manage',
        'expenses.manage',
        'staff.manage',
        'lab.settings',
        'catalog.manage',
        'referrals.manage',
        'hmos.manage',
        'audit.view',
    ];

    public const DEFAULT_NEW_STAFF = [
        'dashboard.view',
    ];

    /** Canonical lab-creator role name (matches roles.name in staff UI). */
    public const DEFAULT_ADMIN_ROLE = 'Admin';

    public static function allIds(): array
    {
        return self::ALL;
    }

    /**
     * Grant the lab-creator seat full access and bind them to the default Admin role.
     */
    public static function assignLabCreatorAccess(\App\Models\User $user, ?\App\Models\Lab $lab = null): void
    {
        $lab = $lab ?: $user->lab;

        if ($lab) {
            self::ensureAdminRoleTemplate($lab);
        }

        $user->role = self::DEFAULT_ADMIN_ROLE;
        $user->permissions = self::allIds();
        $user->is_active = true;
    }

    /**
     * Ensure every lab has a default Admin role with every permission.
     * Always refreshes permissions so the template cannot drift out of date.
     */
    public static function ensureAdminRoleTemplate(\App\Models\Lab $lab): void
    {
        if (!$lab->id || !class_exists(\App\Models\Role::class)) {
            return;
        }

        \App\Models\Role::query()->updateOrCreate(
            [
                'lab_id' => $lab->id,
                'name' => self::DEFAULT_ADMIN_ROLE,
            ],
            [
                'permissions' => self::allIds(),
            ]
        );
    }

    public static function normalizeRole(string $role): string
    {
        return strtolower(str_replace(['-', ' '], '_', trim($role)));
    }

    public static function isLabAdminRole(?string $role): bool
    {
        if ($role === null || $role === '') {
            return false;
        }

        $normalized = self::normalizeRole($role);

        // Exact matches used across seeders, staff UI, and custom role names.
        if (in_array($normalized, [
            'admin',
            'lab_admin',
            'administrator',
            'lab_administrator',
            'labadmin',
            'owner',
            'lab_owner',
        ], true)) {
            return true;
        }

        // "Lab Admin", "Labs Admin", etc. already normalize to lab_admin above.
        // Also accept names that clearly mean the lab administrator seat.
        return (bool) preg_match('/^(lab_)?admins?(istrator)?$/', $normalized);
    }

    /**
     * Lab admins always receive the full permission set.
     * New non-admin staff always receive dashboard.view at minimum.
     */
    public static function normalizeForRole(?string $role, ?array $permissions, bool $isNewStaff = false): array
    {
        if (self::isLabAdminRole($role)) {
            return self::allIds();
        }

        $normalized = array_values(array_unique(array_filter(
            array_map('strval', $permissions ?? [])
        )));

        if ($isNewStaff) {
            foreach (self::DEFAULT_NEW_STAFF as $permission) {
                if (!in_array($permission, $normalized, true)) {
                    $normalized[] = $permission;
                }
            }
        }

        return $normalized;
    }

    /**
     * Read permissions from JSON or multipart/form-data submissions.
     * Inertia forceFormData can omit empty arrays or send JSON strings.
     *
     * @return list<string>
     */
    public static function permissionsFromRequest(\Illuminate\Http\Request $request): array
    {
        $raw = $request->input('permissions', $request->input('permissions_json'));

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($raw)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('strval', $raw))));
    }
}
