<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable(['name', 'email', 'password', 'role', 'region_code', 'is_active'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    public const Roles = [
        'customer' => 'Klant',
        'depot' => 'Distributiemedewerker',
        'courier' => 'Koerier',
        'admin' => 'Beheerder',
    ];

    protected $attributes = [
        'role' => 'customer',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_code');
    }

    public function roleGrants(): HasMany
    {
        return $this->hasMany(UserRoleGrant::class);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true)
            || $this->roleGrants->contains(fn (UserRoleGrant $grant): bool => in_array($grant->role, $roles, true));
    }

    public function scopeWithRole(Builder $query, string $role, ?string $regionCode = null): Builder
    {
        $matches = fn (Builder $roles): Builder => $roles->where('role', $role)
            ->when($regionCode !== null, fn (Builder $roles): Builder => $roles->where('region_code', $regionCode));

        return $query->where(fn (Builder $users): Builder => $users->where($matches)->orWhereHas('roleGrants', $matches));
    }

    public function courierRegion(): ?Region
    {
        return $this->role === 'courier'
            ? $this->region
            : $this->roleGrants->firstWhere('role', 'courier')?->region;
    }

    public function registersForCustomer(bool $onBehalf): bool
    {
        return $this->hasRole('depot') && ($onBehalf || ! $this->hasRole('customer'));
    }

    public function dashboardRoute(): string
    {
        return match ($this->role) {
            'depot' => 'distributie.index',
            'courier' => 'koerier.index',
            'admin' => 'beheer.index',
            default => 'klant.index',
        };
    }
}
