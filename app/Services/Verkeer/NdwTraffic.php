<?php

/*
 * Deze service leest NDW-gegevens in en koppelt de meldingen aan de rayons.
 */

namespace App\Services\Verkeer;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use XMLReader;

class NdwTraffic
{
    public const Source = 'ndw_actueel';

    public const PlanningSource = 'ndw_planning';

    public const PlanningDays = 30;

    private const PlanningUrl = 'https://opendata.ndw.nu/planningsfeed_wegwerkzaamheden_en_evenementen.xml.gz';

    /**
     * Voor de rayonkeuze gebruik ik de service die punten met provinciegrenzen vergelijkt.
     */
    public function __construct(private ProvinceMatcher $provinces) {}

    /**
     * Ik controleer eerst het actuele NDW-bestand. Pas bij een nieuwere publicatie werk ik de meldingen
     * in de database bij.
     */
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
            $paths = $this->paths($xpath, $record);
            $places = $this->provinces->match($paths);
            if ($places !== []) {
                $records[$id] = $this->read($xpath, $record, $places, $paths, $publicationTime);
            }
        }

        return $this->store(self::Source, $records, array_keys($seen), $publicationTime);
    }

    /**
     * De planning is veel groter dan de actuele feed. Daarom lees ik de uitgepakte XML stap voor stap
     * vanaf een tijdelijk bestand.
     */
    public function refreshPlanning(): int
    {
        $body = Http::connectTimeout(4)->timeout(120)->withoutRedirecting()->get(self::PlanningUrl)->throw()->body();
        if (strlen($body) > 24_000_000) {
            throw new RuntimeException('De NDW-planningsfeed is groter dan verwacht.');
        }

        $file = tempnam(sys_get_temp_dir(), 'speedy-ndw-');
        if ($file === false) {
            throw new RuntimeException('De NDW-planningsfeed kan niet tijdelijk worden opgeslagen.');
        }

        try {
            if (file_put_contents($file, $body) !== strlen($body)) {
                throw new RuntimeException('De NDW-planningsfeed kon niet volledig worden opgeslagen.');
            }
            unset($body);
            $reader = new XMLReader;
            if (! $reader->open('compress.zlib://'.$file, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('NDW gaf geen leesbare planningsfeed terug.');
            }

            try {
                return $this->readPlanning($reader);
            } finally {
                $reader->close();
            }
        } finally {
            unlink($file);
        }
    }

    /**
     * Ik lees de geplande afsluitingen voor de komende dertig dagen en controleer of de publicatie
     * helemaal is ingelezen.
     */
    private function readPlanning(XMLReader $reader): int
    {
        $now = CarbonImmutable::now();
        $until = $now->addDays(self::PlanningDays);
        $publicationDepth = null;
        $publicationTime = null;
        $publicationComplete = false;
        $records = [];
        $roadRegions = [];

        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::DOC_TYPE) {
                throw new RuntimeException('NDW gaf een ongeldige planningsfeed terug.');
            }
            if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === $publicationDepth) {
                $publicationComplete = true;
                break;
            }
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($publicationDepth === null) {
                if ($reader->localName === 'SituationPublication' ||
                    ($reader->localName === 'payload' && str_contains($reader->getAttributeNs('type', 'http://www.w3.org/2001/XMLSchema-instance') ?? '', 'SituationPublication'))) {
                    $publicationDepth = $reader->depth;
                }

                continue;
            }
            if ($reader->localName === 'publicationTime' && $reader->depth === $publicationDepth + 1) {
                $publicationTime = $this->date(trim($reader->readString()));
                $lastPublication = DB::table('traffic_sources')->where('code', self::PlanningSource)->value('last_publication_at');
                if ($publicationTime && $lastPublication && $publicationTime->lte(CarbonImmutable::parse($lastPublication, 'UTC'))) {
                    return 0;
                }
            }
            if ($reader->localName !== 'situationRecord' || $reader->depth !== $publicationDepth + 2 || $publicationTime === null) {
                continue;
            }

            $document = new DOMDocument;
            $record = $reader->expand($document);
            if (! $record instanceof DOMElement) {
                throw new RuntimeException('NDW gaf een ongeldige geplande melding terug.');
            }
            $xpath = new DOMXPath($document);
            $management = strtolower($this->value($xpath, $record, 'roadOrCarriagewayOrLaneManagementType') ?? '');
            if (! $this->isClosure($management)) {
                continue;
            }
            $startsAt = $this->date($this->value($xpath, $record, 'overallStartTime'));
            if ($startsAt === null || $startsAt->lte($now) || $startsAt->gt($until)) {
                continue;
            }

            $id = $record->getAttribute('id');
            if ($id === '' || strlen($id) > 255 || isset($records[$id])) {
                throw new RuntimeException('NDW geeft een ontbrekend of dubbel gepland meldingsnummer op.');
            }
            $paths = $this->paths($xpath, $record);
            $geometryKey = hash('sha256', json_encode($paths, JSON_THROW_ON_ERROR));
            $places = $roadRegions[$geometryKey] ??= $this->provinces->match($paths);
            if ($places !== []) {
                $records[$id] = $this->read($xpath, $record, $places, $paths, $publicationTime);
            }
        }

        if (! $publicationComplete || $publicationTime === null) {
            throw new RuntimeException('De NDW-planningsfeed is onvolledig.');
        }

        return $this->store(self::PlanningSource, $records, array_keys($records), $publicationTime);
    }

    /**
     * Ik maak van één NDW-record een rij met onder meer de locatie, weg, tijden en omschrijving.
     */
    private function read(DOMXPath $xpath, DOMElement $record, array $places, array $paths, CarbonImmutable $publicationTime): array
    {
        $type = $record->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'type');
        $management = strtolower($this->value($xpath, $record, 'roadOrCarriagewayOrLaneManagementType') ?? '');
        $kind = match (true) {
            $this->isClosure($management) => 'afsluiting',
            str_contains($type, 'AbnormalTraffic') => 'file',
            str_contains($type, 'MaintenanceWorks'), str_contains($type, 'ConstructionWorks') => 'werkzaamheden',
            default => 'overig',
        };
        $road = $this->value($xpath, $record, 'roadNumber') ?? $this->value($xpath, $record, 'roadName');
        $description = trim($xpath->evaluate("string((.//*[local-name()='generalPublicComment']//*[local-name()='value'])[1])", $record));
        $description = $description !== '' ? Str::limit($description, 1000) : match ($management) {
            'roadclosed', 'roadclosure', 'roadclosures' => 'Wegafsluiting',
            'carriagewayclosure', 'carriagewayclosures' => 'Rijbaanafsluiting',
            'laneclosure', 'laneclosures' => 'Rijstrookafsluiting',
            default => ucfirst($kind),
        };
        $delay = $this->value($xpath, $record, 'delayTimeValue');
        $startsAt = $this->date($this->value($xpath, $record, 'overallStartTime'));
        $endsAt = $this->date($this->value($xpath, $record, 'overallEndTime'));

        return [
            'places' => $places,
            'notice' => [
                'kind' => $kind,
                'road' => $road,
                'location_label' => $this->value($xpath, $record, 'locationName') ?? implode(' · ', array_map(fn (string $code) => config('speedypackage.regions.'.$code), $places)),
                'description' => $description,
                'delay_minutes' => is_numeric($delay) && (float) $delay >= 0 ? (int) ceil((float) $delay / 60) : null,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'source_updated_at' => $this->date($this->value($xpath, $record, 'situationRecordVersionTime')) ?? $publicationTime,
                'is_active' => $endsAt === null || $endsAt->gte(now()),
                'location_paths' => json_encode($paths, JSON_THROW_ON_ERROR),
            ],
        ];
    }

    /**
     * Een melding kan losse punten of lijnen bevatten. Ik zet beide om naar punten waar de filters mee
     * kunnen werken.
     */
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

            $path = array_map(fn (array $pair) => [(float) $pair[1], (float) $pair[0]], array_chunk($numbers, 2));
            if (array_all($path, fn (array $point): bool => abs($point[0]) <= 180 && abs($point[1]) <= 90)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * Na een goede import sla ik de meldingen en rayonrelaties samen op. Meldingen die uit de bron
     * verdwenen zijn zet ik op inactief.
     */
    private function store(string $sourceCode, array $records, array $seen, CarbonImmutable $publicationTime): int
    {
        return DB::transaction(function () use ($sourceCode, $records, $seen, $publicationTime): int {
            $source = DB::table('traffic_sources')->where('code', $sourceCode)->lockForUpdate()->firstOrFail();
            if ($source->last_publication_at !== null && $publicationTime->lte(CarbonImmutable::parse($source->last_publication_at, 'UTC'))) {
                return 0;
            }
            $now = now();
            foreach (array_chunk($records, 100, true) as $batch) {
                $notices = [];
                foreach ($batch as $id => $row) {
                    $notices[] = $row['notice'] + ['source_code' => $sourceCode, 'external_id' => (string) $id, 'last_seen_at' => $now];
                }
                $updateFields = array_diff(array_keys($notices[0]), ['source_code', 'external_id']);
                DB::table('traffic_notices')->upsert($notices, ['source_code', 'external_id'], $updateFields);
                $ids = DB::table('traffic_notices')->where('source_code', $sourceCode)
                    ->whereIn('external_id', array_map('strval', array_keys($batch)))->pluck('id', 'external_id');
                DB::table('traffic_notice_regions')->whereIn('notice_id', $ids->values())->delete();
                $regions = [];
                foreach ($batch as $id => $row) {
                    foreach ($row['places'] as $region) {
                        $regions[] = ['notice_id' => $ids[$id], 'region_code' => $region];
                    }
                }
                DB::table('traffic_notice_regions')->insert($regions);
            }

            DB::table('traffic_notices')->where('source_code', $sourceCode)
                ->whereNotIn('external_id', array_map('strval', $seen))->update(['is_active' => false]);
            DB::table('traffic_sources')->where('code', $sourceCode)
                ->update(['last_success_at' => $now, 'last_publication_at' => $publicationTime]);

            return count($records);
        }, 3);
    }

    /**
     * De verkeersmaatregel vertelt of het om een hele of gedeeltelijke afsluiting gaat.
     */
    private function isClosure(string $management): bool
    {
        return str_contains($management, 'closure') || str_contains($management, 'closed');
    }

    /**
     * NDW gebruikt verschillende XML-voorvoegsels. Ik lees met de naam van het veld zodat het
     * voorvoegsel geen probleem is.
     */
    private function value(DOMXPath $xpath, DOMElement $element, string $name): ?string
    {
        $text = trim($xpath->evaluate("string((.//*[local-name()='$name'])[1])", $element));

        return $text !== '' ? $text : null;
    }

    /**
     * Ik zet een opgegeven tijd om naar een datum in UTC voor de opslag.
     */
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
