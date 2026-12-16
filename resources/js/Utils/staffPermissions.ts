import { PERMISSIONS } from '@/constants/permissions';

export const ALL_PERMISSION_IDS = PERMISSIONS.map((permission) => permission.id);

export const DEFAULT_NEW_STAFF_PERMISSIONS = ['dashboard.view'];

export function normalizeRoleKey(role: string | null | undefined): string {
    return String(role || '')
        .toLowerCase()
        .replace(/[-\s]+/g, '_')
        .trim();
}

export function isLabAdminRole(role: string | null | undefined): boolean {
    const normalized = normalizeRoleKey(role);
    if ([
        'admin',
        'lab_admin',
        'administrator',
        'lab_administrator',
        'labadmin',
        'owner',
        'lab_owner',
    ].includes(normalized)) {
        return true;
    }

    return /^(lab_)?admins?(istrator)?$/.test(normalized);
}

/**
 * Lab admins get every permission checked.
 * New / role-template selections always keep dashboard.view.
 */
export function permissionsForRole(
    role: string | null | undefined,
    templatePermissions: string[] | null | undefined = [],
    options: { ensureDashboard?: boolean } = { ensureDashboard: true },
): string[] {
    if (isLabAdminRole(role)) {
        return [...ALL_PERMISSION_IDS];
    }

    const next = [...(templatePermissions || [])];
    if (options.ensureDashboard !== false && !next.includes('dashboard.view')) {
        next.push('dashboard.view');
    }

    return next;
}
