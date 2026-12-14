<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('super admin can access admin roles page', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->roles()->attach(Role::where('name', 'super_admin')->first());

    $response = $this->actingAs($superAdmin)->get('/admin/roles');

    $response->assertOk();
});

test('non admin cannot access admin roles page', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get('/admin/roles');

    $response->assertForbidden();
});

test('super admin can create role', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->roles()->attach(Role::where('name', 'super_admin')->first());

    $response = $this->actingAs($superAdmin)->post('/admin/roles', [
        'name' => 'editor',
        'permissions' => [1],
    ]);

    $response->assertSessionHas('success');
    $this->assertDatabaseHas('roles', ['name' => 'editor']);
});

test('super admin can update role', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->roles()->attach(Role::where('name', 'super_admin')->first());

    $role = Role::where('name', 'admin')->first();

    $response = $this->actingAs($superAdmin)->put("/admin/roles/{$role->id}", [
        'name' => 'super_admin_updated',
        'permissions' => [1, 2],
    ]);

    $response->assertSessionHas('success');
    $this->assertDatabaseHas('roles', ['name' => 'super_admin_updated']);
});

test('super admin can delete role', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->roles()->attach(Role::where('name', 'super_admin')->first());

    $role = Role::create(['name' => 'temp_role', 'guard' => 'web']);

    $response = $this->actingAs($superAdmin)->delete("/admin/roles/{$role->id}");

    $response->assertSessionHas('success');
    $this->assertDatabaseMissing('roles', ['name' => 'temp_role']);
});

test('super admin can access admin permissions page', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->roles()->attach(Role::where('name', 'super_admin')->first());

    $response = $this->actingAs($superAdmin)->get('/admin/permissions');

    $response->assertOk();
});

test('non admin cannot access admin permissions page', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get('/admin/permissions');

    $response->assertForbidden();
});

test('super admin can create permission', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->roles()->attach(Role::where('name', 'super_admin')->first());

    $response = $this->actingAs($superAdmin)->post('/admin/permissions', [
        'name' => 'new_permission',
    ]);

    $response->assertSessionHas('success');
    $this->assertDatabaseHas('permissions', ['name' => 'new_permission']);
});

test('super admin can delete permission', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->roles()->attach(Role::where('name', 'super_admin')->first());

    $perm = Permission::create(['name' => 'delete_me', 'guard' => 'web']);

    $response = $this->actingAs($superAdmin)->delete("/admin/permissions/{$perm->id}");

    $response->assertSessionHas('success');
    $this->assertDatabaseMissing('permissions', ['name' => 'delete_me']);
});

test('role permission seeder creates expected roles and permissions', function () {
    $this->seed(RolePermissionSeeder::class);

    expect(Permission::pluck('name')->sort()->values()->all())
        ->toBe(collect(PermissionRegistry::names())->sort()->values()->all());

    expect(Role::pluck('name')->all())->toEqualCanonicalizing(['super_admin', 'admin', 'moderator', 'accountant']);

    $moderator = Role::where('name', 'moderator')->first()->permissions->pluck('name');
    expect($moderator)->toContain('delete_challans')->not->toContain('view_users', 'view_roles', 'delete_trash');

    $accountant = Role::where('name', 'accountant')->first()->permissions->pluck('name');
    expect($accountant)->toContain('create_payments')->not->toContain('create_challans');
});

test('re-seeding keeps role permissions customised by an admin', function () {
    $moderator = Role::where('name', 'moderator')->first();
    $moderator->permissions()->sync(Permission::where('name', 'view_challans')->pluck('id'));

    $this->seed(RolePermissionSeeder::class);

    expect($moderator->permissions()->pluck('name')->all())->toBe(['view_challans']);
});

test('roles page lists grouped permissions without clobbering the shared ones', function () {
    $this->actingAs(User::factory()->withPermissions('view_roles')->create())
        ->get('/admin/roles')
        ->assertInertia(fn (Assert $page) => $page
            ->component('roles/Index')
            ->where('auth.permissions', ['view_roles'])
            ->where('auth.is_super_admin', false)
            ->where('permissionGroups.1.key', 'parties')
            ->has('permissionGroups.1.permissions', 4)
            ->where('roles.0.name', 'super_admin')
            ->where('roles.0.can_manage', false)
        );
});

test('role abilities are enforced separately', function (string $permission, string $method, int $expected) {
    $role = Role::create(['name' => 'temp_role']);
    $user = User::factory()->withPermissions($permission)->create();

    $url = $method === 'post' ? '/admin/roles' : "/admin/roles/{$role->id}";
    $this->actingAs($user)->{$method}($url, $method === 'delete' ? [] : ['name' => 'renamed'])->assertStatus($expected);
})->with([
    'create with create_roles' => ['create_roles', 'post', 302],
    'create with view_roles' => ['view_roles', 'post', 403],
    'update with update_roles' => ['update_roles', 'put', 302],
    'update with create_roles' => ['create_roles', 'put', 403],
    'delete with delete_roles' => ['delete_roles', 'delete', 302],
    'delete with update_roles' => ['update_roles', 'delete', 403],
]);

test('super admin role cannot be changed or deleted', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $role = Role::where('name', 'super_admin')->first();

    $this->actingAs($superAdmin)->put("/admin/roles/{$role->id}", ['name' => 'x'])->assertForbidden();
    $this->actingAs($superAdmin)->delete("/admin/roles/{$role->id}")->assertForbidden();
});

test('role assigned to users cannot be deleted', function () {
    $role = Role::where('name', 'moderator')->first();
    User::factory()->create()->roles()->attach($role);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->delete("/admin/roles/{$role->id}")
        ->assertSessionHasErrors('role');

    $this->assertModelExists($role);
});

test('users cannot grant permissions they do not hold', function () {
    $user = User::factory()->withPermissions('create_roles', 'update_roles', 'view_roles')->create();
    $deleteUsers = Permission::where('name', 'delete_users')->value('id');
    $viewRoles = Permission::where('name', 'view_roles')->value('id');

    $this->actingAs($user)->post('/admin/roles', ['name' => 'sneaky', 'permissions' => [$deleteUsers]])
        ->assertSessionHasErrors('permissions');
    $this->actingAs($user)->put("/admin/roles/{$user->roles->first()->id}", ['name' => 'own', 'permissions' => [$deleteUsers]])
        ->assertSessionHasErrors('permissions');
    $this->actingAs($user)->post('/admin/roles', ['name' => 'allowed', 'permissions' => [$viewRoles]])
        ->assertSessionHasNoErrors();

    expect(Role::where('name', 'sneaky')->exists())->toBeFalse();
});

test('users cannot manage or assign roles more powerful than their own', function () {
    $manager = User::factory()->withPermissions('view_users', 'create_users', 'update_users', 'delete_users')->create();
    $superAdmin = User::factory()->superAdmin()->create();
    $superAdminRole = Role::where('name', 'super_admin')->value('id');

    $this->actingAs($manager)->put("/admin/users/{$superAdmin->id}", [
        'name' => 'x', 'email' => 'x@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertForbidden();
    $this->actingAs($manager)->delete("/admin/users/{$superAdmin->id}")->assertForbidden();
    $this->actingAs($manager)->put("/admin/users/{$manager->id}", [
        'name' => $manager->name, 'email' => $manager->email, 'roles' => [$superAdminRole],
    ])->assertSessionHasErrors('roles');

    expect($manager->fresh()->isSuperAdmin())->toBeFalse();
});

test('super admin can create a user who can log in with the assigned role', function () {
    $role = Role::where('name', 'moderator')->first();

    $this->actingAs(User::factory()->superAdmin()->create())->post('/admin/users', [
        'name' => 'New', 'email' => 'new@example.com', 'password' => 'password123', 'password_confirmation' => 'password123', 'roles' => [$role->id],
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'new@example.com')->first();
    expect(Hash::check('password123', $user->password))->toBeTrue()
        ->and($user->roles->pluck('name')->all())->toBe(['moderator']);
});

test('the last super admin cannot be demoted and nobody deletes themselves', function () {
    $superAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($superAdmin)->put("/admin/users/{$superAdmin->id}", [
        'name' => $superAdmin->name, 'email' => $superAdmin->email, 'roles' => [],
    ])->assertSessionHasErrors('roles');
    $this->actingAs($superAdmin)->delete("/admin/users/{$superAdmin->id}")->assertSessionHasErrors('user');

    expect($superAdmin->fresh()->isSuperAdmin())->toBeTrue();
});

test('only custom permissions can be renamed or deleted', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $custom = Permission::create(['name' => 'export_data']);
    $system = Permission::where('name', 'view_parties')->first();

    $this->actingAs($superAdmin)->put("/admin/permissions/{$custom->id}", ['name' => 'export_all'])->assertSessionHasNoErrors();
    $this->actingAs($superAdmin)->put("/admin/permissions/{$custom->id}", ['name' => 'Bad Name'])->assertSessionHasErrors('name');
    $this->actingAs($superAdmin)->put("/admin/permissions/{$system->id}", ['name' => 'other'])->assertForbidden();
    $this->actingAs($superAdmin)->delete("/admin/permissions/{$system->id}")->assertForbidden();

    expect($custom->fresh()->name)->toBe('export_all');
});
