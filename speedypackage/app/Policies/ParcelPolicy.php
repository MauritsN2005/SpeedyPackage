<?php

namespace App\Policies;

use App\Models\Parcel;
use App\Models\User;

class ParcelPolicy
{
    public function view(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('customer')
            && ((int) $parcel->sender_user_id === $user->id || $this->recipient($user, $parcel));
    }

    public function create(User $user): bool
    {
        return $user->hasRole('customer');
    }

    public function recipient(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('customer') && $parcel->recipients()->whereKey($user->id)->exists();
    }
}
