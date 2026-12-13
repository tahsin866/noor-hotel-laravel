<?php

namespace Tests;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /** Create a user holding the super_admin role (seeds roles and permissions if needed). */
    public function superAdmin(array $attributes = []): User
    {
        if (! Role::where('name', Role::SUPER_ADMIN)->exists()) {
            $this->seed(RolePermissionSeeder::class);
        }

        $user = User::factory()->create($attributes);
        $user->roles()->attach(Role::where('name', Role::SUPER_ADMIN)->value('id'));

        return $user->fresh();
    }

    /** Log in as a super admin, so permission-protected routes are reachable. */
    public function signInAsSuperAdmin(): User
    {
        $user = $this->superAdmin();
        $this->actingAs($user);

        return $user;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
