import { usePage } from '@inertiajs/react';

export type UsePermissionsReturn = {
    /** True when the signed-in user holds at least one of the permissions. */
    can: (...permissions: string[]) => boolean;
};

/**
 * Permission checks for hiding UI. The server enforces the same permissions.
 */
export function usePermissions(): UsePermissionsReturn {
    const { auth } = usePage().props;

    return {
        can: (...permissions) =>
            auth.is_super_admin ||
            permissions.some((name) => auth.permissions.includes(name)),
    };
}
