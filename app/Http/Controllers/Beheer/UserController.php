<?php

/*
 * Hier beheert de beheerder gebruikers, hun rollen en uitnodigingen.
 */

namespace App\Http\Controllers\Beheer;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Laravel\Fortify\Fortify;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class UserController extends Controller
{
    private const Statuses = [
        'actief' => 'Account actief',
        'gedeactiveerd' => 'Gedeactiveerd',
        'email-bevestigd' => 'E-mail bevestigd',
        'email-te-bevestigen' => 'E-mail te bevestigen',
        '2fa-actief' => '2FA actief',
        '2fa-te-bevestigen' => '2FA te bevestigen',
        '2fa-uit' => '2FA uit',
    ];

    /**
     * Ik combineer de zoekterm, rol en gekozen status voordat ik de lijst per pagina ophaal.
     */
    public function index(Request $request): View
    {
        $statuses = self::Statuses;
        if (! Fortify::confirmsTwoFactorAuthentication()) {
            unset($statuses['2fa-te-bevestigen']);
        }
        $data = $request->validate([
            'zoek' => ['nullable', 'string', 'max:120'],
            'rol' => ['nullable', Rule::in(array_keys(User::Roles))],
            'status' => ['nullable', 'string', Rule::in(array_keys($statuses))],
        ]);
        $search = $data['zoek'] ?? '';

        return view('beheer.index', [
            'users' => User::query()->with(['region', 'roleGrants.region'])
                ->when($search, fn ($query) => $query->where(fn ($users) => $users
                    ->whereLike('name', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%')))
                ->when($data['rol'] ?? null, fn ($query, $role) => $query->withRole($role))
                ->when($data['status'] ?? null, $this->filterStatus(...))
                ->orderBy('name')->paginate(15)->withQueryString(),
            'search' => $search,
            'role' => $data['rol'] ?? '',
            'statuses' => $statuses,
            'selectedStatus' => $data['status'] ?? '',
        ]);
    }

    /**
     * Elke status heeft een eigen controle, zoals een bevestigd e-mailadres of actieve 2FA.
     */
    private function filterStatus(Builder $users, string $status): Builder
    {
        return match ($status) {
            'actief' => $users->where('is_active', true),
            'gedeactiveerd' => $users->where('is_active', false),
            'email-bevestigd' => $users->whereNotNull('email_verified_at'),
            'email-te-bevestigen' => $users->whereNull('email_verified_at'),
            '2fa-actief' => $users->whereNotNull('two_factor_secret')
                ->when(Fortify::confirmsTwoFactorAuthentication(), fn (Builder $query) => $query->whereNotNull('two_factor_confirmed_at')),
            '2fa-te-bevestigen' => $users->whereNotNull('two_factor_secret')->whereNull('two_factor_confirmed_at'),
            '2fa-uit' => $users->whereNull('two_factor_secret'),
        };
    }

    /**
     * Het formulier krijgt de rayons, zodat bij een koerier een rayon gekozen kan worden.
     */
    public function create(): View
    {
        return view('beheer.nieuw', ['regions' => Region::query()->orderBy('name')->get()]);
    }

    /**
     * Ik maak eerst het account aan. Daarna stuur ik de uitnodiging om zelf een wachtwoord te kiezen.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        try {
            $account = DB::transaction(function () use ($request): User {
                $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($actor->is_active && $actor->hasRole('admin'), 403);

                return User::create($request->validated() + ['password' => Str::random(48)]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => __('validation.attributes.email')])]);
        }

        return $this->sendInvitation($account, 'Het account is aangemaakt.');
    }

    /**
     * Ik open de instellingen en rayons voor het account dat de beheerder heeft gekozen.
     */
    public function edit(User $account): View
    {
        return view('beheer.gebruiker', [
            'account' => $account,
            'regions' => Region::query()->orderBy('name')->get(),
        ]);
    }

    /**
     * De beheerder kan opnieuw een uitnodiging sturen voor een account dat al bestaat.
     */
    public function invite(User $account): RedirectResponse
    {
        abort_unless($account->is_active && ! $account->hasVerifiedEmail(), 404);

        return $this->sendInvitation($account);
    }

    /**
     * Ik sla de rol, het rayon en de accountstatus samen op. De beheerder houdt toegang tot zijn eigen
     * account.
     */
    public function update(UpdateUserRequest $request, User $account): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $account, $data): void {
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->is_active && $actor->hasRole('admin'), 403);
            $target = User::query()->lockForUpdate()->findOrFail($account->id);
            $active = (bool) $data['is_active'];
            if ($target->id === $actor->id && ($data['role'] !== 'admin' || ! $active)) {
                throw ValidationException::withMessages(['role' => 'Een beheerder kan het eigen beheeraccount niet uitschakelen of omzetten.']);
            }

            $target->fill([
                'role' => $data['role'],
                'region_code' => $data['region_code'] ?? null,
                'is_active' => $active,
            ])->save();
            if (! $active && config('session.driver') === 'database') {
                DB::table(config('session.table'))->where('user_id', $target->id)->delete();
            }
        }, 3);

        return redirect()->route('beheer.index')->with('success', 'Het account is bijgewerkt.');
    }

    /**
     * De uitnodiging gebruikt de wachtwoordlink van Laravel. De melding op het scherm geeft aan of
     * verzenden lukte.
     */
    private function sendInvitation(User $account, string $creationMessage = ''): RedirectResponse
    {
        $response = redirect()->route('beheer.edit', $account);
        if ($creationMessage !== '') {
            $response->with('success', $creationMessage);
        }

        if (config('mail.default') === 'log') {
            return $response->with('warning', 'Zet e-mailverzending aan en verstuur daarna de uitnodiging.');
        }

        try {
            $status = Password::broker(config('fortify.passwords'))->sendResetLink([
                'email' => $account->email,
                'is_active' => true,
                'email_verified_at' => null,
            ]);
        } catch (TransportExceptionInterface $error) {
            Log::warning('De accountuitnodiging kon niet worden verzonden.', ['user_id' => $account->id, 'exception' => $error::class]);

            return $response->with('warning', 'De uitnodiging kon niet worden verzonden. Probeer het over een minuut opnieuw.');
        }

        if ($status !== Password::RESET_LINK_SENT) {
            return $response->with('warning', __($status));
        }

        return $response->with('success', trim($creationMessage.' De uitnodiging is verstuurd.'));
    }
}
