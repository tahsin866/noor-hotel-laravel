<?php

use App\Models\Challan;
use App\Models\Party;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route as Router;

/**
 * @return list<string>
 */
function permissionsRequiredBy(Route $route): array
{
    return collect($route->gatherMiddleware())
        ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'permission:'))
        ->flatMap(fn (string $middleware) => explode(',', substr($middleware, strlen('permission:'))))
        ->values()
        ->all();
}

test('every api and admin route requires a login and a known permission', function () {
    $routes = collect(Router::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => str_starts_with($route->uri(), 'api/') || str_starts_with($route->uri(), 'admin/'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $label = implode('|', $route->methods()).' '.$route->uri();

        expect($route->gatherMiddleware())->toContain('auth');
        expect(permissionsRequiredBy($route))->not->toBeEmpty("{$label} has no permission");
    }

    $used = collect(Router::getRoutes()->getRoutes())->flatMap(fn (Route $route) => permissionsRequiredBy($route))->unique();

    expect($used->diff(PermissionRegistry::names())->all())->toBe([]);
});

test('guests cannot use the api', function () {
    $this->getJson('/api/invoices')->assertUnauthorized();
    $this->postJson('/api/party', [])->assertUnauthorized();
    $this->deleteJson('/api/challans/1')->assertUnauthorized();
});

test('party crud permissions are enforced one by one', function (string $permission, array $allowed) {
    $party = Party::factory()->create();
    $this->actingAs(User::factory()->withPermissions($permission)->create());

    $statuses = [
        'view' => $this->get('/party')->status(),
        'create' => $this->postJson('/api/party', [])->status(),
        'update' => $this->putJson("/api/party/{$party->id}", [])->status(),
        'delete' => $this->deleteJson("/api/party/{$party->id}")->status(),
    ];

    foreach ($statuses as $action => $status) {
        expect($status === 403)->toBe(! in_array($action, $allowed, true), "{$action} returned {$status}");
    }
})->with([
    ['view_parties', ['view']],
    ['create_parties', ['create']],
    ['update_parties', ['update']],
    ['delete_parties', ['delete']],
]);

test('pages are forbidden without their permission', function (string $url) {
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
})->with([
    '/party', '/po', '/chalans', '/invoices', '/payments', '/emails', '/trash',
    '/report', '/report/purchase', '/report/challan', '/report/invoice', '/report/payment',
    '/admin/users', '/admin/roles', '/admin/permissions',
]);

test('cancelling a challan needs its own permission', function () {
    $challan = Challan::factory()->create(['status' => 'pending']);

    $this->actingAs(User::factory()->withPermissions('dispatch_challans')->create())
        ->patchJson("/api/challans/{$challan->id}/status", ['status' => 'cancelled'])
        ->assertForbidden();
    expect($challan->fresh()->status)->toBe('pending');

    $this->actingAs(User::factory()->withPermissions('cancel_challans')->create());
    $this->patchJson("/api/challans/{$challan->id}/status", ['status' => 'dispatched'])->assertForbidden();
    $this->patchJson("/api/challans/{$challan->id}/status", ['status' => 'cancelled'])->assertOk();
});

test('super admin passes every check even for permissions missing from the database', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    Permission::query()->delete();

    $this->actingAs($superAdmin)->get('/party')->assertOk();
    expect(Gate::forUser($superAdmin)->allows('delete_invoices'))->toBeTrue();
});

test('can checks resolve against role permissions', function () {
    $user = User::factory()->withPermissions('view_parties')->create();

    expect($user->can('view_parties'))->toBeTrue()
        ->and($user->can('delete_parties'))->toBeFalse();
});

test('users without dashboard access land on the first page they may open', function () {
    $this->actingAs(User::factory()->withPermissions('view_invoices')->create())
        ->get('/dashboard')->assertRedirect(route('invoices'));
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')->assertRedirect(route('profile.edit'));
});

test('migration expands legacy permissions into crud permissions and back', function () {
    $migration = require collect(glob(database_path('migrations/*_expand_permissions_to_crud.php')))->sole();
    DB::table('permissions')->delete();

    $operator = Role::create(['name' => 'Operator']);
    foreach (['manage_challans', 'print_challans', 'view_dashboard', 'Just View'] as $name) {
        $operator->permissions()->attach(Permission::create(['name' => $name]));
    }
    $superAdmin = Role::create(['name' => 'super_admin']);

    $migration->up();

    expect($operator->permissions()->pluck('name')->all())->toEqualCanonicalizing([
        'view_challans', 'create_challans', 'update_challans', 'delete_challans',
        'view_challan_reports', 'print_challans', 'view_dashboard', 'Just View',
    ]);
    expect($superAdmin->permissions()->pluck('name')->all())->toEqualCanonicalizing(PermissionRegistry::names());
    expect(Permission::where('name', 'like', 'manage_%')->exists())->toBeFalse();

    $migration->down();

    expect($operator->permissions()->pluck('name')->all())
        ->toEqualCanonicalizing(['manage_challans', 'print_challans', 'view_dashboard', 'Just View']);
});
