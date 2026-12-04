<?php

/*
 * Met de grenzen uit PDOK bepaal ik welke provincies een traject raakt.
 */

namespace App\Services\Verkeer;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ProvinceMatcher
{
    private ?array $provinces = null;

    private ?array $indexedProvinces = null;

    private const ProvinceCodes = [
        'PV20' => 'GR', 'PV21' => 'FR', 'PV22' => 'DR', 'PV23' => 'OV', 'PV24' => 'FL', 'PV25' => 'GE',
        'PV26' => 'UT', 'PV27' => 'NH', 'PV28' => 'ZH', 'PV29' => 'ZE', 'PV30' => 'NB', 'PV31' => 'LI',
    ];

    /**
     * Ik gebruik eerst een rechthoek rond het traject om snel te zien welke provinciegrenzen ik echt
     * moet vergelijken.
     *
     * @return list<string>
     */
    public function match(array $paths): array
    {
        if ($paths === []) {
            return [];
        }

        $provinces = $this->indexedProvinces ??= $this->indexBoundaries();
        $matches = [];
        foreach ($paths as $path) {
            $bounds = $this->bounds($path);
            foreach ($provinces as $code => $polygons) {
                if (isset($matches[$code])) {
                    continue;
                }
                foreach ($polygons as $polygon) {
                    if ($this->overlap($bounds, $polygon['bounds']) && $this->passesThrough($path, $polygon['rings'])) {
                        $matches[$code] = true;
                        break;
                    }
                }
            }
        }

        return array_keys($matches);
    }

    /**
     * Dit geeft de kleinste rechthoek om een rayon. Ik gebruik die om bij PDOK wegvakken in de omgeving
     * op te zoeken.
     *
     * @return array{float, float, float, float}
     */
    public function boundsFor(string $region): array
    {
        $polygons = $this->provinces()[$region] ?? [];
        if ($polygons === []) {
            throw new RuntimeException('PDOK heeft geen provinciegrens voor dit rayon.');
        }

        $bounds = array_column($polygons, 'bounds');

        return [min(array_column($bounds, 0)), min(array_column($bounds, 1)), max(array_column($bounds, 2)), max(array_column($bounds, 3))];
    }

    /**
     * Ik bewaar de provinciegrenzen tijdelijk, zodat ik ze niet voor iedere melding opnieuw hoef op te
     * halen.
     */
    private function provinces(): array
    {
        return $this->provinces ??= Cache::remember('speedypackage:provinciegrenzen', now()->addDays(7), fn () => $this->loadProvinces());
    }

    /**
     * Ik maak een index van de grenslijnen die ik tijdens het vergelijken kan hergebruiken.
     */
    private function indexBoundaries(): array
    {
        $provinces = $this->provinces();
        foreach ($provinces as $code => $polygons) {
            foreach ($polygons as $index => $polygon) {
                $provinces[$code][$index]['rings'] = array_map($this->indexRing(...), $polygon['rings']);
            }
        }

        return $provinces;
    }

    /**
     * Ik groepeer de stukken van de grens per breedtegraad. Daardoor kan ik sneller de relevante stukken
     * vinden.
     */
    private function indexRing(array $points): array
    {
        $edges = [];
        for ($index = 1; $index < count($points); $index++) {
            $start = $points[$index - 1][1];
            $end = $points[$index][1];
            $from = $this->latitudeBand(min($start, $end));
            $to = $this->latitudeBand(max($start, $end));
            for ($band = $from; $band <= $to; $band++) {
                $edges[$band][] = $index;
            }
        }

        return ['points' => $points, 'edges' => $edges];
    }

    /**
     * Ik zet de breedtegraad om naar een vast vakje voor die index.
     */
    private function latitudeBand(float $latitude): int
    {
        return (int) floor($latitude * 100);
    }

    /**
     * Ik laad de provinciekaarten van PDOK en controleer of alle provincies aanwezig zijn.
     */
    private function loadProvinces(): array
    {
        $data = Http::withHeaders(['Accept' => 'application/geo+json'])
            ->connectTimeout(4)->timeout(25)->withoutRedirecting()
            ->get(config('speedypackage.province_url'), ['limit' => 20])->throw()->json('features');
        $provinces = [];
        foreach ($data ?? [] as $feature) {
            $code = self::ProvinceCodes[$feature['properties']['identificatie'] ?? ''] ?? null;
            if ($code === null) {
                continue;
            }

            $geometry = $feature['geometry'];
            $polygons = match ($geometry['type'] ?? '') {
                'Polygon' => [$geometry['coordinates']],
                'MultiPolygon' => $geometry['coordinates'],
                default => [],
            };
            foreach ($polygons as $rings) {
                if ($rings === [] || count($rings[0]) < 4) {
                    throw new RuntimeException('PDOK gaf een ongeldige provinciegrens terug.');
                }
                $provinces[$code][] = ['bounds' => $this->bounds($rings[0]), 'rings' => $rings];
            }
        }

        if (count($provinces) !== count(self::ProvinceCodes)) {
            throw new RuntimeException('PDOK gaf geen volledige set provinciegrenzen terug.');
        }

        return $provinces;
    }

    /**
     * Ik kijk of een punt van het traject binnen de provincie ligt of een segment de grens raakt.
     */
    private function passesThrough(array $path, array $rings): bool
    {
        $holes = array_slice($rings, 1);
        foreach ($path as $point) {
            if ($this->inside($point, $rings[0])) {
                $inHole = array_any($holes, fn (array $hole): bool => $this->inside($point, $hole));
                if (! $inHole) {
                    return true;
                }
            }
        }

        for ($index = 1; $index < count($path); $index++) {
            $segment = [$path[$index - 1], $path[$index]];
            $bounds = $this->bounds($segment);
            $from = $this->latitudeBand($bounds[1]);
            $to = $this->latitudeBand($bounds[3]);
            foreach ($rings as $ring) {
                $tested = [];
                for ($band = $from; $band <= $to; $band++) {
                    foreach ($ring['edges'][$band] ?? [] as $edge) {
                        if (isset($tested[$edge])) {
                            continue;
                        }
                        $tested[$edge] = true;
                        $boundary = [$ring['points'][$edge - 1], $ring['points'][$edge]];
                        if ($this->overlap($bounds, $this->bounds($boundary)) && $this->crosses($segment, $boundary)) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    /**
     * Door kruisingen met een lijn vanaf het punt te tellen bepaal ik of het binnen een grens ligt.
     */
    private function inside(array $point, array $ring): bool
    {
        [$x, $y] = $point;
        $inside = false;
        foreach ($ring['edges'][$this->latitudeBand($y)] ?? [] as $index) {
            $start = $ring['points'][$index - 1];
            $end = $ring['points'][$index];
            [$x1, $y1] = $start;
            [$x2, $y2] = $end;

            if ($x >= min($x1, $x2) && $x <= max($x1, $x2) && $y >= min($y1, $y2) && $y <= max($y1, $y2) &&
                $this->crossProduct($start, $end, $point) === 0.0) {
                return true;
            }
            if (($y1 > $y) !== ($y2 > $y) && $x < ($x2 - $x1) * ($y - $y1) / ($y2 - $y1) + $x1) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /**
     * De laagste en hoogste lengte- en breedtegraden vormen het kader om de punten.
     */
    private function bounds(array $points): array
    {
        $x = array_column($points, 0);
        $y = array_column($points, 1);

        return [min($x), min($y), max($x), max($y)];
    }

    /**
     * Hier kijk ik of twee rechthoeken op de kaart elkaar kunnen raken.
     */
    private function overlap(array $a, array $b): bool
    {
        return $a[0] <= $b[2] && $a[2] >= $b[0] && $a[1] <= $b[3] && $a[3] >= $b[1];
    }

    /**
     * Ik vergelijk aan welke kant de eindpunten liggen om te bepalen of de lijnstukken elkaar raken.
     */
    private function crosses(array $a, array $b): bool
    {
        return $this->crossProduct($a[0], $a[1], $b[0]) * $this->crossProduct($a[0], $a[1], $b[1]) <= 0 &&
            $this->crossProduct($b[0], $b[1], $a[0]) * $this->crossProduct($b[0], $b[1], $a[1]) <= 0;
    }

    /**
     * Met deze berekening bepaal ik aan welke kant van een lijn een punt ligt.
     */
    private function crossProduct(array $a, array $b, array $point): float
    {
        return ($b[0] - $a[0]) * ($point[1] - $a[1]) - ($b[1] - $a[1]) * ($point[0] - $a[0]);
    }
}
