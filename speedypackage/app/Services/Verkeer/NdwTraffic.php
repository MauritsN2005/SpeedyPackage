<?php

namespace App\Services\Verkeer;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class NdwTraffic
{
    private const Source = 'ndw_actueel';

    public function __construct(private ProvinceMatcher $provinces) {}

    public function refresh(): int
    {
        $response = Http::connectTimeout(4)->timeout(25)->withoutRedirecting()
            ->get('https://opendata.ndw.nu/actueel_beeld.xml.gz')->throw();
        $body = $response->body();
        if (strlen($body) > 8_000_000) {
            throw new RuntimeException('NDW-bestand is groter dan verwacht.');
        }
        $xml = str_starts_with($body, "\x1f\x8b") ? @gzdecode($body, 32_000_000) : $body;
        $document = new DOMDocument;
        if ($xml === false || str_contains($xml, '<!DOCTYPE') ||
            ! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT)) {
            throw new RuntimeException('NDW gaf geen geldig DATEX II-bestand terug.');
        }

        $xpath = new DOMXPath($document);
        $publication = $xpath->query("//*[local-name()='SituationPublication' or (local-name()='payload' and contains(@*[local-name()='type'], 'SituationPublication'))]")->item(0);
        if (! $publication instanceof DOMElement) {
            throw new RuntimeException('De NDW-situatiepublicatie ontbreekt.');
        }
        $publicationTime = $this->date($this->value($xpath, $publication, 'publicationTime'))
            ?? throw new RuntimeException('NDW geeft geen publicatietijd op.');
        $lastPublication = DB::table('traffic_sources')->where('code', self::Source)->value('last_publication_at');
        if ($lastPublication !== null && $publicationTime->lte(CarbonImmutable::parse($lastPublication, 'UTC'))) {
            return 0;
        }

        $seen = [];
        $records = [];
        foreach ($xpath->query("./*[local-name()='situation']/*[local-name()='situationRecord']", $publication) as $record) {
            if (! $record instanceof DOMElement) {
                continue;
            }
            $id = $record->getAttribute('id');
            if ($id === '' || strlen($id) > 255 || isset($seen[$id])) {
                throw new RuntimeException('NDW geeft een ontbrekend of dubbel meldingsnummer op.');
            }
            $seen[$id] = true;
            $places = $this->provinces->match($this->paths($xpath, $record));
            if ($places !== []) {
                $records[$id] = $this->read($xpath, $record, $places, $publicationTime);
            }
        }

        return $this->store($records, array_keys($seen), $publicationTime);
    }

    private function read(DOMXPath $xpath, DOMElement $record, array $places, CarbonImmutable $publicationTime): array
    {
        $type = $record->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'type');
        $management = strtolower($this->value($xpath, $record, 'roadOrCarriagewayOrLaneManagementType') ?? '');
        $kind = match (true) {
            str_contains($type, 'AbnormalTraffic') => 'file',
            str_contains($type, 'MaintenanceWorks'), str_contains($type, 'ConstructionWorks') => 'werkzaamheden',
            str_contains($management, 'closures'), str_contains($management, 'closed') => 'afsluiting',
            default => 'overig',
        };
        $road = $this->value($xpath, $record, 'roadNumber') ?? $this->value($xpath, $record, 'roadName');
        $description = $xpath->evaluate("string((.//*[local-name()='generalPublicComment']//*[local-name()='value'])[1])", $record);
        $delay = $this->value($xpath, $record, 'delayTimeValue');
        $startsAt = $this->date($this->value($xpath, $record, 'overallStartTime'));
        $endsAt = $this->date($this->value($xpath, $record, 'overallEndTime'));

        return [
            'places' => $places,
            'notice' => [
                'kind' => $kind,
                'road' => $road,
                'location_label' => $this->value($xpath, $record, 'locationName') ?? implode(' · ', array_map(fn (string $code) => config('speedypackage.regions.'.$code), $places)),
                'description' => trim($description) !== '' ? Str::limit(trim($description), 1000) : ucfirst($kind),
                'delay_minutes' => is_numeric($delay) && (float) $delay >= 0 ? (int) ceil((float) $delay / 60) : null,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'source_updated_at' => $this->date($this->value($xpath, $record, 'situationRecordVersionTime')) ?? $publicationTime,
                'is_active' => $endsAt === null || $endsAt->gte(now()),
            ],
        ];
    }

    private function paths(DOMXPath $xpath, DOMElement $record): array
    {
        $paths = [];
        foreach ($xpath->query(".//*[local-name()='locationReference']//*[local-name()='pointCoordinates' or local-name()='coordinatesForDisplay']", $record) as $point) {
            if (! $point instanceof DOMElement) {
                continue;
            }
            $lat = $this->value($xpath, $point, 'latitude');
            $lon = $this->value($xpath, $point, 'longitude');
            if (is_numeric($lat) && is_numeric($lon) && abs((float) $lat) <= 90 && abs((float) $lon) <= 180) {
                $paths[] = [[(float) $lon, (float) $lat]];
            }
        }
        foreach ($xpath->query(".//*[local-name()='locationReference']//*[local-name()='posList']", $record) as $line) {
            $numbers = preg_split('/\s+/', trim($line->textContent), flags: PREG_SPLIT_NO_EMPTY);
            if (count($numbers) < 4 || count($numbers) % 2 !== 0 || ! array_all($numbers, fn ($number) => is_numeric($number))) {
                continue;
            }

            $paths[] = array_map(fn (array $pair) => [(float) $pair[1], (float) $pair[0]], array_chunk($numbers, 2));
        }

        return $paths;
    }

    private function store(array $records, array $seen, CarbonImmutable $publicationTime): int
    {
        return DB::transaction(function () use ($records, $seen, $publicationTime): int {
            $source = DB::table('traffic_sources')->where('code', self::Source)->lockForUpdate()->firstOrFail();
            if ($source->last_publication_at !== null && $publicationTime->lte(CarbonImmutable::parse($source->last_publication_at, 'UTC'))) {
                return 0;
            }
            $now = now();
            foreach ($records as $id => $row) {
                $key = ['source_code' => self::Source, 'external_id' => (string) $id];
                DB::table('traffic_notices')->updateOrInsert($key, $row['notice'] + ['last_seen_at' => $now]);
                $notice = DB::table('traffic_notices')->where($key)->value('id');
                DB::table('traffic_notice_regions')->where('notice_id', $notice)->delete();
                DB::table('traffic_notice_regions')->insert(array_map(fn (string $region) => [
                    'notice_id' => $notice, 'region_code' => $region,
                ], $row['places']));
            }

            DB::table('traffic_notices')->where('source_code', self::Source)
                ->whereNotIn('external_id', $seen)->update(['is_active' => false]);
            DB::table('traffic_sources')->where('code', self::Source)
                ->update(['last_success_at' => $now, 'last_publication_at' => $publicationTime]);

            return count($records);
        }, 3);
    }

    private function value(DOMXPath $xpath, DOMElement $element, string $name): ?string
    {
        $text = trim($xpath->evaluate("string((.//*[local-name()='$name'])[1])", $element));

        return $text !== '' ? $text : null;
    }

    private function date(?string $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/D', $value)) {
            throw new RuntimeException('NDW geeft een ongeldige datum op.');
        }

        return CarbonImmutable::parse($value)->utc();
    }
}
