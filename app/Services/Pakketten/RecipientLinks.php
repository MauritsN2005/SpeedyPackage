<?php

/*
 * Deze service koppelt een zending aan het klantaccount van de ontvanger.
 */

namespace App\Services\Pakketten;

use App\Models\Parcel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecipientLinks
{
    /**
     * Als een klant zijn e-mailadres heeft bevestigd, koppel ik eerder aangemelde pakketten met dat
     * adres.
     */
    public function forUser(User $user): void
    {
        if (! $user->is_active || ! $user->hasVerifiedEmail() || ! $user->hasRole('customer')) {
            return;
        }

        Parcel::query()
            ->where('recipient_email', Str::lower($user->email))
            ->whereDoesntHave('recipients')
            ->eachById(function (Parcel $parcel) use ($user): void {
                DB::transaction(function () use ($parcel, $user): void {
                    $this->link($parcel->reloadForProcessing(), $user);
                }, 3);
            });
    }

    /**
     * Bij een nieuwe zending kijk ik of er al een actief klantaccount met dit bevestigde adres bestaat.
     */
    public function forNewParcel(Parcel $parcel): void
    {
        $user = User::query()->where('email', $parcel->recipient_email)
            ->withRole('customer')->where('is_active', true)->whereNotNull('email_verified_at')->first();

        if ($user !== null) {
            $this->link($parcel, $user);
        }
    }

    /**
     * Ik controleer het e-mailadres en leg de koppeling maar één keer vast.
     */
    private function link(Parcel $parcel, User $user): void
    {
        if (Str::lower($parcel->recipient_email) !== Str::lower($user->email) || $parcel->recipients()->exists()) {
            return;
        }

        $parcel->recipients()->attach($user->id, ['linked_at' => now()]);
    }
}
