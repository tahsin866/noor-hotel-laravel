<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function userWithRole(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->value('id'));

    return $user->fresh();
}

test('a user without a role is blocked from protected and admin pages', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/invoices')->assertForbidden();
    $this->actingAs($user)->get('/admin/roles')->assertForbidden();
    $this->actingAs($user)->get('/admin/users')->assertForbidden();
});

test('seeded roles control page access', function () {
    $accountant = userWithRole('accountant');

    $this->actingAs($accountant)->get('/invoices')->assertOk();
    $this->actingAs($accountant)->get('/po')->assertForbidden();
    $this->actingAs($accountant)->get('/admin/roles')->assertForbidden();

    $moderator = userWithRole('moderator');
    $this->actingAs($moderator)->get('/party')->assertOk();
    $this->actingAs($moderator)->get('/admin/users')->assertForbidden();
});

test('super admin gets permissions created later automatically', function () {
    $superAdmin = userWithRole(Role::SUPER_ADMIN);
    Permission::create(['name' => 'brand_new_permission']);

    expect($superAdmin->fresh()->hasAnyPermission('brand_new_permission'))->toBeTrue();
});

test('hasRole matches any of the given roles', function () {
    expect(userWithRole('accountant')->hasRole('accountant', 'moderator'))->toBeTrue()
        ->and(userWithRole('accountant')->hasRole('moderator'))->toBeFalse();
});

test('user crud assigns roles and hashes passwords', function () {
    $admin = userWithRole(Role::SUPER_ADMIN);
    $accountantId = Role::where('name', 'accountant')->value('id');

    $this->actingAs($admin)->post('/admin/users', [
        'name' => 'Cash Desk',
        'email' => 'cash@example.test',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'roles' => [$accountantId],
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'cash@example.test')->firstOrFail();
    expect($user->hasRole('accountant'))->toBeTrue()
        ->and(Hash::check('password123', $user->password))->toBeTrue();

    $this->actingAs($admin)->put("/admin/users/{$user->id}", [
        'name' => 'Cash Desk 2',
        'email' => 'cash@example.test',
        'roles' => [],
    ])->assertSessionHasNoErrors();
    expect($user->fresh()->roles)->toHaveCount(0);

    $this->actingAs($admin)->delete("/admin/users/{$user->id}")->assertSessionHasNoErrors();
    expect(User::find($user->id))->toBeNull();
});

test('shared inertia props tell the frontend who is a super admin', function () {
    $this->actingAs(userWithRole(Role::SUPER_ADMIN))->get('/invoices')
        ->assertInertia(fn ($page) => $page->where('auth.is_super_admin', true));
    $this->actingAs(userWithRole('admin'))->get('/invoices')
        ->assertInertia(fn ($page) => $page->where('auth.is_super_admin', false));
});

test('shared inertia props expose the user permissions', function () {
    $this->actingAs(userWithRole('accountant'))->get('/invoices')
        ->assertInertia(fn ($page) => $page->where('auth.permissions', fn ($permissions) => collect($permissions)->contains('view_invoices')
            && ! collect($permissions)->contains('view_roles')));
});

test('api endpoints reject guests', function () {
    $this->getJson('/api/invoices')->assertUnauthorized();
    $this->postJson('/api/party', [])->assertUnauthorized();
    $this->deleteJson('/api/invoices/1')->assertUnauthorized();
    $this->getJson('/api/reports/payment')->assertUnauthorized();
});

test('api endpoints follow the same permissions as their pages', function () {
    $accountant = userWithRole('accountant');

    $this->actingAs($accountant)->getJson('/api/invoices')->assertOk();
    $this->actingAs($accountant)->getJson('/api/payments')->assertOk();
    $this->actingAs($accountant)->getJson('/api/reports/payment')->assertOk();
    $this->actingAs($accountant)->postJson('/api/party', [])->assertForbidden();
    $this->actingAs($accountant)->getJson('/api/products')->assertForbidden();
    $this->actingAs($accountant)->postJson('/api/challans', [])->assertForbidden();
});

test('payments-only role can use what the payments page needs', function () {
    $user = User::factory()->withPermissions('view_payments', 'create_payments')->create();

    $this->actingAs($user)->getJson('/api/invoices')->assertOk();
    $this->actingAs($user)->getJson('/api/challans')->assertOk();
    $this->actingAs($user)->postJson('/api/invoices', [])->assertForbidden();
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
