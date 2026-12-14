export type PermissionOption = {
    id: number;
    name: string;
    label: string;
    /** System permissions are checked in code, so they cannot be changed. */
    is_system: boolean;
    roles_count: number;
};

export type PermissionGroup = {
    key: string;
    label: string;
    permissions: PermissionOption[];
};

export type Role = {
    id: number;
    name: string;
    is_super_admin: boolean;
    can_manage: boolean;
    users_count: number;
    permission_ids: number[];
};

export function roleLabel(name: string): string {
    return name.replace(/_/g, ' ');
}
