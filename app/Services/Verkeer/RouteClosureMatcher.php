<?php

/*
 * Met deze service kan ik een afsluiting vergelijken met een route of het verloop van een weg.
 */

namespace App\Services\Verkeer;

class RouteClosureMatcher
{
    public const DistanceMeters = 75;

    private float $longitudeScale;

    /** @var list<array{array{float, float}, array{float, float}}> */
    private array $routeSegments;

    /**
     * Ik maak alvast lijnstukken van de gekozen route zodat die bij meerdere meldingen herbruikbaar
     * zijn.
     *
     * @param  list<list<array{float, float}>>  $paths
     */
    public function __construct(array $paths)
    {
        $this->longitudeScale = 111320 * cos(deg2rad($paths[0][0][1]));
        $this->routeSegments = $this->segments($paths);
    }

    /**
     * Ik vergelijk de lijnstukken op afstand. Voor een wegvergelijking kijkt de service ook of de lijnen
     * ongeveer dezelfde richting hebben.
     *
     * @param  list<list<array{float, float}>>  $paths
     */
    public function matches(array $paths, float $distanceMeters = self::DistanceMeters, bool $alongRoad = false): bool
    {
        foreach ($this->segments($paths) as $closure) {
            foreach ($this->routeSegments as $route) {
                if ($this->boxesOverlap($route, $closure, $distanceMeters)
                    && (! $alongRoad || $this->runsAlong($route, $closure))
                    && $this->isNear($route, $closure, $distanceMeters)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Als twee lijnen ongeveer in dezelfde richting lopen kunnen ze bij dezelfde weg horen.
     */
    private function runsAlong(array $route, array $closure): bool
    {
        $routeX = $route[1][0] - $route[0][0];
        $routeY = $route[1][1] - $route[0][1];
        $closureX = $closure[1][0] - $closure[0][0];
        $closureY = $closure[1][1] - $closure[0][1];
        $lengths = hypot($routeX, $routeY) * hypot($closureX, $closureY);

        return abs($routeX * $closureX + $routeY * $closureY) >= $lengths * cos(deg2rad(45));
    }

    /**
     * Elk paar opeenvolgende punten wordt één lijnstuk om mee te vergelijken.
     */
    private function segments(array $paths): array
    {
        $segments = [];
        foreach ($paths as $path) {
            $last = null;
            $hasLine = false;
            foreach ($path as [$longitude, $latitude]) {
                $point = [$longitude * $this->longitudeScale, $latitude * 110574];
                if ($last !== null && $last !== $point) {
                    $segments[] = [$last, $point];
                    $hasLine = true;
                }
                $last = $point;
            }
            if ($last !== null && ! $hasLine) {
                $segments[] = [$last, $last];
            }
        }

        return $segments;
    }

    /**
     * Met de kaders van de lijnstukken sla ik paren over die te ver uit elkaar liggen.
     */
    private function boxesOverlap(array $a, array $b, float $margin): bool
    {
        return max($a[0][0], $a[1][0]) + $margin >= min($b[0][0], $b[1][0])
            && max($b[0][0], $b[1][0]) + $margin >= min($a[0][0], $a[1][0])
            && max($a[0][1], $a[1][1]) + $margin >= min($b[0][1], $b[1][1])
            && max($b[0][1], $b[1][1]) + $margin >= min($a[0][1], $a[1][1]);
    }

    /**
     * Ik kijk of de lijnen elkaar kruisen of dicht genoeg bij elkaars eindpunten komen.
     */
    private function isNear(array $a, array $b, float $distanceMeters): bool
    {
        if ($this->boxesOverlap($a, $b, 0)
            && $this->cross($a, $b[0]) * $this->cross($a, $b[1]) <= 0
            && $this->cross($b, $a[0]) * $this->cross($b, $a[1]) <= 0) {
            return true;
        }

        return min(
            $this->distanceSquared($a[0], $b),
            $this->distanceSquared($a[1], $b),
            $this->distanceSquared($b[0], $a),
            $this->distanceSquared($b[1], $a),
        ) <= $distanceMeters ** 2;
    }

    /**
     * Het teken van de berekening laat zien aan welke kant van het lijnstuk het punt ligt.
     */
    private function cross(array $segment, array $point): float
    {
        [$start, $end] = $segment;

        return ($end[0] - $start[0]) * ($point[1] - $start[1]) - ($end[1] - $start[1]) * ($point[0] - $start[0]);
    }

    /**
     * Ik bereken de afstand van een punt tot het dichtstbijzijnde punt van het lijnstuk.
     */
    private function distanceSquared(array $point, array $segment): float
    {
        [$start, $end] = $segment;
        $dx = $end[0] - $start[0];
        $dy = $end[1] - $start[1];
        $length = $dx ** 2 + $dy ** 2;
        $fraction = $length > 0
            ? max(0, min(1, (($point[0] - $start[0]) * $dx + ($point[1] - $start[1]) * $dy) / $length))
            : 0;

        return ($point[0] - $start[0] - $fraction * $dx) ** 2 + ($point[1] - $start[1] - $fraction * $dy) ** 2;
    }
}
