<?php

/*
 * Dit is het gebruikersaccount met inloggen, e-mailverificatie, 2FA en rollen.
 */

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
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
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

    /**
     * Laravel hasht het wachtwoord en behandelt de bevestigingsmomenten als datums.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Dit is het rayon bij de hoofdrol van het account.
     */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_code');
    }

    /**
     * Extra rollen zitten apart, zodat één oefenaccount verschillende werkruimtes kan gebruiken.
     */
    public function roleGrants(): HasMany
    {
        return $this->hasMany(UserRoleGrant::class);
    }

    /**
     * Ik kijk naar de hoofdrol en naar de extra rollen van dit account.
     */
    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true)
            || $this->roleGrants->contains(fn (UserRoleGrant $grant): bool => in_array($grant->role, $roles, true));
    }

    /**
     * Ik voeg de rolnaam toe aan SpeedyPackage, zodat ik accounts herken in de authenticator.
     */
    public function twoFactorIssuer(): string
    {
        $appName = config('app.name');
        $roleLabels = array_filter(self::Roles, $this->hasRole(...), ARRAY_FILTER_USE_KEY);

        if ($roleLabels === []) {
            return $appName;
        }

        $roles = count($roleLabels) === count(self::Roles) ? 'Alle rollen' : implode(' + ', $roleLabels);

        return $appName.' - '.$roles;
    }

    /**
     * Fortify maakt de link voor de 2FA-QR met de herkenbare accountnaam.
     */
    public function twoFactorQrCodeUrl(): string
    {
        return app(TwoFactorAuthenticationProvider::class)->qrCodeUrl(
            $this->twoFactorIssuer(),
            $this->{Fortify::username()},
            Fortify::currentEncrypter()->decrypt($this->two_factor_secret)
        );
    }

    /**
     * Met dit queryfilter zoek ik accounts met een bepaalde rol en eventueel een bepaald rayon.
     */
    public function scopeWithRole(Builder $query, string $role, ?string $regionCode = null): Builder
    {
        $matches = fn (Builder $roles): Builder => $roles->where('role', $role)
            ->when($regionCode !== null, fn (Builder $roles): Builder => $roles->where('region_code', $regionCode));

        return $query->where(fn (Builder $users): Builder => $users->where($matches)->orWhereHas('roleGrants', $matches));
    }

    /**
     * Het koeriersrayon kan bij de hoofdrol of bij een extra koeriersrol staan.
     */
    public function courierRegion(): ?Region
    {
        return $this->role === 'courier'
            ? $this->region
            : $this->roleGrants->firstWhere('role', 'courier')?->region;
    }

    /**
     * Een distributiemedewerker kan namens een klant aanmelden. Bij meerdere rollen kan hij die keuze
     * zelf maken.
     */
    public function registersForCustomer(bool $onBehalf): bool
    {
        return $this->hasRole('depot') && ($onBehalf || ! $this->hasRole('customer'));
    }

    /**
     * De hoofdrol bepaalt op welke werkruimte iemand begint na inloggen.
     */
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
