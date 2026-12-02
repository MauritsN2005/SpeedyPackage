<?php

namespace App\Services\Verkeer;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ProvinceMatcher
{
    private ?array $provinces = null;

    private const ProvinceCodes = [
        'PV20' => 'GR', 'PV21' => 'FR', 'PV22' => 'DR', 'PV23' => 'OV', 'PV24' => 'FL', 'PV25' => 'GE',
        'PV26' => 'UT', 'PV27' => 'NH', 'PV28' => 'ZH', 'PV29' => 'ZE', 'PV30' => 'NB', 'PV31' => 'LI',
    ];

    /** @return list<string> */
    public function match(array $paths): array
    {
        if ($paths === []) {
            return [];
        }

        $provinces = $this->provinces ??= Cache::remember('speedypackage:provinciegrenzen', now()->addDays(7), fn () => $this->loadProvinces());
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

    private function passesThrough(array $path, array $rings): bool
    {
        foreach ($path as $point) {
            if ($this->inside($point, $rings[0])) {
                $inHole = array_any(array_slice($rings, 1), fn (array $hole): bool => $this->inside($point, $hole));
                if (! $inHole) {
                    return true;
                }
            }
        }

        for ($index = 1; $index < count($path); $index++) {
            $segment = [$path[$index - 1], $path[$index]];
            $bounds = $this->bounds($segment);
            foreach ($rings as $ring) {
                for ($edge = 1; $edge < count($ring); $edge++) {
                    $boundary = [$ring[$edge - 1], $ring[$edge]];
                    if ($this->overlap($bounds, $this->bounds($boundary)) && $this->crosses($segment, $boundary)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function inside(array $point, array $ring): bool
    {
        [$x, $y] = $point;
        $inside = false;
        for ($index = 1; $index < count($ring); $index++) {
            [$x1, $y1] = $ring[$index - 1];
            [$x2, $y2] = $ring[$index];

            if ($this->crossProduct([$x1, $y1], [$x2, $y2], $point) === 0.0 &&
                $x >= min($x1, $x2) && $x <= max($x1, $x2) && $y >= min($y1, $y2) && $y <= max($y1, $y2)) {
                return true;
            }
            if (($y1 > $y) !== ($y2 > $y) && $x < ($x2 - $x1) * ($y - $y1) / ($y2 - $y1) + $x1) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    private function bounds(array $points): array
    {
        $x = array_column($points, 0);
        $y = array_column($points, 1);

        return [min($x), min($y), max($x), max($y)];
    }

    private function overlap(array $a, array $b): bool
    {
        return $a[0] <= $b[2] && $a[2] >= $b[0] && $a[1] <= $b[3] && $a[3] >= $b[1];
    }

    private function crosses(array $a, array $b): bool
    {
        return $this->crossProduct($a[0], $a[1], $b[0]) * $this->crossProduct($a[0], $a[1], $b[1]) <= 0 &&
            $this->crossProduct($b[0], $b[1], $a[0]) * $this->crossProduct($b[0], $b[1], $a[1]) <= 0;
    }

    private function crossProduct(array $a, array $b, array $point): float
    {
        return ($b[0] - $a[0]) * ($point[1] - $a[1]) - ($b[1] - $a[1]) * ($point[0] - $a[0]);
    }
}
