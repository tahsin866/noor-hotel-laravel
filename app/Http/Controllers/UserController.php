<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        $users = User::with('roles:id,name')->orderBy('name')->get()->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name]),
        ]);

        return Inertia::render('users/Index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'roles' => 'array',
            'roles.*' => 'integer|exists:roles,id',
        ]);

        if ($error = $this->superAdminGuard($request, $validated['roles'] ?? [])) {
            return $error;
        }

        // The User model's 'hashed' cast hashes the password.
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);

        $user->roles()->sync($validated['roles'] ?? []);

        return $this->respond($request, 'User created successfully.', ['id' => $user->id], 201);
    }

    public function update(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'password' => 'nullable|string|min:8|confirmed',
            'roles' => 'array',
            'roles.*' => 'integer|exists:roles,id',
        ]);

        if (array_key_exists('roles', $validated)) {
            if ($error = $this->superAdminGuard($request, $validated['roles'] ?? [], $user)) {
                return $error;
            }
        }

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        if (! empty($validated['password'])) {
            $user->password = $validated['password'];
        }

        $user->save();

        if (array_key_exists('roles', $validated)) {
            $user->roles()->sync($validated['roles'] ?? []);
        }

        return $this->respond($request, 'User updated successfully.');
    }

    public function destroy(Request $request, User $user): JsonResponse|RedirectResponse
    {
        if ($request->user()->is($user)) {
            return $this->respond($request, 'You cannot delete your own account.', status: 422);
        }

        if ($user->isSuperAdmin() && ! $request->user()->isSuperAdmin()) {
            return $this->respond($request, 'Only a super admin can delete another super admin.', status: 403);
        }

        $user->delete();

        return $this->respond($request, 'User deleted successfully.');
    }

    /**
     * Only super admins may grant or revoke super_admin, and nobody may remove it from themselves.
     *
     * @param  array<int, int|string>  $roleIds
     */
    private function superAdminGuard(Request $request, array $roleIds, ?User $target = null): JsonResponse|RedirectResponse|null
    {
        $superAdminId = Role::where('name', Role::SUPER_ADMIN)->value('id');
        $grantsSuperAdmin = in_array($superAdminId, array_map('intval', $roleIds), true);
        $targetIsSuperAdmin = $target?->isSuperAdmin() ?? false;

        if (($grantsSuperAdmin || $targetIsSuperAdmin) && ! $request->user()->isSuperAdmin()) {
            return $this->respond($request, 'Only a super admin can manage the super_admin role.', status: 403);
        }

        if ($target && $request->user()->is($target) && $targetIsSuperAdmin && ! $grantsSuperAdmin) {
            return $this->respond($request, 'You cannot remove the super_admin role from yourself.', status: 422);
        }

        return null;
    }
}
