<?php

namespace Database\Factories;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * Give the user the role that bypasses every permission check.
     */
    public function superAdmin(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->roles()->attach(Role::firstOrCreate(['name' => Role::SUPER_ADMIN]));
        });
    }

    /**
     * Give the user a dedicated role holding exactly these permissions.
     */
    public function withPermissions(string ...$permissions): static
    {
        return $this->afterCreating(function (User $user) use ($permissions): void {
            $role = Role::create(['name' => 'role_'.Str::lower(Str::random(12))]);

            foreach ($permissions as $permission) {
                $role->permissions()->attach(Permission::firstOrCreate(['name' => $permission]));
            }

            $user->roles()->attach($role);
        });
    }
}
