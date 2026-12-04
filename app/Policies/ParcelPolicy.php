<?php

/*
 * Hier staat per handeling wie toegang krijgt tot een pakket.
 */

namespace App\Policies;

use App\Models\Parcel;
use App\Models\User;

class ParcelPolicy
{
    /**
     * Distributie mag pakketdetails zien. Klanten zien eigen pakketten en koeriers alleen hun toegewezen
     * pakketten.
     */
    public function view(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('depot')
            || $this->customerCanView($user, $parcel)
            || ($user->hasRole('courier') && (int) $parcel->handoff?->courier_id === $user->id);
    }

    /**
     * Klanten en distributiemedewerkers mogen een pakket aanmelden.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('customer', 'depot');
    }

    /**
     * Het verzendetiket is beschikbaar voor de afzender en distributie.
     */
    public function label(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('depot') || ($user->hasRole('customer') && (int) $parcel->sender_user_id === $user->id);
    }

    /**
     * Ik controleer of dit klantaccount als ontvanger aan het pakket gekoppeld is.
     */
    public function recipient(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('customer') && $parcel->recipients()->whereKey($user->id)->exists();
    }

    /**
     * De volgmail opent het pakket onder dezelfde regels als de klantpagina.
     */
    public function trackFromEmail(User $user, Parcel $parcel): bool
    {
        return $this->customerCanView($user, $parcel);
    }

    /**
     * Een klant kan zijn eigen verzonden zendingen en gekoppelde ontvangen zendingen bekijken.
     */
    private function customerCanView(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('customer')
            && ((int) $parcel->sender_user_id === $user->id || $this->recipient($user, $parcel));
    }
}
