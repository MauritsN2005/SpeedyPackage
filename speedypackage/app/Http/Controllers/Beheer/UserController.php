<?php

namespace App\Http\Controllers\Beheer;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Region;
use App\Models\User;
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
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'zoek' => ['nullable', 'string', 'max:120'],
            'rol' => ['nullable', Rule::in(array_keys(User::Roles))],
        ]);
        $search = $data['zoek'] ?? '';

        return view('beheer.index', [
            'users' => User::query()->with(['region', 'roleGrants.region'])
                ->when($search, fn ($query) => $query->where(fn ($users) => $users
                    ->whereLike('name', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%')))
                ->when($data['rol'] ?? null, fn ($query, $role) => $query->withRole($role))
                ->orderBy('name')->paginate(15)->withQueryString(),
            'search' => $search,
            'role' => $data['rol'] ?? '',
        ]);
    }

    public function create(): View
    {
        return view('beheer.nieuw', ['regions' => Region::query()->orderBy('name')->get()]);
    }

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

    public function edit(User $account): View
    {
        return view('beheer.gebruiker', [
            'account' => $account,
            'regions' => Region::query()->orderBy('name')->get(),
        ]);
    }

    public function invite(User $account): RedirectResponse
    {
        abort_unless($account->is_active && ! $account->hasVerifiedEmail(), 404);

        return $this->sendInvitation($account);
    }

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
