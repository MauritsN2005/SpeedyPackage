<?php

/*
 * Hier selecteer ik bezorgde pakketten voor facturatie en houd ik bij welke export verwerkt is.
 */

namespace App\Services\Facturatie;

use App\Models\BillingClient;
use App\Services\Pakketten\ParcelProcess;
use App\Services\Pakketten\ParcelStep;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BillingExports
{
    /**
     * Bij dezelfde aanvraagsleutel geef ik de bestaande export terug. Zo kan het facturatiesysteem een
     * aanvraag veilig herhalen.
     *
     * @return array{new: bool, export: array}
     */
    public function create(BillingClient $client, string $key): array
    {
        return DB::transaction(function () use ($client, $key): array {
            // Alle exports gebruiken hetzelfde databaseslot. Zo kan er maar één tegelijk pakketten ophalen.
            BillingClient::query()->orderBy('id')->lockForUpdate()->firstOrFail(['id']);
            $this->active($client);
            $stored = DB::table('billing_exports')->where('billing_client_id', $client->id)->where('request_key', $key)->first();
            if ($stored !== null) {
                return ['new' => false, 'export' => $this->read($stored)];
            }

            $id = DB::table('billing_exports')->insertGetId([
                'billing_client_id' => $client->id,
                'request_key' => $key,
                'created_at' => now(),
            ]);
            $parcels = $this->eligibleEvents()->orderBy('parcel_id')->pluck('parcel_id');
            foreach ($parcels->chunk(500) as $batch) {
                DB::table('billing_export_items')->insert($batch->map(fn (int $parcelId): array => [
                    'parcel_id' => $parcelId, 'export_id' => $id, 'delivered_stage' => 5,
                ])->all());
            }

            return ['new' => true, 'export' => $this->read(DB::table('billing_exports')->where('id', $id)->firstOrFail())];
        }, 3);
    }

    /**
     * Ik selecteer afgeleverde pakketten die nog geen export hebben en waarvan de afwijkingen facturatie
     * toelaten.
     */
    public function eligibleEvents(): Builder
    {
        return DB::table('parcel_events')->where('stage', ParcelStep::Delivered->stage())
            ->whereNotExists(DB::table('billing_export_items')
                ->whereColumn('billing_export_items.parcel_id', 'parcel_events.parcel_id')->select('parcel_id'))
            ->whereNotExists(DB::table('parcel_incidents')
                ->whereColumn('parcel_incidents.parcel_id', 'parcel_events.parcel_id')
                ->where('kind', '!=', ParcelProcess::CustomerReturn)
                ->where(fn (Builder $incidents): Builder => $incidents->whereNull('resolved_at')->orWhereIn('kind', ParcelProcess::ReturnKinds))
                ->select('id'));
    }

    /**
     * Ik koppel het factuurnummer aan de pakketten in deze export. Een herhaling met hetzelfde nummer is
     * toegestaan.
     */
    public function acknowledge(BillingClient $client, int $exportId, string $reference): array
    {
        return DB::transaction(function () use ($client, $exportId, $reference): array {
            $this->active($client);
            $export = DB::table('billing_exports')->where('id', $exportId)
                ->where('billing_client_id', $client->id)->first();
            abort_if($export === null, 404);

            $rows = DB::table('billing_export_items as items')->where('items.export_id', $exportId)
                ->leftJoin('billing_confirmations as confirmations', 'confirmations.parcel_id', '=', 'items.parcel_id')
                ->get(['items.parcel_id', 'confirmations.invoice_reference']);

            foreach ($rows as $row) {
                if ($row->invoice_reference !== null && $row->invoice_reference !== $reference) {
                    throw ValidationException::withMessages(['factuurnummer' => 'Deze export heeft al een ander factuurnummer.']);
                }
            }
            foreach ($rows->whereNull('invoice_reference')->chunk(500) as $batch) {
                DB::table('billing_confirmations')->insert($batch->map(fn (object $row): array => [
                    'parcel_id' => $row->parcel_id,
                    'invoice_reference' => $reference,
                    'confirmed_at' => now(),
                ])->all());
            }

            return ['export_id' => $exportId, 'factuurnummer' => $reference, 'gefactureerd' => $rows->count()];
        }, 3);
    }

    /**
     * Ik controleer bij de verwerking opnieuw of de facturatieklant actief is.
     */
    private function active(BillingClient $client): void
    {
        abort_unless(BillingClient::query()->whereKey($client->id)->lockForUpdate()->first()?->is_active, 403);
    }

    /**
     * Hier bouw ik het antwoord voor de API op uit de opgeslagen export en pakketregels.
     */
    private function read(object $export): array
    {
        $parcels = DB::table('billing_export_items as items')
            ->join('parcels as parcels', 'parcels.id', '=', 'items.parcel_id')
            ->join('parcel_events as events', function ($join): void {
                $join->on('events.parcel_id', '=', 'items.parcel_id')->on('events.stage', '=', 'items.delivered_stage');
            })
            ->leftJoin('parcel_details as details', 'details.parcel_id', '=', 'items.parcel_id')
            ->where('items.export_id', $export->id)->orderBy('items.parcel_id')
            ->get([
                'parcels.tracking_code', 'parcels.sender_user_id', 'parcels.region_code',
                'events.created_at as delivered_at', 'details.weight_grams', 'details.parcel_type',
            ]);

        return [
            'export_id' => $export->id,
            'aanvraagsleutel' => $export->request_key,
            'aangemaakt_op' => CarbonImmutable::parse($export->created_at, 'UTC')->toIso8601String(),
            'pakketten' => $parcels->map(fn (object $row) => [
                'tracking_code' => $row->tracking_code,
                'afzender_id' => $row->sender_user_id,
                'rayon' => $row->region_code,
                'afgeleverd_op' => CarbonImmutable::parse($row->delivered_at, 'UTC')->toIso8601String(),
                'gewicht_gram' => $row->weight_grams,
                'pakketsoort' => $row->parcel_type,
                'facturatiestatus' => 'geexporteerd',
            ])->all(),
        ];
    }
}
