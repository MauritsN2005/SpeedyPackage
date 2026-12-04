<?php

/*
 * Deze service leest de routepunten uit een ingezonden GPX-bestand.
 */

namespace App\Services\Verkeer;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class RouteTrack
{
    /**
     * Ik houd de punten per trajectdeel bij elkaar en accepteer alleen bruikbare coördinaten.
     *
     * @return list<list<array{float, float}>>
     */
    public function paths(UploadedFile $file): array
    {
        $xml = $file->get();
        $document = new DOMDocument;
        if ($xml === '' || ! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT) ||
            $document->doctype !== null || $document->documentElement?->localName !== 'gpx') {
            $this->invalid('Kies een geldig GPX-bestand.');
        }

        $xpath = new DOMXPath($document);
        $paths = [];
        $pointCount = 0;
        foreach ($xpath->query("/*[local-name()='gpx']/*[local-name()='trk']/*[local-name()='trkseg']") as $segment) {
            $path = [];
            foreach ($xpath->query("./*[local-name()='trkpt']", $segment) as $point) {
                $latitude = $point->getAttribute('lat');
                $longitude = $point->getAttribute('lon');
                if (! is_numeric($latitude) || ! is_numeric($longitude) || abs((float) $latitude) > 90 || abs((float) $longitude) > 180) {
                    $this->invalid('Het GPX-bestand bevat een ongeldig routepunt.');
                }
                if (++$pointCount > 10000) {
                    $this->invalid('Gebruik een GPX-track met maximaal 10.000 routepunten.');
                }
                $path[] = [(float) $longitude, (float) $latitude];
            }
            if (count($path) >= 2) {
                $paths[] = $path;
            }
        }
        if ($paths === []) {
            $this->invalid('Het GPX-bestand moet een track met minstens twee routepunten bevatten.');
        }

        return $paths;
    }

    /**
     * Bij een onbruikbaar traject krijgt het GPX-veld de foutmelding.
     */
    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['track' => $message]);
    }
}
