<?php

namespace App\Policies;

use App\Models\Parcel;
use App\Models\User;

class ParcelPolicy
{
    public function view(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('depot')
            || $this->customerCanView($user, $parcel)
            || ($user->hasRole('courier') && (int) $parcel->handoff?->courier_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('customer', 'depot');
    }

    public function label(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('depot') || ($user->hasRole('customer') && (int) $parcel->sender_user_id === $user->id);
    }

    public function recipient(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('customer') && $parcel->recipients()->whereKey($user->id)->exists();
    }

    public function trackFromEmail(User $user, Parcel $parcel): bool
    {
        return $this->customerCanView($user, $parcel);
    }

    private function customerCanView(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('customer')
            && ((int) $parcel->sender_user_id === $user->id || $this->recipient($user, $parcel));
    }
}
