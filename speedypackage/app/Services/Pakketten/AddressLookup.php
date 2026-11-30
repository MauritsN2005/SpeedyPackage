<?php

namespace App\Services\Pakketten;

use App\Models\Region;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use JsonException;

class AddressLookup
{
    /** @return list<array{label: string, token: string}> */
    public function search(User $user, string $postcode, string $houseNumber): array
    {
        $postcode = self::postcode($postcode);
        $normalizedNumber = self::houseNumber($houseNumber);
        preg_match('/^\d+/', $normalizedNumber, $numberParts);

        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(6)->get(config('speedypackage.pdok_url'), [
                'q' => "$postcode $normalizedNumber",
                'fq' => "type:adres AND postcode:$postcode AND huisnummer:".$numberParts[0],
                'rows' => 50,
                'fl' => 'id,postcode,huisnummer,huisletter,huisnummertoevoeging,huis_nlt,straatnaam,woonplaatsnaam,provincieafkorting,centroide_ll,weergavenaam',
            ])->throw();
        } catch (HttpClientException) {
            throw ValidationException::withMessages(['postcode' => 'Adrescontrole is tijdelijk onbereikbaar. Probeer het later opnieuw.']);
        }

        $results = [];
        $regions = Region::pluck('code')->all();
        foreach ($response->json('response.docs') ?? [] as $address) {
            $fullNumber = (string) ($address['huis_nlt'] ?? (($address['huisnummer'] ?? '').($address['huisletter'] ?? '').($address['huisnummertoevoeging'] ?? '')));
            if (($address['postcode'] ?? null) !== $postcode || self::houseNumber($fullNumber) !== $normalizedNumber ||
                ! in_array($address['provincieafkorting'] ?? null, $regions, true) ||
                empty($address['straatnaam']) || empty($address['woonplaatsnaam']) ||
                ! preg_match('/^POINT\(([-\d.]+) ([-\d.]+)\)$/i', $address['centroide_ll'] ?? '', $coordinates)) {
                continue;
            }

            $data = [
                'user' => $user->id,
                'created_at' => now()->timestamp,
                'postcode' => $postcode,
                'house_number' => $fullNumber,
                'street' => $address['straatnaam'],
                'city' => $address['woonplaatsnaam'],
                'region' => $address['provincieafkorting'],
                'latitude' => (float) $coordinates[2],
                'longitude' => (float) $coordinates[1],
            ];
            $results[] = [
                'label' => $address['weergavenaam'] ?? $data['street'].' '.$fullNumber.', '.$postcode.' '.$data['city'],
                'token' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)),
            ];
        }

        return $results;
    }

    public function confirmed(User $user, string $side, array $input): array
    {
        $data = null;
        try {
            $data = json_decode(Crypt::decryptString($input[$side.'_address']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            // Geef bij een ongeldig keuzetoken dezelfde melding als bij een verlopen keuze.
        }

        if (! is_array($data) || $data['user'] !== $user->id || now()->timestamp - $data['created_at'] > 1800 ||
            $data['postcode'] !== self::postcode($input[$side.'_postcode']) ||
            self::houseNumber($data['house_number']) !== self::houseNumber($input[$side.'_house_number'])) {
            throw ValidationException::withMessages([$side.'_address' => 'Zoek dit adres opnieuw en bevestig één resultaat.']);
        }

        return $data;
    }

    public static function postcode(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', $value));
    }

    public static function houseNumber(string $value): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $value));
    }
}
