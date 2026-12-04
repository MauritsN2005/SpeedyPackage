<?php

/*
 * Hier koppel ik de eigen inlogschermen en accountacties aan Fortify.
 */

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use App\Services\Pakketten\RecipientLinks;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Ik stel in welke schermen en acties Fortify gebruikt en hoeveel pogingen voor inloggen en 2FA zijn
     * toegestaan.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::registerView(fn () => view('auth.register'));
        Fortify::verifyEmailView(fn () => view('auth.verify'));
        Fortify::twoFactorChallengeView(fn () => view('auth.challenge'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset', ['request' => $request]));
        Fortify::confirmPasswordView(fn () => view('auth.confirm'));

        VerifyEmail::toMailUsing(fn (User $user, string $url) => (new MailMessage)
            ->subject('Bevestig je e-mailadres bij SpeedyPackage')
            ->greeting('Hallo '.$user->name)
            ->line('Bevestig je e-mailadres om je SpeedyPackage-account te openen.')
            ->action('E-mailadres bevestigen', $url));
        ResetPassword::toMailUsing(fn (User $user, string $token) => (new MailMessage)
            ->subject($user->hasVerifiedEmail() ? 'Nieuw wachtwoord kiezen voor SpeedyPackage' : 'Stel je SpeedyPackage-account in')
            ->greeting('Hallo '.$user->name)
            ->line($user->hasVerifiedEmail()
                ? 'Gebruik de link om een nieuw wachtwoord te kiezen.'
                : 'Kies een wachtwoord via deze link om tegelijk je e-mailadres te bevestigen.')
            ->action('Wachtwoord kiezen', route('password.reset', ['token' => $token, 'email' => $user->email])));

        Fortify::authenticateUsing(function (Request $request): ?User {
            $request->merge(['remember' => false]);
            $email = Str::lower($request->string('email')->trim()->value());
            $user = User::query()->where('email', $email)->first();
            if ($user === null || ! Hash::check($request->input('password'), $user->password) || ! $user->is_active) {
                return null;
            }
            if (Hash::needsRehash($user->password)) {
                $user->forceFill(['password' => Hash::make($request->input('password'))])->save();
            }

            return $user;
        });

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::lower($request->string('email')->value()).'|'.$request->ip()),
            Limit::perMinute(25)->by($request->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $request) => [
            Limit::perMinute(5)->by($request->session()->get('login.id', $request->ip())),
            Limit::perMinute(25)->by($request->ip()),
        ]);

        Event::listen(Verified::class, fn (Verified $event) => app(RecipientLinks::class)->forUser($event->user));
    }
}
