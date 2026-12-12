<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Permissions each legacy permission is expanded into. Roles that hold the
     * legacy permission receive all of them, so nobody loses module access.
     *
     * @var array<string, list<string>>
     */
    private array $expansions = [
        'manage_parties' => ['view_parties', 'create_parties', 'update_parties', 'delete_parties'],
        'manage_products' => ['view_products', 'create_products', 'update_products', 'delete_products', 'view_purchase_reports', 'view_emails'],
        'manage_challans' => ['view_challans', 'create_challans', 'update_challans', 'delete_challans', 'view_challan_reports'],
        'manage_invoices' => ['view_invoices', 'create_invoices', 'update_invoices', 'delete_invoices', 'print_invoices', 'view_invoice_reports'],
        'manage_payments' => ['view_payments', 'create_payments', 'view_payment_reports'],
        'manage_users' => ['view_users', 'create_users', 'update_users', 'delete_users'],
        'manage_roles' => ['view_roles', 'create_roles', 'update_roles', 'delete_roles', 'view_permissions', 'create_permissions', 'update_permissions', 'delete_permissions'],
        'print_challans' => ['view_challans'],
    ];

    /**
     * Permissions that have no legacy module permission to expand from.
     *
     * @var list<string>
     */
    private array $standalone = [
        'view_dashboard',
        'print_challans',
        'dispatch_challans',
        'cancel_challans',
        'view_trash',
        'restore_trash',
        'delete_trash',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $names = array_values(array_unique([...$this->standalone, ...array_merge(...array_values($this->expansions))]));
            $this->createPermissions($names);

            foreach ($this->expansions as $legacy => $replacements) {
                $this->grant($this->rolesHolding([$legacy]), $replacements);
            }

            $this->grant(
                DB::table('roles')->whereIn('name', ['super_admin', 'admin'])->pluck('id')->all(),
                $names,
            );

            DB::table('permissions')->whereIn('name', $this->legacyNames())->delete();
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $this->createPermissions($this->legacyNames());

            foreach ($this->legacyNames() as $legacy) {
                $this->grant($this->rolesHolding($this->expansions[$legacy]), [$legacy]);
            }

            DB::table('permissions')
                ->whereIn('name', [
                    ...array_merge(...array_values($this->expansions)),
                    'view_trash', 'restore_trash', 'delete_trash',
                ])
                ->delete();
        });
    }

    /**
     * @return list<string>
     */
    private function legacyNames(): array
    {
        return array_values(array_filter(
            array_keys($this->expansions),
            fn (string $name): bool => str_starts_with($name, 'manage_'),
        ));
    }

    /**
     * @param  list<string>  $names
     */
    private function createPermissions(array $names): void
    {
        DB::table('permissions')->insertOrIgnore(array_map(fn (string $name): array => [
            'name' => $name,
            'guard' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ], $names));
    }

    /**
     * @param  list<string>  $permissionNames
     * @return list<int>
     */
    private function rolesHolding(array $permissionNames): array
    {
        return DB::table('permission_role')
            ->join('permissions', 'permissions.id', '=', 'permission_role.permission_id')
            ->whereIn('permissions.name', $permissionNames)
            ->distinct()
            ->pluck('permission_role.role_id')
            ->all();
    }

    /**
     * @param  list<int>  $roleIds
     * @param  list<string>  $permissionNames
     */
    private function grant(array $roleIds, array $permissionNames): void
    {
        $permissionIds = DB::table('permissions')->whereIn('name', $permissionNames)->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('permission_role')->insertOrIgnore(
                $permissionIds->map(fn (int $permissionId): array => [
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ])->all(),
            );
        }
    }
};
