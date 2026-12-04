<?php

/*
 * Met deze seeder geef ik de oefenrayons herkenbare koeriersaccounts.
 */

namespace Database\Seeders;

use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoCouriersSeeder extends Seeder
{
    private const Names = [
        'DR' => ['Bram Koster', 'Elise van Dalen'],
        'FL' => ['Sven de Graaf', 'Nina Bos'],
        'FR' => ['Jelle de Vries', 'Femke Dijkstra'],
        'GE' => ['Lars van den Berg', 'Sophie Peters'],
        'GR' => ['Ruben Meijer', 'Lotte Mulder'],
        'LI' => ['Timo Janssen', 'Eva Hendriks'],
        'NB' => ['Niels van Loon', 'Sanne Verhoeven'],
        'NH' => ['Milan de Jong', 'Iris Bakker'],
        'OV' => ['Jasper van der Meer', 'Roos Smit'],
        'UT' => ['Thijs Vermeer', 'Eline de Wit'],
        'ZE' => ['Levi van den Broek', 'Maud de Jonge'],
        'ZH' => ['Sem van Leeuwen', 'Julia Visser'],
    ];

    /**
     * Ik maak twee demoaccounts per rayon. Bestaande oefenaccounts krijgen alleen een andere naam als ze
     * nog de standaardnaam hebben.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (Region::query()->get(['code', 'name']) as $region) {
                $code = Str::lower($region->code);

                foreach (self::Names[$region->code] ?? [] as $index => $name) {
                    $number = $index + 1;
                    $courier = User::query()->firstOrCreate([
                        'email' => "koerier.{$code}.{$number}@example.test",
                    ], [
                        'name' => $name,
                        'password' => Str::random(48),
                        'role' => 'courier',
                        'region_code' => $region->code,
                        'is_active' => true,
                    ]);

                    if ($courier->role === 'courier' && $courier->region_code === $region->code &&
                        $courier->name === "Oefenkoerier {$region->name} {$number}") {
                        $courier->update(['name' => $name]);
                    }
                }
            }
        }, 3);
    }
}
