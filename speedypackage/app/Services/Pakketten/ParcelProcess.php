<?php

namespace App\Services\Pakketten;

use App\Models\Parcel;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ParcelProcess
{
    public const IncidentLabels = [
        'schade' => 'Schade gemeld',
        'niet_bezorgbaar' => 'Niet bezorgbaar',
        'retour_depot' => 'Ontvanger afwezig · retour naar depot',
        'verkeerde_scan' => 'Scan ter controle gemeld',
    ];

    private const ReturnKinds = ['niet_bezorgbaar', 'retour_depot'];

    /**
     * @return array{step: ParcelStep, details: ?object, issue: ?object, proof: ?object, label: string}
     */
    public function state(Parcel $parcel): array
    {
        $stage = (int) $parcel->lastEvent->stage;
        $checkpoint = (int) DB::table('parcel_checkpoints')->where('parcel_id', $parcel->id)->max('step');
        $step = ParcelStep::from(max(ParcelStep::fromStage($stage)->value, $checkpoint));
        $details = DB::table('parcel_details')->where('parcel_id', $parcel->id)->first();
        $issue = DB::table('parcel_incidents')->where('parcel_id', $parcel->id)
            ->where(fn ($query) => $query->whereNull('resolved_at')->orWhereIn('kind', self::ReturnKinds))
            ->latest('id')->first();
        $proof = $step === ParcelStep::Delivered
            ? DB::table('parcel_delivery_proofs')->where('parcel_id', $parcel->id)->first()
            : null;

        return [
            'step' => $step,
            'details' => $details,
            'issue' => $issue,
            'proof' => $proof,
            'label' => match (true) {
                $issue !== null && in_array($issue->kind, self::ReturnKinds, true) => $issue->resolved_at ? 'Retour ontvangen in het depot' : 'Retour naar het distributiecentrum',
                $issue !== null => self::IncidentLabels[$issue->kind],
                $proof?->outcome === 'buren' => 'Afgeleverd bij de buren',
                default => $step->label(),
            },
        ];
    }

    public function timeline(Parcel $parcel): Collection
    {
        $items = $parcel->events()->get()->map(fn ($event): array => [
            'at' => $event->created_at,
            'order' => ParcelStep::fromStage($event->stage)->value,
            'label' => ParcelStep::fromStage($event->stage)->label(),
            'location' => $event->location_label,
        ]);

        foreach (DB::table('parcel_checkpoints')->where('parcel_id', $parcel->id)->get() as $checkpoint) {
            $items->push([
                'at' => Carbon::parse($checkpoint->created_at),
                'order' => $checkpoint->step,
                'label' => ParcelStep::from((int) $checkpoint->step)->label(),
                'location' => $checkpoint->location_label,
            ]);
        }

        foreach (DB::table('parcel_incidents')->where('parcel_id', $parcel->id)->orderBy('id')->get() as $issue) {
            $items->push([
                'at' => Carbon::parse($issue->created_at),
                'order' => 12,
                'label' => self::IncidentLabels[$issue->kind],
                'location' => null,
            ]);
            if ($issue->resolved_at !== null) {
                $items->push([
                    'at' => Carbon::parse($issue->resolved_at),
                    'order' => 13,
                    'label' => in_array($issue->kind, self::ReturnKinds, true) ? 'Retour ontvangen in het depot' : 'Afwijking afgehandeld',
                    'location' => null,
                ]);
            }
        }

        return $items->sortBy([['at', 'desc'], ['order', 'desc']])->values();
    }
}
