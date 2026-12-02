<?php

namespace App\Services\Routeplanning;

use App\Models\Parcel;
use App\Models\User;
use App\Services\Pakketten\AddressLookup;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class RouteXLService
{
    public function __construct(private AddressLookup $addresses) {}

    /** @param Collection<int, Parcel> $parcels
     * @return list<string>
     */
    public function order(User $user, Collection $parcels): array
    {
        $settings = config('speedypackage.routexl');
        $latitude = config('speedypackage.depot_latitude');
        $longitude = config('speedypackage.depot_longitude');
        if (! filled($settings['username']) || ! filled($settings['password']) ||
            ! is_numeric($latitude) || ! is_numeric($longitude) || abs((float) $latitude) > 90 || abs((float) $longitude) > 180) {
            $this->unavailable('Configureer de RouteXL-gegevens en het vertrekpunt om de route te plannen.');
        }
        if ($parcels->isEmpty() || $parcels->count() + 2 > $settings['limit']) {
            $this->unavailable('Kies een bezorglijst met één tot '.max(0, $settings['limit'] - 2).' adressen voor dit RouteXL-account.');
        }

        $depot = ['lat' => (float) $latitude, 'lng' => (float) $longitude];
        $locations = [['address' => 'depot-start'] + $depot];
        $stops = [];
        $details = DB::table('parcel_details')->whereIn('parcel_id', $parcels->modelKeys())->get()->keyBy('parcel_id');
        foreach ($parcels->values() as $index => $parcel) {
            $coordinates = $details->get($parcel->id);
            if ($coordinates === null) {
                $matches = $this->addresses->search($user, $parcel->recipient_postcode, $parcel->recipient_house_number);
                if (count($matches) !== 1) {
                    $this->unavailable('Een bestaand afleveradres kon niet eenduidig in de route worden geplaatst.');
                }
                $match = $this->addresses->confirmed($user, 'recipient', [
                    'recipient_address' => $matches[0]['token'],
                    'recipient_postcode' => $parcel->recipient_postcode,
                    'recipient_house_number' => $parcel->recipient_house_number,
                ]);
                if (mb_strtolower($match['street']) !== mb_strtolower($parcel->recipient_street) ||
                    mb_strtolower($match['city']) !== mb_strtolower($parcel->recipient_city)) {
                    $this->unavailable('Een bestaand afleveradres wijkt af van de adresregistratie.');
                }
                $coordinates = (object) ['recipient_latitude' => $match['latitude'], 'recipient_longitude' => $match['longitude']];
            }

            $tag = 'stop-'.($index + 1);
            $stops[$tag] = $parcel->tracking_code;
            $locations[] = ['address' => $tag, 'lat' => (float) $coordinates->recipient_latitude, 'lng' => (float) $coordinates->recipient_longitude];
        }
        $locations[] = ['address' => 'depot-eind'] + $depot;

        try {
            $result = Http::acceptJson()->asForm()->withBasicAuth($settings['username'], $settings['password'])
                ->connectTimeout(3)->timeout(15)->withoutRedirecting()
                ->post($settings['url'], ['locations' => json_encode($locations, JSON_THROW_ON_ERROR)])
                ->throw()->json();
        } catch (HttpClientException) {
            $this->unavailable('RouteXL is tijdelijk niet beschikbaar. De bestaande bezorglijst blijft beschikbaar.');
        }

        if (($result['feasible'] ?? false) !== true || ! is_array($result['route'] ?? null)) {
            $this->unavailable('RouteXL heeft geen bruikbare route teruggegeven.');
        }

        $route = $result['route'];
        ksort($route, SORT_NUMERIC);
        $order = array_values(array_filter(array_column($route, 'name'), fn (string $name): bool => isset($stops[$name])));
        if (count($order) !== count($stops) || count(array_unique($order)) !== count($stops)) {
            $this->unavailable('RouteXL heeft een onvolledige route teruggegeven.');
        }

        return array_map(fn (string $tag): string => $stops[$tag], $order);
    }

    private function unavailable(string $message): never
    {
        throw ValidationException::withMessages(['route' => $message]);
    }
}
