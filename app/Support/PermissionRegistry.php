<?php

namespace App\Support;

use App\Models\Permission;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Every permission the application code checks, grouped by module.
 */
class PermissionRegistry
{
    private const GROUPS = [
        'dashboard' => ['label' => 'Dashboard', 'permissions' => [
            'view_dashboard' => 'View',
        ]],
        'parties' => ['label' => 'Parties', 'permissions' => [
            'view_parties' => 'View',
            'create_parties' => 'Create',
            'update_parties' => 'Update',
            'delete_parties' => 'Delete',
        ]],
        'products' => ['label' => 'Purchase Orders', 'permissions' => [
            'view_products' => 'View',
            'create_products' => 'Create',
            'update_products' => 'Update',
            'delete_products' => 'Delete',
        ]],
        'challans' => ['label' => 'Challans', 'permissions' => [
            'view_challans' => 'View',
            'create_challans' => 'Create',
            'update_challans' => 'Update',
            'delete_challans' => 'Delete',
            'print_challans' => 'Print',
            'dispatch_challans' => 'Dispatch / Deliver',
            'cancel_challans' => 'Cancel',
        ]],
        'invoices' => ['label' => 'Invoices', 'permissions' => [
            'view_invoices' => 'View',
            'create_invoices' => 'Create',
            'update_invoices' => 'Update',
            'delete_invoices' => 'Delete',
            'print_invoices' => 'Print',
        ]],
        'payments' => ['label' => 'Payments', 'permissions' => [
            'view_payments' => 'View',
            'create_payments' => 'Create',
        ]],
        'reports' => ['label' => 'Reports', 'permissions' => [
            'view_purchase_reports' => 'Purchase',
            'view_challan_reports' => 'Challan',
            'view_invoice_reports' => 'Invoice',
            'view_payment_reports' => 'Payment',
        ]],
        'emails' => ['label' => 'Emails', 'permissions' => [
            'view_emails' => 'View',
        ]],
        'trash' => ['label' => 'Trash', 'permissions' => [
            'view_trash' => 'View',
            'restore_trash' => 'Restore',
            'delete_trash' => 'Delete Permanently',
        ]],
        'users' => ['label' => 'Users', 'permissions' => [
            'view_users' => 'View',
            'create_users' => 'Create',
            'update_users' => 'Update',
            'delete_users' => 'Delete',
        ]],
        'roles' => ['label' => 'Roles', 'permissions' => [
            'view_roles' => 'View',
            'create_roles' => 'Create',
            'update_roles' => 'Update',
            'delete_roles' => 'Delete',
        ]],
        'permissions' => ['label' => 'Permissions', 'permissions' => [
            'view_permissions' => 'View',
            'create_permissions' => 'Create',
            'update_permissions' => 'Update',
            'delete_permissions' => 'Delete',
        ]],
    ];

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_merge(...array_values(array_map(
            fn (array $group): array => array_keys($group['permissions']),
            self::GROUPS,
        )));
    }

    /**
     * Permission names belonging to the given modules.
     *
     * @return list<string>
     */
    public static function namesFor(string ...$groups): array
    {
        return array_merge(...array_map(
            fn (string $group): array => array_keys(self::GROUPS[$group]['permissions']),
            array_values($groups),
        ));
    }

    public static function isSystem(string $name): bool
    {
        return in_array($name, self::names(), true);
    }

    /**
     * Stored permissions arranged by module, with user-defined ones last.
     *
     * @return list<array{key: string, label: string, permissions: list<array{id: int, name: string, label: string, is_system: bool, roles_count: int}>}>
     */
    public static function grouped(): array
    {
        /** @var Collection<string, Permission> $stored */
        $stored = Permission::query()->withCount('roles')->orderBy('name')->get()->keyBy('name');
        $groups = [];

        foreach (self::GROUPS as $key => $group) {
            $permissions = [];

            foreach ($group['permissions'] as $name => $label) {
                if ($permission = $stored->pull($name)) {
                    $permissions[] = self::present($permission, $label, true);
                }
            }

            if ($permissions !== []) {
                $groups[] = ['key' => $key, 'label' => $group['label'], 'permissions' => $permissions];
            }
        }

        if ($stored->isNotEmpty()) {
            $groups[] = [
                'key' => 'custom',
                'label' => 'Custom',
                'permissions' => array_values($stored
                    ->map(fn (Permission $permission): array => self::present($permission, Str::headline($permission->name), false))
                    ->all()),
            ];
        }

        return $groups;
    }

    /**
     * @return array{id: int, name: string, label: string, is_system: bool, roles_count: int}
     */
    private static function present(Permission $permission, string $label, bool $isSystem): array
    {
        return [
            'id' => $permission->id,
            'name' => $permission->name,
            'label' => $label,
            'is_system' => $isSystem,
            'roles_count' => (int) $permission->getAttribute('roles_count'),
        ];
    }
}
