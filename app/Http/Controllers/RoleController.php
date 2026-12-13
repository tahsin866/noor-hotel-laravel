<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('roles/Index', [
            'roles' => Role::with('permissions:id,name')->withCount('users')->orderBy('name')->get(),
            'permissions' => Permission::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|alpha_dash|unique:roles,name',
            'permissions' => 'array',
            'permissions.*' => 'integer|exists:permissions,id',
        ]);

        $role = Role::create(['name' => $validated['name'], 'guard' => 'web']);
        $role->permissions()->sync($validated['permissions'] ?? []);

        return $this->respond($request, 'Role created successfully.', $role->load('permissions:id,name'), 201);
    }

    public function update(Request $request, Role $role): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|alpha_dash|unique:roles,name,'.$role->id,
            'permissions' => 'array',
            'permissions.*' => 'integer|exists:permissions,id',
        ]);

        if ($role->name === Role::SUPER_ADMIN && $validated['name'] !== Role::SUPER_ADMIN) {
            return $this->respond($request, 'The super_admin role cannot be renamed.', status: 422);
        }

        $role->update(['name' => $validated['name']]);

        if (array_key_exists('permissions', $validated)) {
            $role->permissions()->sync($validated['permissions'] ?? []);
        }

        return $this->respond($request, 'Role updated successfully.', $role->load('permissions:id,name'));
    }

    public function destroy(Request $request, Role $role): JsonResponse|RedirectResponse
    {
        if ($role->name === Role::SUPER_ADMIN) {
            return $this->respond($request, 'The super_admin role cannot be deleted.', status: 422);
        }

        if ($request->user()->roles->contains('id', $role->id) && ! $request->user()->isSuperAdmin()) {
            return $this->respond($request, 'You cannot delete a role you are currently assigned to.', status: 422);
        }

        $role->delete();

        return $this->respond($request, 'Role deleted successfully.');
    }
}
