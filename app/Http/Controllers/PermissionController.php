<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('permissions/Index', [
            'permissions' => Permission::withCount('roles')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|alpha_dash|unique:permissions,name',
        ]);

        $permission = Permission::create(['name' => $validated['name'], 'guard' => 'web']);

        return $this->respond($request, 'Permission created successfully.', $permission, 201);
    }

    public function update(Request $request, Permission $permission): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|alpha_dash|unique:permissions,name,'.$permission->id,
        ]);

        $permission->update(['name' => $validated['name']]);

        return $this->respond($request, 'Permission updated successfully.', $permission);
    }

    public function destroy(Request $request, Permission $permission): JsonResponse|RedirectResponse
    {
        $permission->delete();

        return $this->respond($request, 'Permission deleted successfully.');
    }
}
