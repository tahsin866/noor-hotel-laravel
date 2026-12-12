import { Head, router, useForm } from '@inertiajs/react';
import { Lock, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import type {
    PermissionGroup,
    PermissionOption,
} from '@/components/access/types';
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
import { destroy, store, update } from '@/routes/admin/permissions';

export default function PermissionsIndex({
    permissionGroups,
}: {
    permissionGroups: PermissionGroup[];
}) {
    const { can } = usePermissions();
    const form = useForm({ name: '' });

    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<PermissionOption | null>(null);
    const [deleting, setDeleting] = useState<PermissionOption | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const openForm = (permission: PermissionOption | null) => {
        form.clearErrors();
        form.setData('name', permission?.name ?? '');
        setEditing(permission);
        setFormOpen(true);
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();

        form.submit(editing ? update(editing.id) : store(), {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    editing ? 'Permission updated' : 'Permission created',
                );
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
            onSuccess: () => toast.success('Permission deleted'),
            onError: () => toast.error('Failed to delete permission'),
            onFinish: () => {
                setIsDeleting(false);
                setDeleting(null);
            },
        });
    };

    return (
        <>
            <Head title="Permissions Management" />
            <div className="flex h-full flex-1 flex-col gap-5 overflow-x-auto rounded-xl p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-sidebar-border/70 pb-4 dark:border-sidebar-border">
                    <div className="flex items-center gap-3">
                        <div className="flex size-10 items-center justify-center rounded-lg border border-border bg-muted/50">
                            <Lock className="size-5 text-foreground/80" />
                        </div>
                        <Heading
                            variant="small"
                            title="Permissions"
                            description="System permissions are fixed. Assign them on the Roles page."
                        />
                    </div>
                    {can('create_permissions') && (
                        <Button onClick={() => openForm(null)}>
                            <Plus className="mr-1.5 size-4" />
                            New Permission
                        </Button>
                    )}
                </div>

                {permissionGroups.length === 0 && (
                    <div className="rounded-xl border border-dashed border-sidebar-border/70 p-12 text-center">
                        <Lock className="mx-auto size-8 text-muted-foreground opacity-40" />
                        <p className="mt-2 text-sm font-medium text-muted-foreground">
                            No permissions yet
                        </p>
                    </div>
                )}

                <div className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {permissionGroups.map((group) => (
                        <section
                            key={group.key}
                            className="overflow-hidden rounded-xl border border-sidebar-border/70"
                        >
                            <h3 className="border-b border-border bg-muted/40 px-4 py-2.5 text-sm font-semibold">
                                {group.label}
                            </h3>
                            <ul className="divide-y divide-border">
                                {group.permissions.map((permission) => (
                                    <PermissionRow
                                        key={permission.id}
                                        permission={permission}
                                        onEdit={() => openForm(permission)}
                                        onDelete={() => setDeleting(permission)}
                                    />
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
            </div>

            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Edit Permission' : 'Create Permission'}
                        </DialogTitle>
                        <DialogDescription>
                            A custom permission has no effect until the
                            application code checks for it.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleSubmit}>
                        <div className="grid gap-2 py-4">
                            <Label htmlFor="permission-name">
                                Permission Name
                            </Label>
                            <Input
                                id="permission-name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                placeholder="e.g. export_invoices"
                                disabled={form.processing}
                            />
                            <InputError message={form.errors.name} />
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
                                      ? 'Update Permission'
                                      : 'Create Permission'}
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
                title="Delete Permission"
                itemLabel={deleting?.name}
                confirmLabel="Delete Permission"
                processing={isDeleting}
                onConfirm={handleDelete}
            />
        </>
    );
}

function PermissionRow({
    permission,
    onEdit,
    onDelete,
}: {
    permission: PermissionOption;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const { can } = usePermissions();

    return (
        <li className="flex min-h-12 items-center justify-between gap-3 px-4 py-2">
            <div>
                <p className="text-sm">{permission.label}</p>
                <p className="font-mono text-[11px] text-muted-foreground">
                    {permission.name}
                </p>
            </div>
            <div className="flex items-center gap-1">
                <span className="text-xs whitespace-nowrap text-muted-foreground">
                    {permission.roles_count} role
                    {permission.roles_count === 1 ? '' : 's'}
                </span>
                {!permission.is_system && can('update_permissions') && (
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={`Edit ${permission.name}`}
                        onClick={onEdit}
                    >
                        <Pencil className="size-4" />
                    </Button>
                )}
                {!permission.is_system && can('delete_permissions') && (
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={`Delete ${permission.name}`}
                        onClick={onDelete}
                    >
                        <Trash2 className="size-4 text-red-500" />
                    </Button>
                )}
            </div>
        </li>
    );
}
