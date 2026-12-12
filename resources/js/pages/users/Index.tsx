import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2, UserCog } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { toast } from 'sonner';
import { roleLabel } from '@/components/access/types';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ConfirmDeleteDialog from '@/components/shared/confirm-delete-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { destroy, store, update } from '@/routes/admin/users';

type RoleOption = {
    id: number;
    name: string;
    can_assign: boolean;
};

type UserRow = {
    id: number;
    name: string;
    email: string;
    is_self: boolean;
    can_manage: boolean;
    roles: { id: number; name: string }[];
};

type UserForm = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    roles: number[];
};

const emptyForm: UserForm = {
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    roles: [],
};

const textFields = [
    { key: 'name', label: 'Name', type: 'text' },
    { key: 'email', label: 'Email', type: 'email' },
    { key: 'password', label: 'Password', type: 'password' },
    {
        key: 'password_confirmation',
        label: 'Confirm Password',
        type: 'password',
    },
] as const;

export default function UsersIndex({
    users,
    roles,
}: {
    users: UserRow[];
    roles: RoleOption[];
}) {
    const { can } = usePermissions();
    const form = useForm<UserForm>(emptyForm);

    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<UserRow | null>(null);
    const [deleting, setDeleting] = useState<UserRow | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const openForm = (user: UserRow | null) => {
        form.clearErrors();
        form.setData({
            ...emptyForm,
            name: user?.name ?? '',
            email: user?.email ?? '',
            roles: user?.roles.map((role) => role.id) ?? [],
        });
        setEditing(user);
        setFormOpen(true);
    };

    const toggleRole = (id: number, checked: boolean) =>
        form.setData(
            'roles',
            checked
                ? [...form.data.roles, id]
                : form.data.roles.filter((roleId) => roleId !== id),
        );

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();

        form.submit(editing ? update(editing.id) : store(), {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(editing ? 'User updated' : 'User created');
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
            onSuccess: () => toast.success('User deleted'),
            onError: (errors) =>
                toast.error(errors.user ?? 'Failed to delete user'),
            onFinish: () => {
                setIsDeleting(false);
                setDeleting(null);
            },
        });
    };

    return (
        <>
            <Head title="Users Management" />
            <div className="flex h-full flex-1 flex-col gap-5 overflow-x-auto rounded-xl p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-sidebar-border/70 pb-4 dark:border-sidebar-border">
                    <div className="flex items-center gap-3">
                        <div className="flex size-10 items-center justify-center rounded-lg border border-border bg-muted/50">
                            <UserCog className="size-5 text-foreground/80" />
                        </div>
                        <Heading
                            variant="small"
                            title="Users"
                            description="Manage users and their roles"
                        />
                    </div>
                    {can('create_users') && (
                        <Button onClick={() => openForm(null)}>
                            <Plus className="mr-1.5 size-4" />
                            New User
                        </Button>
                    )}
                </div>

                <div className="grid gap-3">
                    {users.map((user) => (
                        <div
                            key={user.id}
                            className="flex items-center justify-between rounded-xl border border-sidebar-border/70 px-4 py-3"
                        >
                            <div>
                                <p className="text-sm font-medium">
                                    {user.name}
                                    {user.is_self && (
                                        <span className="ml-1.5 text-xs font-normal text-muted-foreground">
                                            (you)
                                        </span>
                                    )}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {user.email}
                                </p>
                                <div className="mt-1 flex flex-wrap gap-1">
                                    {user.roles.length === 0 && (
                                        <span className="text-[11px] text-muted-foreground">
                                            No role, no access
                                        </span>
                                    )}
                                    {user.roles.map((role) => (
                                        <span
                                            key={role.id}
                                            className="rounded-full border border-border bg-muted/40 px-2 py-0.5 text-[10px] font-medium"
                                        >
                                            {roleLabel(role.name)}
                                        </span>
                                    ))}
                                </div>
                            </div>
                            {user.can_manage && (
                                <div className="flex gap-2">
                                    {can('update_users') && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-8"
                                            aria-label={`Edit ${user.name}`}
                                            onClick={() => openForm(user)}
                                        >
                                            <Pencil className="size-4" />
                                        </Button>
                                    )}
                                    {can('delete_users') && !user.is_self && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-8"
                                            aria-label={`Delete ${user.name}`}
                                            onClick={() => setDeleting(user)}
                                        >
                                            <Trash2 className="size-4 text-red-500" />
                                        </Button>
                                    )}
                                </div>
                            )}
                        </div>
                    ))}
                </div>
            </div>

            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Edit User' : 'Create User'}
                        </DialogTitle>
                        <DialogDescription>
                            The user can do everything their roles allow.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleSubmit}>
                        <div className="grid gap-4 py-4">
                            {textFields.map(({ key, label, type }) => (
                                <div key={key} className="grid gap-2">
                                    <Label htmlFor={`user-${key}`}>
                                        {label}
                                    </Label>
                                    <Input
                                        id={`user-${key}`}
                                        type={type}
                                        autoComplete={
                                            type === 'password'
                                                ? 'new-password'
                                                : 'off'
                                        }
                                        value={form.data[key]}
                                        onChange={(e) =>
                                            form.setData(key, e.target.value)
                                        }
                                        placeholder={
                                            editing && key === 'password'
                                                ? 'Leave blank to keep current'
                                                : undefined
                                        }
                                        disabled={form.processing}
                                    />
                                    <InputError message={form.errors[key]} />
                                </div>
                            ))}
                            <div className="grid gap-2">
                                <Label>Roles</Label>
                                <div className="grid max-h-40 gap-2 overflow-y-auto rounded-md border border-input p-3">
                                    {roles.length === 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            No roles available.
                                        </p>
                                    )}
                                    {roles.map((role) => (
                                        <label
                                            key={role.id}
                                            className="flex items-center gap-2 text-sm"
                                        >
                                            <Checkbox
                                                checked={form.data.roles.includes(
                                                    role.id,
                                                )}
                                                onCheckedChange={(checked) =>
                                                    toggleRole(
                                                        role.id,
                                                        checked === true,
                                                    )
                                                }
                                                disabled={
                                                    form.processing ||
                                                    !role.can_assign
                                                }
                                            />
                                            {roleLabel(role.name)}
                                        </label>
                                    ))}
                                </div>
                                <InputError message={form.errors.roles} />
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
                                      ? 'Update User'
                                      : 'Create User'}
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
                title="Delete User"
                itemLabel={deleting?.name}
                confirmLabel="Delete User"
                processing={isDeleting}
                onConfirm={handleDelete}
            />
        </>
    );
}
