import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Shield, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import PermissionPicker from '@/components/access/permission-picker';
import { roleLabel } from '@/components/access/types';
import type { PermissionGroup, Role } from '@/components/access/types';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ConfirmDeleteDialog from '@/components/shared/confirm-delete-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { usePermissions } from '@/hooks/use-permissions';
import { destroy, store, update } from '@/routes/admin/roles';

type RoleForm = {
    name: string;
    permissions: number[];
};

export default function RolesIndex({
    roles,
    permissionGroups,
}: {
    roles: Role[];
    permissionGroups: PermissionGroup[];
}) {
    const { can } = usePermissions();
    const form = useForm<RoleForm>({ name: '', permissions: [] });

    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<Role | null>(null);
    const [deleting, setDeleting] = useState<Role | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const openForm = (role: Role | null) => {
        form.clearErrors();
        form.setData({
            name: role?.name ?? '',
            permissions: role?.permission_ids ?? [],
        });
        setEditing(role);
        setFormOpen(true);
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();

        form.submit(editing ? update(editing.id) : store(), {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(editing ? 'Role updated' : 'Role created');
                setFormOpen(false);
            },
        });
    };

    const handleDelete = () => {
        if (!deleting) {
            return;
        }

        router.delete(destroy(deleting.id), {
            preserveScroll: true,
            onStart: () => setIsDeleting(true),
            onSuccess: () => toast.success('Role deleted'),
            onError: (errors) =>
                toast.error(errors.role ?? 'Failed to delete role'),
            onFinish: () => {
                setIsDeleting(false);
                setDeleting(null);
            },
        });
    };

    return (
        <>
            <Head title="Roles Management" />
            <div className="flex h-full flex-1 flex-col gap-5 overflow-x-auto rounded-xl p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-sidebar-border/70 pb-4 dark:border-sidebar-border">
                    <div className="flex items-center gap-3">
                        <div className="flex size-10 items-center justify-center rounded-lg border border-border bg-muted/50">
                            <Shield className="size-5 text-foreground/80" />
                        </div>
                        <Heading
                            variant="small"
                            title="Roles"
                            description="Manage roles and their permissions"
                        />
                    </div>
                    {can('create_roles') && (
                        <Button onClick={() => openForm(null)}>
                            <Plus className="mr-1.5 size-4" />
                            New Role
                        </Button>
                    )}
                </div>

                <div className="grid gap-4">
                    {roles.length === 0 && (
                        <div className="rounded-xl border border-dashed border-sidebar-border/70 p-12 text-center">
                            <Shield className="mx-auto size-8 text-muted-foreground opacity-40" />
                            <p className="mt-2 text-sm font-medium text-muted-foreground">
                                No roles yet
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Create your first role to get started.
                            </p>
                        </div>
                    )}
                    {roles.map((role) => (
                        <div
                            key={role.id}
                            className="rounded-xl border border-sidebar-border/70 p-4"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <h3 className="text-sm font-semibold">
                                        {roleLabel(role.name)}
                                    </h3>
                                    <p className="text-xs text-muted-foreground">
                                        {role.users_count} user
                                        {role.users_count === 1 ? '' : 's'}
                                        {!role.is_super_admin &&
                                            ` · ${role.permission_ids.length} permission${role.permission_ids.length === 1 ? '' : 's'}`}
                                    </p>
                                </div>
                                {role.can_manage && (
                                    <div className="flex gap-2">
                                        {can('update_roles') && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-8"
                                                aria-label={`Edit ${role.name}`}
                                                onClick={() => openForm(role)}
                                            >
                                                <Pencil className="size-4" />
                                            </Button>
                                        )}
                                        {can('delete_roles') && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-8"
                                                aria-label={`Delete ${role.name}`}
                                                onClick={() =>
                                                    setDeleting(role)
                                                }
                                            >
                                                <Trash2 className="size-4 text-red-500" />
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </div>
                            {role.is_super_admin ? (
                                <p className="mt-3 text-xs text-muted-foreground">
                                    Always has full access. This role cannot be
                                    changed.
                                </p>
                            ) : (
                                <RolePermissions
                                    role={role}
                                    groups={permissionGroups}
                                />
                            )}
                        </div>
                    ))}
                </div>
            </div>

            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent className="sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Edit Role' : 'Create Role'}
                        </DialogTitle>
                        <DialogDescription>
                            Name the role and choose what it can do in each
                            module.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleSubmit}>
                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="role-name">Role Name</Label>
                                <Input
                                    id="role-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    placeholder="e.g. manager"
                                    disabled={form.processing}
                                />
                                <InputError message={form.errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label>Permissions</Label>
                                <PermissionPicker
                                    groups={permissionGroups}
                                    selected={form.data.permissions}
                                    onChange={(permissions) =>
                                        form.setData('permissions', permissions)
                                    }
                                    disabled={form.processing}
                                />
                                <InputError message={form.errors.permissions} />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setFormOpen(false)}
                                disabled={form.processing}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Saving...'
                                    : editing
                                      ? 'Update Role'
                                      : 'Create Role'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDeleteDialog
                open={deleting !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setDeleting(null);
                    }
                }}
                title="Delete Role"
                itemLabel={deleting?.name}
                confirmLabel="Delete Role"
                processing={isDeleting}
                onConfirm={handleDelete}
            />
        </>
    );
}

function RolePermissions({
    role,
    groups,
}: {
    role: Role;
    groups: PermissionGroup[];
}) {
    const granted = groups
        .map((group) => ({
            ...group,
            permissions: group.permissions.filter((permission) =>
                role.permission_ids.includes(permission.id),
            ),
        }))
        .filter((group) => group.permissions.length > 0);

    if (granted.length === 0) {
        return (
            <p className="mt-3 text-xs text-muted-foreground">
                No permissions assigned.
            </p>
        );
    }

    return (
        <dl className="mt-3 grid gap-x-6 gap-y-1.5 text-xs sm:grid-cols-2 xl:grid-cols-3">
            {granted.map((group) => (
                <div key={group.key} className="flex gap-2">
                    <dt className="shrink-0 font-medium">{group.label}:</dt>
                    <dd className="text-muted-foreground">
                        {group.permissions
                            .map((permission) => permission.label)
                            .join(', ')}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
