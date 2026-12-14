<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();

        $roles = Role::with('permissions')->withCount('users')->orderBy('id')->get()->map(fn (Role $role): array => [
            'id' => $role->id,
            'name' => $role->name,
            'is_super_admin' => $role->isSuperAdmin(),
            'can_manage' => ! $role->isSuperAdmin() && $actor->canManageRole($role),
            'users_count' => (int) $role->getAttribute('users_count'),
            'permission_ids' => $role->permissions->modelKeys(),
        ]);

        return Inertia::render('roles/Index', [
            'roles' => $roles,
            'permissionGroups' => PermissionRegistry::grouped(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRole($request);

        DB::transaction(function () use ($validated): void {
            Role::create(['name' => $validated['name']])
                ->permissions()
                ->sync($validated['permissions'] ?? []);
        });

        return back()->with('success', 'Role created successfully.');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->ensureManageable($request->user(), $role);

        $validated = $this->validateRole($request, $role);

        DB::transaction(function () use ($role, $validated): void {
            $role->update(['name' => $validated['name']]);

            if (array_key_exists('permissions', $validated)) {
                $role->permissions()->sync($validated['permissions']);
            }
        });

        return back()->with('success', 'Role updated successfully.');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $this->ensureManageable($request->user(), $role);

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'This role is assigned to users. Move them to another role first.',
            ]);
        }

        $role->delete();

        return back()->with('success', 'Role deleted successfully.');
    }

    /**
     * @return array{name: string, permissions?: list<int>}
     */
    private function validateRole(Request $request, ?Role $role = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($role)],
            'permissions' => ['array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $permissionNames = Permission::whereKey($validated['permissions'] ?? [])->pluck('name')->all();

        if (! $request->user()->hasAllPermissions($permissionNames)) {
            throw ValidationException::withMessages([
                'permissions' => 'You can only grant permissions that you have yourself.',
            ]);
        }

        return $validated;
    }

    private function ensureManageable(User $actor, Role $role): void
    {
        abort_if($role->isSuperAdmin(), 403, 'The super admin role cannot be changed.');
        abort_unless($actor->canManageRole($role), 403, 'You cannot change a role with more access than your own.');
    }
}
