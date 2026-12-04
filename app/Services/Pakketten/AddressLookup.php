<?php

/*
 * Ik gebruik PDOK om adressen op te zoeken en het gekozen adres bij het formulier te controleren.
 */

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
    /**
     * Het formulier krijgt ieder gevonden adres met een eigen keuzecode om het resultaat te kunnen
     * bevestigen.
     *
     * @return list<array{label: string, token: string}>
     */
    public function search(User $user, string $postcode, string $houseNumber): array
    {
        return array_map(fn (array $candidate): array => [
            'label' => $candidate['label'],
            'token' => Crypt::encryptString(json_encode([
                'user' => $user->id,
                'created_at' => now()->timestamp,
            ] + $candidate['address'], JSON_THROW_ON_ERROR)),
        ], $this->matchingAddresses($postcode, $houseNumber));
    }

    /**
     * Voor Mijn route haal ik de provincie uit het gevonden adres.
     */
    public function regionFromAddress(string $postcode, string $houseNumber): ?string
    {
        $regions = array_unique(array_map(
            fn (array $candidate): string => $candidate['address']['region'],
            $this->matchingAddresses($postcode, $houseNumber),
        ));

        return count($regions) === 1 ? $regions[0] : null;
    }

    /**
     * Ik zoek met postcode en huisnummer en houd de resultaten over die echt bij de invoer passen.
     *
     * @return list<array{label: string, address: array{postcode: string, house_number: string, street: string, city: string, region: string, latitude: float, longitude: float}}>
     */
    private function matchingAddresses(string $postcode, string $houseNumber): array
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
                'address' => $data,
            ];
        }

        return $results;
    }

    /**
     * Bij het opslaan controleer ik of de adreskeuze recent is en bij dezelfde gebruiker, postcode en
     * hetzelfde huisnummer hoort.
     */
    public function confirmed(User $user, string $side, array $input): array
    {
        $data = null;
        try {
            $data = json_decode(Crypt::decryptString($input[$side.'_address']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            // Ook bij een onleesbare adreskeuze vraagt de controle hieronder om het adres opnieuw te zoeken.
        }

        if (! is_array($data) || $data['user'] !== $user->id || now()->timestamp - $data['created_at'] > 1800 ||
            $data['postcode'] !== self::postcode($input[$side.'_postcode']) ||
            self::houseNumber($data['house_number']) !== self::houseNumber($input[$side.'_house_number'])) {
            throw ValidationException::withMessages([$side.'_address' => 'Zoek dit adres opnieuw en bevestig één resultaat.']);
        }

        return $data;
    }

    /**
     * Ik maak alle postcodes vergelijkbaar door ze zonder spaties en in hoofdletters te gebruiken.
     */
    public static function postcode(string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', $value));
    }

    /**
     * Ik maak de schrijfwijze van het huisnummer met toevoeging gelijk voor zoeken en vergelijken.
     */
    public static function houseNumber(string $value): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $value));
    }
}
