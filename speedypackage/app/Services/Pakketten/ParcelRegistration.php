<?php

namespace App\Services\Pakketten;

use App\Models\Parcel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ParcelRegistration
{
    public function __construct(
        private AddressLookup $addresses,
        private RecipientLinks $links,
        private ParcelNotifications $notifications,
    ) {}

    public function register(User $actor, array $input): Parcel
    {
        $senderAddress = $this->addresses->confirmed($actor, 'sender', $input);
        $recipientAddress = $this->addresses->confirmed($actor, 'recipient', $input);
        $parcel = DB::transaction(function () use ($actor, $input, $senderAddress, $recipientAddress): Parcel {
            $parcel = Parcel::create([
                'tracking_code' => $this->trackingCode(),
                'sender_user_id' => $actor->id,
                'sender_name' => $input['sender_name'],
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
                'recipient_latitude' => $recipientAddress['latitude'],
                'recipient_longitude' => $recipientAddress['longitude'],
            ]);
            $this->links->forNewParcel($parcel);

            return $parcel;
        }, 3);
        $this->notifications->attempt($parcel->id);

        return $parcel;
    }

    private function trackingCode(): string
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

        return implode('', array_map(fn (int $byte): string => $alphabet[$byte & 31], unpack('C*', random_bytes(16))));
    }
}
