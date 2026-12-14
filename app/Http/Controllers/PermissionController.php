<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Support\PermissionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('permissions/Index', [
            'permissionGroups' => PermissionRegistry::grouped(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Permission::create($this->validatePermission($request));

        return back()->with('success', 'Permission created successfully.');
    }

    public function update(Request $request, Permission $permission): RedirectResponse
    {
        $this->ensureCustom($permission);

        $permission->update($this->validatePermission($request, $permission));

        return back()->with('success', 'Permission updated successfully.');
    }

    public function destroy(Permission $permission): RedirectResponse
    {
        $this->ensureCustom($permission);

        $permission->delete();

        return back()->with('success', 'Permission deleted successfully.');
    }

    /**
     * @return array{name: string}
     */
    private function validatePermission(Request $request, ?Permission $permission = null): array
    {
        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z][a-z0-9_]*$/',
                Rule::notIn(PermissionRegistry::names()),
                Rule::unique('permissions', 'name')->ignore($permission),
            ],
        ], [
            'name.regex' => 'Use lowercase letters, numbers and underscores only, e.g. export_invoices.',
            'name.not_in' => 'This name is reserved for a system permission.',
        ]);
    }

    private function ensureCustom(Permission $permission): void
    {
        abort_if(
            PermissionRegistry::isSystem($permission->name),
            403,
            'System permissions are used by the application and cannot be changed.',
        );
    }
}
