<?php

/*
 * Dit filter koppelt NDW-afsluitingen aan de wegen die een koerier heeft ingetypt.
 */

namespace App\Services\Verkeer;

use App\Models\TrafficNotice;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RoadClosureFilter
{
    private const MaxRoads = 20;

    private const RoadDistanceMeters = 20;

    /**
     * Ik gebruik de provinciegrenzen om gerichter wegvakken van PDOK op te zoeken.
     */
    public function __construct(private ProvinceMatcher $provinces) {}

    /**
     * Ik splits de wegenlijst op en gebruik elke herkenbare naam of nummer maar één keer.
     *
     * @return list<string>
     */
    public function parse(?string $input): array
    {
        $roads = [];
        foreach (preg_split('/[\r\n,;]+/u', $input ?? '', flags: PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
            $road = Str::squish($entry);
            $key = $this->key($road);
            if ($key === '') {
                continue;
            }
            if (mb_strlen($road) > 80) {
                throw ValidationException::withMessages(['wegen' => 'Gebruik maximaal 80 tekens per wegnaam.']);
            }
            $roads[$key] ??= $road;
        }

        if (count($roads) > self::MaxRoads) {
            throw ValidationException::withMessages(['wegen' => 'Voer maximaal '.self::MaxRoads.' wegen in.']);
        }
        if ($roads === [] && filled($input)) {
            throw ValidationException::withMessages(['wegen' => 'Vul een wegnaam of wegnummer in.']);
        }

        return array_values($roads);
    }

    /**
     * Als NDW geen wegnaam geeft kijk ik ook naar de omschrijving, de locatie en wegvakken uit PDOK.
     *
     * @param  Collection<int, TrafficNotice>  $notices
     * @param  list<string>  $roads
     * @return array{notices: Collection<int, TrafficNotice>, roads: array<int, list<string>>, lookupFailed: bool}
     */
    public function filter(Collection $notices, string $region, array $roads): array
    {
        $matchers = [];
        $lookupFailed = false;
        if ($notices->contains(fn (TrafficNotice $notice): bool => blank($notice->road) && ! empty($notice->location_paths))) {
            try {
                foreach ($this->roadPaths($region, $roads) as $key => $paths) {
                    $matchers[$key] = new RouteClosureMatcher($paths);
                }
            } catch (HttpClientException|RuntimeException) {
                $lookupFailed = true;
            }
        }

        $matches = collect();
        $roadsByNotice = [];
        foreach ($notices as $notice) {
            $hasRoad = filled($notice->road);
            $fields = $hasRoad ? [$notice->road] : [$notice->location_label, $notice->description];
            $words = array_map(fn (string $text): string => ' '.$this->key($text).' ', $fields);
            $matchingRoads = [];
            foreach ($roads as $road) {
                $key = $this->key($road);
                if (array_any($words, fn (string $text): bool => str_contains($text, ' '.$key.' ')) ||
                    (! $hasRoad && isset($matchers[$key]) && $matchers[$key]->matches($notice->location_paths ?? [], self::RoadDistanceMeters, alongRoad: true))) {
                    $matchingRoads[] = $road;
                }
            }
            if ($matchingRoads !== []) {
                $matches->push($notice);
                $roadsByNotice[$notice->id] = $matchingRoads;
            }
        }

        return ['notices' => $matches, 'roads' => $roadsByNotice, 'lookupFailed' => $lookupFailed];
    }

    /**
     * Ik haal de wegvakken voor de gevraagde namen en nummers binnen het rayon op. Het resultaat blijft
     * een dag in de cache.
     *
     * @param  list<string>  $roads
     */
    private function roadPaths(string $region, array $roads): array
    {
        $keys = array_map($this->key(...), $roads);
        $filters = [];
        $numbers = [];
        foreach ($roads as $index => $road) {
            if (preg_match('/^([an])(\d{1,4})$/D', $keys[$index], $number)) {
                $padded = str_pad($number[2], 3, '0', STR_PAD_LEFT);
                $numbers[] = strtoupper($keys[$index]);
                $numbers[] = strtoupper($number[1]).$padded;
                $numbers[] = $padded;
            } else {
                $filters[] = "CASEI(stt_naam) = CASEI('".str_replace("'", "''", $road)."')";
            }
        }
        if ($numbers !== []) {
            $filters[] = "wegnummer IN ('".implode("','", array_unique($numbers))."')";
        }
        sort($filters);
        $filter = implode(' OR ', $filters);

        return Cache::remember('speedypackage:wegvakken:'.$region.':'.hash('sha256', $filter), now()->addDay(), function () use ($region, $filter, $keys): array {
            return $this->fetchSections([
                'bbox' => implode(',', $this->provinces->boundsFor($region)),
                'filter-lang' => 'cql2-text',
                'filter' => $filter,
                'limit' => 1000,
            ], $keys);
        });
    }

    /**
     * Ik lees de vervolgpagina's van PDOK en bewaar de punten bij de juiste weg.
     *
     * @param  array{bbox: string, filter-lang: string, filter: string, limit: int, cursor?: string}  $query
     */
    private function fetchSections(array $query, array $keys): array
    {
        $sections = [];
        for ($page = 0; $page < 6; $page++) {
            $data = Http::accept('application/geo+json')->connectTimeout(3)->timeout(10)->withoutRedirecting()
                ->get(config('speedypackage.road_sections_url'), $query)->throw()->json();
            if (! is_array($data['features'] ?? null) || ! is_array($data['links'] ?? null)) {
                throw new RuntimeException('PDOK gaf geen geldige wegvakken terug.');
            }

            foreach ($data['features'] as $feature) {
                $properties = $feature['properties'] ?? [];
                $names = [$properties['stt_naam'] ?? '', $properties['wegnr_hmp'] ?? '', $properties['wegnummer'] ?? '',
                    ($properties['routeltr'] ?? '').($properties['routenr'] ?? '')];
                $matches = array_intersect($keys, array_map($this->key(...), $names));
                $geometry = $feature['geometry'] ?? [];
                $paths = match ($geometry['type'] ?? null) {
                    'LineString' => [$geometry['coordinates'] ?? []],
                    'MultiLineString' => $geometry['coordinates'] ?? [],
                    default => [],
                };
                if (! is_array($paths)) {
                    throw new RuntimeException('PDOK gaf ongeldige wegvakcoördinaten terug.');
                }
                foreach ($matches as $key) {
                    foreach ($paths as $path) {
                        if ($this->validPath($path)) {
                            $sections[$key][] = $path;
                        }
                    }
                }
            }

            $next = collect($data['links'])->firstWhere('rel', 'next');
            if ($next === null) {
                return $sections;
            }
            parse_str(parse_url($next['href'] ?? '', PHP_URL_QUERY) ?? '', $nextQuery);
            $cursor = $nextQuery['cursor'] ?? null;
            if (! is_string($cursor) || $cursor === '' || $cursor === ($query['cursor'] ?? null)) {
                throw new RuntimeException('PDOK gaf een ongeldige vervolgpagina terug.');
            }
            $query['cursor'] = $cursor;
        }

        throw new RuntimeException('PDOK gaf te veel wegvakken terug voor dit traject.');
    }

    /**
     * Een wegvak heeft minimaal twee geldige punten nodig voordat ik het op de kaart vergelijk.
     */
    private function validPath(mixed $path): bool
    {
        return is_array($path) && count($path) >= 2 && array_all($path, fn (mixed $point): bool => is_array($point)
            && isset($point[0], $point[1]) && is_numeric($point[0]) && is_numeric($point[1])
            && abs((float) $point[0]) <= 180 && abs((float) $point[1]) <= 90);
    }

    /**
     * Ik schrijf namen en wegnummers eerst op dezelfde manier. Zo kan bijvoorbeeld A 020 met A20 worden
     * vergeleken.
     */
    private function key(string $text): string
    {
        $words = preg_replace('/[^\p{L}\p{N}]+/u', ' ', Str::lower($text));

        return trim(preg_replace('/\b([an])\s*0*(\d{1,4})\b/', '$1$2', $words));
    }
}
