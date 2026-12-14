<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Role> $roles
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** @var list<string>|null */
    private ?array $permissionNames = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    public function isSuperAdmin(): bool
    {
        return $this->roles->contains('name', Role::SUPER_ADMIN);
    }

    /**
     * Names of every permission granted through the user's roles.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return $this->permissionNames ??= array_values(Permission::query()
            ->when(
                ! $this->isSuperAdmin(),
                fn (Builder $query) => $query->whereHas('roles', fn (Builder $roles) => $roles->whereKey($this->roles->modelKeys())),
            )
            ->pluck('name')
            ->all());
    }

    public function hasRole(string ...$roles): bool
    {
        return $this->roles->whereIn('name', $roles)->isNotEmpty();
    }

    public function hasAnyPermission(string ...$permissions): bool
    {
        return $this->isSuperAdmin() || array_intersect($permissions, $this->permissionNames()) !== [];
    }

    /**
     * Whether the user holds every given permission, and so may hand them out.
     *
     * @param  array<array-key, string>  $permissions
     */
    public function hasAllPermissions(array $permissions): bool
    {
        return $this->isSuperAdmin() || array_diff($permissions, $this->permissionNames()) === [];
    }

    /**
     * Nobody may assign or change a role that is more powerful than themselves.
     */
    public function canManageRole(Role $role): bool
    {
        return $this->isSuperAdmin()
            || (! $role->isSuperAdmin() && $this->hasAllPermissions($role->permissions->pluck('name')->all()));
    }

    public function canManageUser(User $user): bool
    {
        return $user->roles->every(fn (Role $role): bool => $this->canManageRole($role));
    }
}
