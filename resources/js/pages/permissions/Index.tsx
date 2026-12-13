import { Head, router } from '@inertiajs/react';
import { Lock, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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

type Permission = {
    id: number;
    name: string;
    guard: string;
    roles_count?: number;
};

type Errors = Record<string, string>;

/** Laravel returns validation errors as string arrays; keep the first message per field. */
const firstErrors = (errors: Record<string, string[] | string> = {}): Errors =>
    Object.fromEntries(Object.entries(errors).map(([key, value]) => [key, Array.isArray(value) ? value[0] : value]));

async function send(url: string, method: 'POST' | 'PUT' | 'DELETE', body?: unknown) {
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    const data = await response.json().catch(() => ({}));

    return { response, data };
}

export default function PermissionsIndex({ permissions }: { permissions: Permission[] }) {
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState<Permission | null>(null);
    const [name, setName] = useState('');
    const [deleteTarget, setDeleteTarget] = useState<Permission | null>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Errors>({});

    const openCreate = () => {
        setEditing(null);
        setName('');
        setErrors({});
        setFormOpen(true);
    };

    const openEdit = (permission: Permission) => {
        setEditing(permission);
        setName(permission.name);
        setErrors({});
        setFormOpen(true);
    };

    const handleSubmit = async (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        setProcessing(true);
        setErrors({});

        try {
            const { response, data } = editing
                ? await send(`/admin/permissions/${editing.id}`, 'PUT', { name })
                : await send('/admin/permissions', 'POST', { name });

            if (response.ok) {
                toast.success(data.message ?? (editing ? 'Permission updated' : 'Permission created'));
                setFormOpen(false);
                router.reload({ only: ['permissions'] });
            } else if (response.status === 422 && data.errors) {
                setErrors(firstErrors(data.errors));
                toast.error('Please check the form for errors');
            } else {
                toast.error(data.message || 'Something went wrong.');
            }
        } catch {
            toast.error('Something went wrong.');
        } finally {
            setProcessing(false);
        }
    };

    const handleDelete = async () => {
        if (!deleteTarget) {
            return;
        }

        setProcessing(true);

        try {
            const { response, data } = await send(`/admin/permissions/${deleteTarget.id}`, 'DELETE');

            if (response.ok) {
                toast.success(data.message ?? 'Permission deleted');
                setDeleteTarget(null);
                router.reload({ only: ['permissions'] });
            } else {
                toast.error(data.message || 'Something went wrong.');
            }
        } catch {
            toast.error('Something went wrong.');
        } finally {
            setProcessing(false);
        }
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
                        <Heading variant="small" title="Permissions" description="Manage available permissions" />
                    </div>
                    <Button onClick={openCreate}>
                        <Plus className="mr-1.5 size-4" />
                        New Permission
                    </Button>
                </div>

                <div className="grid gap-3">
                    {permissions.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-sidebar-border/70 p-12 text-center">
                            <Lock className="mx-auto size-8 text-muted-foreground opacity-40" />
                            <p className="mt-2 text-sm font-medium text-muted-foreground">No permissions yet</p>
                            <p className="text-xs text-muted-foreground">Create permissions to assign them to roles.</p>
                        </div>
                    ) : (
                        permissions.map((perm) => (
                            <div key={perm.id} className="flex items-center justify-between rounded-xl border border-sidebar-border/70 px-4 py-3">
                                <div>
                                    <span className="font-mono text-sm">{perm.name}</span>
                                    {perm.roles_count !== undefined && (
                                        <p className="text-xs text-muted-foreground">
                                            Used by {perm.roles_count} role{perm.roles_count === 1 ? '' : 's'}
                                        </p>
                                    )}
                                </div>
                                <div className="flex gap-2">
                                    <Button variant="ghost" size="icon" className="size-8" onClick={() => openEdit(perm)} aria-label={`Edit ${perm.name}`}>
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button variant="ghost" size="icon" className="size-8" onClick={() => setDeleteTarget(perm)} aria-label={`Delete ${perm.name}`}>
                                        <Trash2 className="size-4 text-red-500" />
                                    </Button>
                                </div>
                            </div>
                        ))
                    )}
                </div>
            </div>

            <Dialog open={formOpen} onOpenChange={setFormOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{editing ? 'Edit Permission' : 'Create Permission'}</DialogTitle>
                        <DialogDescription>
                            {editing
                                ? 'Renaming a permission can break route checks that use the old name.'
                                : 'Define a new permission that can be assigned to roles.'}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleSubmit}>
                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="permission-name">Permission Name</Label>
                                <Input
                                    id="permission-name"
                                    value={name}
                                    onChange={(e) => setName(e.target.value)}
                                    placeholder="e.g. manage_invoices"
                                    disabled={processing}
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setFormOpen(false)} disabled={processing}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Saving...' : editing ? 'Update Permission' : 'Create Permission'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete Permission</DialogTitle>
                        <DialogDescription>
                            Are you sure you want to delete the permission <strong>{deleteTarget?.name}</strong>? It will be removed from every
                            role. This action cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDeleteTarget(null)} disabled={processing}>
                            Cancel
                        </Button>
                        <Button variant="destructive" onClick={handleDelete} disabled={processing}>
                            {processing ? 'Deleting...' : 'Delete Permission'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
