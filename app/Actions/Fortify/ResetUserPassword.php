<?php

/*
 * Dit wordt gebruikt als iemand via een resetlink een nieuw wachtwoord kiest.
 */

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    /**
     * Het nieuwe wachtwoord moet aan de regels voldoen en overeenkomen met de bevestiging.
     */
    public function reset(CanResetPassword $user, array $input): void
    {
        $data = Validator::make($input, [
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers(), 'max:72'],
        ])->validate();

        /** @var User $user */
        $confirmEmail = $user->is_active && ! $user->hasVerifiedEmail();
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'remember_token' => Str::random(60),
            'email_verified_at' => $confirmEmail ? now() : $user->email_verified_at,
        ])->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)->delete();
        }
        if ($confirmEmail) {
            event(new Verified($user));
        }
    }
}
