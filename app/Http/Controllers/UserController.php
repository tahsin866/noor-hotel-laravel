<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();

        $users = User::with('roles.permissions')->orderBy('name')->get()->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_self' => $user->is($actor),
            'can_manage' => $actor->canManageUser($user),
            'roles' => $user->roles->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
            ]),
        ]);

        $roles = Role::with('permissions')->orderBy('id')->get()->map(fn (Role $role): array => [
            'id' => $role->id,
            'name' => $role->name,
            'can_assign' => $actor->canManageRole($role),
        ]);

        return Inertia::render('users/Index', [
            'users' => $users,
            'roles' => $roles,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateUser($request);

        DB::transaction(function () use ($validated): void {
            User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ])->roles()->sync($validated['roles'] ?? []);
        });

        return back()->with('success', 'User created successfully.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureManageable($request->user(), $user);

        $validated = $this->validateUser($request, $user);

        if (array_key_exists('roles', $validated)) {
            $this->ensureSuperAdminRemains($user, $validated['roles']);
        }

        DB::transaction(function () use ($user, $validated): void {
            $user->update([
                'name' => $validated['name'],
                'email' => $validated['email'],
                ...(empty($validated['password']) ? [] : ['password' => $validated['password']]),
            ]);

            if (array_key_exists('roles', $validated)) {
                $user->roles()->sync($validated['roles']);
            }
        });

        return back()->with('success', 'User updated successfully.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->ensureManageable($request->user(), $user);

        if ($user->is($request->user())) {
            throw ValidationException::withMessages([
                'user' => 'You cannot delete your own account from here.',
            ]);
        }

        $user->delete();

        return back()->with('success', 'User deleted successfully.');
    }

    /**
     * @return array{name: string, email: string, password?: string|null, roles?: list<int>}
     */
    private function validateUser(Request $request, ?User $user = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'roles' => ['array'],
            'roles.*' => ['integer', 'exists:roles,id'],
        ]);

        $canAssignAll = Role::with('permissions')
            ->findMany($validated['roles'] ?? [])
            ->every(fn (Role $role): bool => $request->user()->canManageRole($role));

        if (! $canAssignAll) {
            throw ValidationException::withMessages([
                'roles' => 'You cannot assign a role with more access than your own.',
            ]);
        }

        return $validated;
    }

    private function ensureManageable(User $actor, User $user): void
    {
        abort_unless($actor->canManageUser($user), 403, 'You cannot change a user with more access than your own.');
    }

    /**
     * @param  list<int>  $roleIds
     */
    private function ensureSuperAdminRemains(User $user, array $roleIds): void
    {
        if (! $user->isSuperAdmin() || Role::whereKey($roleIds)->where('name', Role::SUPER_ADMIN)->exists()) {
            return;
        }

        $hasAnotherSuperAdmin = User::whereKeyNot($user->id)
            ->whereHas('roles', fn ($query) => $query->where('name', Role::SUPER_ADMIN))
            ->exists();

        if (! $hasAnotherSuperAdmin) {
            throw ValidationException::withMessages([
                'roles' => 'At least one super admin must remain.',
            ]);
        }
    }
}
