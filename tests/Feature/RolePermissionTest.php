<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function userWithRole(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->value('id'));

    return $user->fresh();
}

$json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

test('a user without a role is blocked from protected and admin pages', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/invoices')->assertForbidden();
    $this->actingAs($user)->get('/admin/roles')->assertForbidden();
    $this->actingAs($user)->get('/admin/users')->assertForbidden();
});

test('permissions control page access per role', function () {
    $accountant = userWithRole('accountant');

    $this->actingAs($accountant)->get('/invoices')->assertOk();
    $this->actingAs($accountant)->get('/party')->assertForbidden();
    $this->actingAs($accountant)->get('/admin/roles')->assertForbidden();

    $moderator = userWithRole('moderator');
    $this->actingAs($moderator)->get('/party')->assertOk();
    $this->actingAs($moderator)->get('/admin/users')->assertForbidden();
});

test('super admin gets permissions created later automatically', function () {
    $superAdmin = userWithRole('super_admin');
    Permission::create(['name' => 'brand_new_permission']);

    expect($superAdmin->fresh()->hasPermission('brand_new_permission'))->toBeTrue();
});

test('admin can create, update and delete a role over fetch', function () use ($json) {
    $admin = userWithRole('super_admin');
    $permIds = Permission::whereIn('name', ['manage_invoices', 'view_dashboard'])->pluck('id')->all();

    $this->actingAs($admin)->postJson('/admin/roles', ['name' => 'cashier', 'permissions' => $permIds], $json)
        ->assertCreated()->assertJsonPath('message', 'Role created successfully.');

    $role = Role::where('name', 'cashier')->firstOrFail();
    expect($role->permissions()->count())->toBe(2);

    $this->actingAs($admin)->putJson("/admin/roles/{$role->id}", ['name' => 'head_cashier', 'permissions' => [$permIds[0]]], $json)
        ->assertOk();
    expect($role->fresh()->name)->toBe('head_cashier')
        ->and($role->permissions()->count())->toBe(1);

    $this->actingAs($admin)->deleteJson("/admin/roles/{$role->id}", [], $json)->assertOk();
    expect(Role::find($role->id))->toBeNull();
});

test('role validation errors come back as 422 json', function () use ($json) {
    $this->actingAs(userWithRole('super_admin'))->postJson('/admin/roles', ['name' => 'admin'], $json)
        ->assertStatus(422)->assertJsonValidationErrors('name');
});

test('super_admin role cannot be deleted or renamed', function () use ($json) {
    $superAdmin = userWithRole('super_admin');
    $role = Role::where('name', 'super_admin')->first();

    $this->actingAs($superAdmin)->deleteJson("/admin/roles/{$role->id}", [], $json)->assertStatus(422);
    $this->actingAs($superAdmin)->putJson("/admin/roles/{$role->id}", ['name' => 'boss'], $json)->assertStatus(422);
    expect($role->fresh()->name)->toBe('super_admin');
});

test('permission CRUD works', function () use ($json) {
    $admin = userWithRole('super_admin');

    $this->actingAs($admin)->postJson('/admin/permissions', ['name' => 'export_reports'], $json)->assertCreated();
    $permission = Permission::where('name', 'export_reports')->firstOrFail();
    expect($permission->guard)->toBe('web');

    $this->actingAs($admin)->putJson("/admin/permissions/{$permission->id}", ['name' => 'export_all_reports'], $json)->assertOk();
    expect($permission->fresh()->name)->toBe('export_all_reports');

    $this->actingAs($admin)->deleteJson("/admin/permissions/{$permission->id}", [], $json)->assertOk();
    expect(Permission::find($permission->id))->toBeNull();
});

test('user CRUD assigns roles and hashes passwords', function () use ($json) {
    $admin = userWithRole('super_admin');
    $accountantId = Role::where('name', 'accountant')->value('id');

    $this->actingAs($admin)->postJson('/admin/users', [
        'name' => 'Cash Desk',
        'email' => 'cash@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'roles' => [$accountantId],
    ], $json)->assertCreated();

    $user = User::where('email', 'cash@example.test')->firstOrFail();
    expect($user->hasRole('accountant'))->toBeTrue()
        ->and(Hash::check('password123', $user->password))->toBeTrue();

    $this->actingAs($admin)->putJson("/admin/users/{$user->id}", [
        'name' => 'Cash Desk 2',
        'email' => 'cash@example.test',
        'roles' => [],
    ], $json)->assertOk();
    expect($user->fresh()->roles)->toHaveCount(0);

    $this->actingAs($admin)->deleteJson("/admin/users/{$user->id}", [], $json)->assertOk();
    expect(User::find($user->id))->toBeNull();
});

test('only super admins can manage users, roles and permissions', function () use ($json) {
    foreach (['admin', 'moderator', 'accountant'] as $roleName) {
        $user = userWithRole($roleName);

        $this->actingAs($user)->get('/admin/users')->assertForbidden();
        $this->actingAs($user)->get('/admin/roles')->assertForbidden();
        $this->actingAs($user)->get('/admin/permissions')->assertForbidden();
        $this->actingAs($user)->postJson('/admin/roles', ['name' => 'sneaky'], $json)->assertForbidden();
        $this->actingAs($user)->postJson('/admin/permissions', ['name' => 'sneaky'], $json)->assertForbidden();
        $this->actingAs($user)->postJson('/admin/users', [
            'name' => 'X', 'email' => "x-{$roleName}@example.test",
            'password' => 'password123', 'password_confirmation' => 'password123',
        ], $json)->assertForbidden();
    }

    expect(Role::where('name', 'sneaky')->exists())->toBeFalse()
        ->and(Permission::where('name', 'sneaky')->exists())->toBeFalse();
});

test('super admin cannot delete themselves or drop their own super_admin role', function () use ($json) {
    $superAdmin = userWithRole('super_admin');

    $this->actingAs($superAdmin)->deleteJson("/admin/users/{$superAdmin->id}", [], $json)->assertStatus(422);
    $this->actingAs($superAdmin)->putJson("/admin/users/{$superAdmin->id}", [
        'name' => $superAdmin->name,
        'email' => $superAdmin->email,
        'roles' => [],
    ], $json)->assertStatus(422);
});

test('sidebar flag tells the frontend who is a super admin', function () {
    $this->actingAs(userWithRole('super_admin'))->get('/invoices')
        ->assertInertia(fn ($page) => $page->where('is_super_admin', true));
    $this->actingAs(userWithRole('admin'))->get('/invoices')
        ->assertInertia(fn ($page) => $page->where('is_super_admin', false));
});

test('shared inertia props expose the user permissions', function () {
    $this->actingAs(userWithRole('accountant'))->get('/invoices')
        ->assertInertia(fn ($page) => $page->where('permissions', fn ($perms) => collect($perms)->contains('manage_invoices')
            && ! collect($perms)->contains('manage_roles')));
});

test('api endpoints reject guests', function () use ($json) {
    $this->getJson('/api/invoices', $json)->assertUnauthorized();
    $this->postJson('/api/party', [], $json)->assertUnauthorized();
    $this->deleteJson('/api/invoices/1', [], $json)->assertUnauthorized();
    $this->getJson('/api/reports/payment', $json)->assertUnauthorized();
});

test('api endpoints follow the same permissions as their pages', function () use ($json) {
    $accountant = userWithRole('accountant');

    $this->actingAs($accountant)->getJson('/api/invoices', $json)->assertOk();
    $this->actingAs($accountant)->getJson('/api/payments', $json)->assertOk();
    $this->actingAs($accountant)->getJson('/api/reports/payment', $json)->assertOk();
    $this->actingAs($accountant)->postJson('/api/party', [], $json)->assertForbidden();
    $this->actingAs($accountant)->getJson('/api/products', $json)->assertForbidden();
    $this->actingAs($accountant)->postJson('/api/challans', [], $json)->assertForbidden();
});

test('payments-only role can use what the payments page needs', function () use ($json) {
    $role = Role::create(['name' => 'cashier']);
    $role->permissions()->sync(Permission::where('name', 'manage_payments')->pluck('id'));
    $user = User::factory()->create();
    $user->roles()->attach($role);

    $this->actingAs($user)->getJson('/api/invoices', $json)->assertOk();
    $this->actingAs($user)->getJson('/api/challans', $json)->assertOk();
    $this->actingAs($user)->postJson('/api/invoices', [], $json)->assertForbidden();
});

test('report, trash and email pages are permission protected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/report')->assertForbidden();
    $this->actingAs($user)->get('/trash')->assertForbidden();
    $this->actingAs($user)->get('/emails')->assertForbidden();

    $this->actingAs(userWithRole('accountant'))->get('/report/payment')->assertOk();
    $this->actingAs(userWithRole('accountant'))->get('/trash')->assertForbidden();
    $this->actingAs(userWithRole('moderator'))->get('/trash')->assertOk();
});
