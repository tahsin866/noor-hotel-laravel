import type { PermissionGroup } from '@/components/access/types';
import { Checkbox } from '@/components/ui/checkbox';
import { usePermissions } from '@/hooks/use-permissions';

type PermissionPickerProps = {
    groups: PermissionGroup[];
    selected: number[];
    onChange: (selected: number[]) => void;
    disabled?: boolean;
};

/**
 * Permission checkboxes arranged by module, each module with a select-all.
 * Permissions the signed-in user lacks are disabled, as they cannot grant them.
 */
export default function PermissionPicker({
    groups,
    selected,
    onChange,
    disabled = false,
}: PermissionPickerProps) {
    const { can } = usePermissions();

    const setMany = (ids: number[], checked: boolean) =>
        onChange(
            checked
                ? [...new Set([...selected, ...ids])]
                : selected.filter((id) => !ids.includes(id)),
        );

    const grantableIds = (group: PermissionGroup) =>
        group.permissions
            .filter((permission) => can(permission.name))
            .map((permission) => permission.id);

    const allIds = groups.flatMap(grantableIds);

    const isAllSelected = (ids: number[]) =>
        ids.length > 0 && ids.every((id) => selected.includes(id));

    return (
        <div className="overflow-hidden rounded-md border border-input">
            <label className="flex items-center gap-2 border-b border-border bg-muted/50 px-3 py-2 text-sm font-medium">
                <Checkbox
                    checked={isAllSelected(allIds)}
                    onCheckedChange={(checked) =>
                        setMany(allIds, checked === true)
                    }
                    disabled={disabled || allIds.length === 0}
                />
                Select all
                <span className="ml-auto text-xs font-normal text-muted-foreground">
                    {selected.length} selected
                </span>
            </label>
            <div className="max-h-[45vh] divide-y divide-border overflow-y-auto">
                {groups.map((group) => {
                    const ids = grantableIds(group);

                    return (
                        <div
                            key={group.key}
                            className="grid gap-2 px-3 py-2.5 sm:grid-cols-[10rem_1fr]"
                        >
                            <label className="flex items-center gap-2 self-start text-sm font-medium">
                                <Checkbox
                                    checked={isAllSelected(ids)}
                                    onCheckedChange={(checked) =>
                                        setMany(ids, checked === true)
                                    }
                                    disabled={disabled || ids.length === 0}
                                    aria-label={`All ${group.label} permissions`}
                                />
                                {group.label}
                            </label>
                            <div className="flex flex-wrap gap-x-4 gap-y-2">
                                {group.permissions.map((permission) => (
                                    <label
                                        key={permission.id}
                                        title={permission.name}
                                        className="flex items-center gap-2 text-sm text-foreground/90"
                                    >
                                        <Checkbox
                                            checked={selected.includes(
                                                permission.id,
                                            )}
                                            onCheckedChange={(checked) =>
                                                setMany(
                                                    [permission.id],
                                                    checked === true,
                                                )
                                            }
                                            disabled={
                                                disabled ||
                                                !can(permission.name)
                                            }
                                            aria-label={`${permission.label} ${group.label}`}
                                        />
                                        {permission.label}
                                    </label>
                                ))}
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
