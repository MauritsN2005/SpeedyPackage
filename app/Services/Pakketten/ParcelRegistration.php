<?php

/*
 * Deze service schrijft een nieuwe zending weg met de bevestigde adressen, de maten en de ontvanger.
 */

namespace App\Services\Pakketten;

use App\Models\Parcel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ParcelRegistration
{
    /**
     * Ik haal de adrescontrole, ontvangerkoppeling en volgmail uit drie aparte services.
     */
    public function __construct(
        private AddressLookup $addresses,
        private RecipientLinks $links,
        private ParcelNotifications $notifications,
    ) {}

    /**
     * Ik sla het pakket en de bijbehorende gegevens samen op. Daarna probeer ik de volgmail te sturen,
     * zodat de aanmelding bij een mailstoring blijft staan.
     */
    public function register(User $actor, array $input): Parcel
    {
        $sender = $actor->registersForCustomer((bool) ($input['namens_klant'] ?? false))
            ? User::query()->where('email', Str::lower($input['sender_email']))->withRole('customer')->where('is_active', true)->first()
            : $actor;
        if ($sender === null) {
            throw ValidationException::withMessages(['sender_email' => 'Vul het e-mailadres van een actief klantaccount in.']);
        }

        $senderAddress = $this->addresses->confirmed($actor, 'sender', $input);
        $recipientAddress = $this->addresses->confirmed($actor, 'recipient', $input);
        $company = $input['sender_company_choice'] ?? null;
        $company = $company === 'anders' ? $input['sender_company_other'] : $company;
        $parcel = DB::transaction(function () use ($actor, $input, $sender, $senderAddress, $recipientAddress, $company): Parcel {
            $parcel = Parcel::create([
                'tracking_code' => $this->trackingCode(),
                'sender_user_id' => $sender->id,
                'sender_name' => $input['sender_name'],
                'sender_company' => $company,
                'sender_street' => $senderAddress['street'],
                'sender_house_number' => $senderAddress['house_number'],
                'sender_postcode' => $senderAddress['postcode'],
                'sender_city' => $senderAddress['city'],
                'recipient_name' => $input['recipient_name'],
                'recipient_email' => Str::lower($input['recipient_email']),
                'recipient_street' => $recipientAddress['street'],
                'recipient_house_number' => $recipientAddress['house_number'],
                'recipient_postcode' => $recipientAddress['postcode'],
                'recipient_city' => $recipientAddress['city'],
                'region_code' => $recipientAddress['region'],
            ]);

            DB::table('parcel_details')->insert([
                'parcel_id' => $parcel->id,
                'registered_by' => $actor->id,
                'weight_grams' => $input['weight_grams'],
                'length_cm' => $input['length_cm'],
                'width_cm' => $input['width_cm'],
                'height_cm' => $input['height_cm'],
                'parcel_type' => $input['parcel_type'],
                'is_letterbox' => $this->isLetterbox($input),
                'requires_signature' => (bool) ($input['requires_signature'] ?? true),
                'recipient_latitude' => $recipientAddress['latitude'],
                'recipient_longitude' => $recipientAddress['longitude'],
            ]);
            $this->links->forNewParcel($parcel);

            return $parcel;
        }, 3);
        $this->notifications->attempt($parcel->id);

        return $parcel;
    }

    /**
     * Ik sorteer de maten eerst. Daarmee telt het ook mee als een pakket gedraaid door de brievenbus
     * past.
     */
    private function isLetterbox(array $input): bool
    {
        $dimensions = [(float) $input['length_cm'], (float) $input['width_cm'], (float) $input['height_cm']];
        sort($dimensions, SORT_NUMERIC);
        $limits = config('speedypackage.letterbox');

        return $input['weight_grams'] <= $limits['weight_grams']
            && array_all($dimensions, fn (float $size, int $axis): bool => $size <= $limits['dimensions_cm'][$axis]);
    }

    /**
     * Ik kies willekeurige tekens uit een vaste set die makkelijk over te nemen is van een etiket.
     */
    private function trackingCode(): string
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

        return implode('', array_map(fn (int $byte): string => $alphabet[$byte & 31], unpack('C*', random_bytes(16))));
    }
}
