<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionRegistry;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Safe to re-run: existing roles keep the permissions an admin gave them.
     */
    public function run(): void
    {
        foreach (PermissionRegistry::names() as $name) {
            Permission::firstOrCreate(['name' => $name]);
        }

        Role::firstOrCreate(['name' => Role::SUPER_ADMIN])
            ->permissions()
            ->sync(Permission::pluck('id'));

        foreach ($this->defaultRoles() as $name => $permissions) {
            $role = Role::firstOrCreate(['name' => $name]);

            if ($role->wasRecentlyCreated) {
                $role->permissions()->sync(Permission::whereIn('name', $permissions)->pluck('id'));
            }
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function defaultRoles(): array
    {
        return [
            'admin' => PermissionRegistry::names(),
            'moderator' => [
                ...PermissionRegistry::namesFor('dashboard', 'parties', 'products', 'challans', 'invoices', 'payments', 'reports', 'emails'),
                'view_trash',
                'restore_trash',
            ],
            'accountant' => [
                ...PermissionRegistry::namesFor('dashboard', 'invoices', 'payments'),
                'view_parties',
                'view_challans',
                'print_challans',
                'view_invoice_reports',
                'view_payment_reports',
            ],
        ];
    }
}
