import type { User } from '@/types';
import { isLabAdminRole } from '@/Utils/staffPermissions';

export function hasPermission(user: User | null | undefined, permission: string): boolean {
    if (!user) return false;
    if (user.is_super_admin || user.is_lab_admin || isLabAdminRole(user.role)) return true;
    return !!user.permissions?.includes(permission);
}

export function hasAnyPermission(user: User | null | undefined, permissions: string[]): boolean {
    return permissions.some((permission) => hasPermission(user, permission));
}
