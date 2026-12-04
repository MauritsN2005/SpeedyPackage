<?php

/*
 * Hier staan de volgorde, rechten en uitzonderingen van het pakketproces bij elkaar.
 */

namespace App\Services\Pakketten;

use App\Models\Parcel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ParcelProcess
{
    public const CustomerReturn = 'retour_aangemeld';

    public const IncidentLabels = [
        'niet_thuis' => 'Ontvanger niet thuis',
        'naar_verzamelpunt' => 'Naar verzamelpunt',
        'schade' => 'Pakket beschadigd',
        'niet_bezorgbaar' => 'Pakket niet leverbaar',
        'retour_depot' => 'Retour naar distributiecentrum',
        'verkeerde_scan' => 'Scan ter controle gemeld',
        self::CustomerReturn => 'Retour aangemeld',
    ];

    public const ReturnKinds = ['niet_bezorgbaar', 'retour_depot'];

    public const ReturnHandlingKinds = [...self::ReturnKinds, self::CustomerReturn];

    private const ReturnedLabel = 'Retour ontvangen in het depot';

    private const DeliveryLabels = [
        'buren' => 'Afgeleverd bij buren',
        'andere_locatie' => 'Afgeleverd op andere locatie',
    ];

    /**
     * Voor een verplichte scan gebruik ik dezelfde controle als bij het openen van een pakket.
     */
    public function __construct(private ParcelScan $scanner) {}

    /**
     * Oude pakketten hebben soms alleen hoofdstatussen. Ik neem de verste stap uit de hoofdstatussen en
     * de extra stappen.
     *
     * @return array{step: ParcelStep, next: ?ParcelStep, details: ?object, issue: ?object, proof: ?object, label: string}
     */
    public function state(Parcel $parcel): array
    {
        $stage = (int) $parcel->lastEvent->stage;
        $checkpoint = (int) DB::table('parcel_checkpoints')->where('parcel_id', $parcel->id)->max('step');
        $step = ParcelStep::from(max(ParcelStep::fromStage($stage)->value, $checkpoint));
        $details = DB::table('parcel_details')->where('parcel_id', $parcel->id)->first();
        $issue = $this->visibleIncidents()->where('parcel_id', $parcel->id)->latest('id')->first();
        $proof = $step === ParcelStep::Delivered
            ? DB::table('parcel_delivery_proofs')->where('parcel_id', $parcel->id)->first()
            : null;

        return [
            'step' => $step,
            'next' => $issue === null || $issue->kind === 'niet_thuis' ? $step->next($details !== null) : null,
            'details' => $details,
            'issue' => $issue,
            'proof' => $proof,
            'label' => match (true) {
                $issue?->resolved_at !== null && in_array($issue->kind, self::ReturnHandlingKinds, true) => self::ReturnedLabel,
                $issue !== null => self::IncidentLabels[$issue->kind],
                $step === ParcelStep::Delivered => $this->deliveryLabel($proof?->outcome),
                default => $step->label(),
            },
        ];
    }

    /**
     * Ik maak één lijst met statussen voor de filters van Mijn zendingen en Distributie.
     *
     * @return array<string, string>
     */
    public function statusOptions(): array
    {
        $options = [];
        foreach (ParcelStep::cases() as $step) {
            if ($step !== ParcelStep::ReadyForBilling) {
                $options['stap-'.$step->value] = $step->label();
            }
        }

        return $options + self::DeliveryLabels + self::IncidentLabels + ['retour_ontvangen' => self::ReturnedLabel];
    }

    /**
     * Ik filter op de status die nu op het scherm staat, ook bij een afwijking of levering bij de buren.
     */
    public function filterStatus(Builder $parcels, string $status): void
    {
        $incidents = $this->visibleIncidents()->whereColumn('parcel_id', 'parcels.id');
        if (isset(self::IncidentLabels[$status]) || $status === 'retour_ontvangen') {
            $current = $incidents->latest('id')->limit(1)
                ->selectRaw('CASE WHEN resolved_at IS NOT NULL THEN ? ELSE kind END', ['retour_ontvangen']);
            $parcels->where($current, '=', $status);

            return;
        }

        $deliveryOutcome = isset(self::DeliveryLabels[$status]);
        $step = $deliveryOutcome ? ParcelStep::Delivered : ParcelStep::from((int) Str::after($status, 'stap-'));
        $parcels->whereNotExists($incidents);
        $this->filterStep($parcels, $step);

        if ($step === ParcelStep::Delivered) {
            $proof = DB::table('parcel_delivery_proofs')->whereColumn('parcel_id', 'parcels.id');
            if ($deliveryOutcome) {
                $parcels->whereExists($proof->where('outcome', $status));
            } else {
                $parcels->whereNotExists($proof->whereIn('outcome', array_keys(self::DeliveryLabels)));
            }
        }
    }

    /**
     * Een pakket telt alleen mee voor deze stap zolang er geen latere hoofdstap of tussenstap is
     * opgeslagen.
     */
    private function filterStep(Builder $parcels, ParcelStep $step): void
    {
        $laterStages = [];
        foreach (ParcelStep::cases() as $laterStep) {
            if ($laterStep->value > $step->value && $laterStep->stage() !== null) {
                $laterStages[] = $laterStep->stage();
            }
        }

        $checkpoints = DB::table('parcel_checkpoints')->whereColumn('parcel_id', 'parcels.id');
        $stage = $step->stage();
        $parcels->whereDoesntHave('events', fn (Builder $events) => $events->whereIn('stage', $laterStages))
            ->whereNotExists((clone $checkpoints)->where('step', '>', $step->value))
            ->where(function (Builder $parcels) use ($step, $checkpoints, $stage): void {
                $parcels->whereExists($checkpoints->where('step', $step->value));
                if ($stage !== null) {
                    $parcels->orWhereHas('events', fn (Builder $events) => $events->where('stage', $stage));
                }
            });
    }

    /**
     * Ik toon openstaande afwijkingen. Een retour blijft ook na de afhandeling op de tijdlijn zichtbaar.
     */
    private function visibleIncidents(): QueryBuilder
    {
        return DB::table('parcel_incidents')
            ->where(fn (QueryBuilder $query) => $query->whereNull('resolved_at')->orWhereIn('kind', self::ReturnHandlingKinds));
    }

    /**
     * De rol en de toegewezen koerier bepalen wie deze stap mag bevestigen.
     */
    public function mayAdvance(User $user, Parcel $parcel, ?ParcelStep $step): bool
    {
        if ($step === null || in_array($step, [ParcelStep::Registered, ParcelStep::ReadyForBilling], true)) {
            return false;
        }

        if (in_array($step, [ParcelStep::OnTheWayToRecipient, ParcelStep::Delivered], true)) {
            return $this->isAssignedCourier($user, $parcel);
        }

        return $user->hasRole('depot') || $this->mayAdvanceAsSender($user, $parcel, $step);
    }

    /**
     * Distributie en koeriers gebruiken een scan of code als bewijs. Voor inpakken door de klant is dat
     * niet nodig.
     */
    public function requiresScan(User $user, Parcel $parcel, ?ParcelStep $step): bool
    {
        return $user->hasRole('depot', 'courier') && ! $this->mayAdvanceAsSender($user, $parcel, $step);
    }

    /**
     * De klant die het pakket zelf heeft aangemeld kan de eerste twee voorbereidende stappen doorgeven.
     */
    private function mayAdvanceAsSender(User $user, Parcel $parcel, ?ParcelStep $step): bool
    {
        return in_array($step, [ParcelStep::Packing, ParcelStep::ReadyForPickup], true)
            && (int) $parcel->sender_user_id === $user->id && $user->hasRole('customer');
    }

    /**
     * Ik vergelijk de ingelogde koerier met de koerier die bij de laatste overdracht is vastgelegd.
     */
    private function isAssignedCourier(User $user, Parcel $parcel): bool
    {
        return $user->hasRole('courier') && (int) $parcel->handoff?->courier_id === $user->id;
    }

    /**
     * De huidige stap en rol bepalen uit welke redenen de medewerker kan kiezen.
     *
     * @param  array{step: ParcelStep, issue: ?object}  $state
     */
    public function incidentOptions(User $user, Parcel $parcel, array $state): array
    {
        $issue = $state['issue'];
        if (! $user->hasRole('depot', 'courier') || $issue?->resolved_at !== null) {
            return [];
        }

        if ($state['step'] === ParcelStep::Delivered) {
            return $issue === null && $user->hasRole('depot')
                ? ['verkeerde_scan' => self::IncidentLabels['verkeerde_scan']]
                : [];
        }

        $kinds = match ($issue?->kind) {
            null => array_diff(array_keys(self::IncidentLabels), [self::CustomerReturn]),
            'niet_thuis' => ['naar_verzamelpunt', 'niet_bezorgbaar', 'retour_depot'],
            'naar_verzamelpunt', 'niet_bezorgbaar' => ['retour_depot'],
            default => [],
        };
        if ($state['step'] !== ParcelStep::OnTheWayToRecipient || ! $this->isAssignedCourier($user, $parcel)) {
            $kinds = array_diff($kinds, ['niet_thuis', 'naar_verzamelpunt']);
        }

        return array_intersect_key(self::IncidentLabels, array_flip($kinds));
    }

    /**
     * Ik controleer de stap opnieuw vlak voor het opslaan. Een dubbele bevestiging levert zo maar één
     * gebeurtenis op.
     */
    public function confirm(User $actor, Parcel $parcel, ParcelStep $step, array $input): bool
    {
        return DB::transaction(function () use ($actor, $parcel, $step, $input): bool {
            $parcel = $parcel->reloadForProcessing();
            $actor = $this->activeActor($actor);
            abort_unless($this->mayAdvance($actor, $parcel, $step), 403);
            $method = $this->requiresScan($actor, $parcel, $step) ? $this->scanner->evidence($parcel, $input['scan'] ?? null) : 'web';
            $state = $this->state($parcel);

            if ($state['step']->value >= $step->value) {
                return false;
            }

            if ($state['next'] !== $step) {
                $this->fail('stap', $state['issue'] === null
                    ? 'Deze stap is nog niet aan de beurt. Open het pakket opnieuw voor de actuele stap.'
                    : 'Handel eerst de openstaande afwijking af.');
            }

            $courierId = in_array($step, [ParcelStep::PickedUp, ParcelStep::OutForDelivery], true)
                ? $this->courier($parcel, (int) ($input['courier_id'] ?? 0))->id
                : null;
            if ($step === ParcelStep::Sorted && strtoupper($input['sorting_bin'] ?? '') !== $parcel->region->sorting_bin) {
                $this->fail('sorting_bin', 'Bevestig het vak '.$parcel->region->sorting_bin.' voor dit rayon.');
            }
            if ($step === ParcelStep::Delivered && ($state['details']->requires_signature ?? false) && blank($input['signature'] ?? null)) {
                $this->fail('signature', 'Leg de handtekening vast voordat je dit pakket als afgeleverd bevestigt.');
            }

            $event = [
                'actor_id' => $actor->id,
                'method' => $method,
                'location_label' => $this->location($parcel, $step),
                'courier_id' => $courierId,
                'created_at' => now(),
            ];
            if ($step->stage() === null) {
                DB::table('parcel_checkpoints')->insert($event + ['parcel_id' => $parcel->id, 'step' => $step->value]);
            } else {
                $parcel->events()->create($event + ['stage' => $step->stage()]);
            }

            if ($step === ParcelStep::Delivered) {
                DB::table('parcel_delivery_proofs')->insert([
                    'parcel_id' => $parcel->id,
                    'outcome' => $input['outcome'],
                    'neighbour_house_number' => $input['outcome'] === 'buren' ? $input['neighbour_house_number'] : null,
                    'delivery_location' => $input['delivery_location'] ?? null,
                    'signature' => $input['signature'] ?? null,
                ]);
                if ($state['issue']?->kind === 'niet_thuis') {
                    $this->closeIncident($state['issue']->id, 'Aflevering bevestigd.');
                }
            }

            return true;
        }, 3);
    }

    /**
     * Ik leg een afwijking apart vast, zodat het oorspronkelijke verloop van de zending in de tijdlijn
     * blijft staan.
     */
    public function report(User $actor, Parcel $parcel, array $input): void
    {
        DB::transaction(function () use ($actor, $parcel, $input): void {
            $parcel = $parcel->reloadForProcessing();
            $actor = $this->activeActor($actor);
            abort_unless($actor->hasRole('depot', 'courier'), 403);
            Gate::forUser($actor)->authorize('view', $parcel);
            $this->scanner->evidence($parcel, $input['scan']);
            $state = $this->state($parcel);
            if (! array_key_exists($input['kind'], $this->incidentOptions($actor, $parcel, $state))) {
                $this->fail('kind', 'Bij dit pakket kan nu geen nieuwe afwijking worden geregistreerd.');
            }

            if ($state['issue'] !== null) {
                $this->closeIncident($state['issue']->id, 'Vervolg vastgelegd als '.self::IncidentLabels[$input['kind']].'.');
            }

            DB::table('parcel_incidents')->insert([
                'parcel_id' => $parcel->id,
                'actor_id' => $actor->id,
                'kind' => $input['kind'],
                'note' => $input['note'] ?? null,
                'created_at' => now(),
            ]);
        }, 3);
    }

    /**
     * Distributie rondt de afwijking af en bewaart de oplossing bij de oorspronkelijke melding.
     */
    public function resolve(User $actor, Parcel $parcel, int $issueId, array $input): bool
    {
        return DB::transaction(function () use ($actor, $parcel, $issueId, $input): bool {
            $parcel = $parcel->reloadForProcessing();
            $actor = $this->activeActor($actor);
            abort_unless($actor->hasRole('depot'), 403);
            $this->scanner->evidence($parcel, $input['scan']);
            $issue = DB::table('parcel_incidents')->where('parcel_id', $parcel->id)->where('id', $issueId)->first();
            abort_if($issue === null, 404);
            if ($issue->resolved_at !== null) {
                return false;
            }

            $this->closeIncident($issueId, $input['resolution'], $actor);

            return true;
        }, 3);
    }

    /**
     * Een retour kan pas als het pakket is afgeleverd en er geen afwijking openstaat.
     *
     * @param  array{step: ParcelStep, issue: ?object}  $state
     */
    public function canRequestReturn(array $state): bool
    {
        return $state['step'] === ParcelStep::Delivered && $state['issue'] === null;
    }

    /**
     * Ik controleer de ontvanger en leg de retouraanvraag één keer bij het pakket vast.
     */
    public function requestReturn(User $actor, Parcel $parcel): bool
    {
        return DB::transaction(function () use ($actor, $parcel): bool {
            $parcel = $parcel->reloadForProcessing();
            $actor = $this->activeActor($actor);
            Gate::forUser($actor)->authorize('recipient', $parcel);
            $state = $this->state($parcel);

            if ($state['issue']?->kind === self::CustomerReturn) {
                return false;
            }
            if (! $this->canRequestReturn($state)) {
                $this->fail('retour', 'Je kunt een retour aanmelden zodra het pakket is afgeleverd en eventuele afwijkingen zijn afgehandeld.');
            }

            DB::table('parcel_incidents')->insert([
                'parcel_id' => $parcel->id,
                'actor_id' => $actor->id,
                'kind' => self::CustomerReturn,
                'created_at' => now(),
            ]);

            return true;
        }, 3);
    }

    /**
     * Hier noteer ik wanneer de afwijking is afgehandeld en wat de oplossing was.
     */
    private function closeIncident(int $issueId, string $resolution, ?User $actor = null): void
    {
        DB::table('parcel_incidents')->where('id', $issueId)->update([
            'resolved_at' => now(),
            'resolved_by' => $actor?->id,
            'resolution' => $resolution,
        ]);
    }

    /**
     * De ontvanger kan instructies opslaan zolang een bezorging nog mogelijk is.
     */
    public function preferences(User $actor, Parcel $parcel, array $input): void
    {
        DB::transaction(function () use ($actor, $parcel, $input): void {
            $parcel = $parcel->reloadForProcessing();
            $actor = $this->activeActor($actor);
            Gate::forUser($actor)->authorize('recipient', $parcel);
            $state = $this->state($parcel);
            if ($state['step'] === ParcelStep::Delivered ||
                in_array($state['issue']?->kind, self::ReturnKinds, true)) {
                $this->fail('instructions', 'Voor deze zending kunnen geen nieuwe bezorginstructies meer worden ingevoerd.');
            }

            DB::table('parcel_delivery_preferences')->updateOrInsert(
                ['parcel_id' => $parcel->id],
                ['instructions' => $input['instructions'] ?? null, 'phone' => $input['phone'] ?? null, 'updated_at' => now()],
            );
        }, 3);
    }

    /**
     * Ik zet hoofdstappen, tussenstappen en afwijkingen in één overzicht voor de pakketpagina.
     */
    public function timeline(Parcel $parcel, bool $showNotes, ?string $outcome): Collection
    {
        $items = $parcel->events()->get()->map(fn ($event): array => [
            'at' => $event->created_at,
            'order' => ParcelStep::fromStage($event->stage)->value,
            'label' => $event->stage === ParcelStep::Delivered->stage()
                ? $this->deliveryLabel($outcome)
                : ParcelStep::fromStage($event->stage)->label(),
            'location' => $event->location_label,
            'method' => $event->method,
        ]);

        foreach (DB::table('parcel_checkpoints')->where('parcel_id', $parcel->id)->get() as $checkpoint) {
            $items->push([
                'at' => Carbon::parse($checkpoint->created_at),
                'order' => $checkpoint->step,
                'label' => ParcelStep::from((int) $checkpoint->step)->label(),
                'location' => $checkpoint->location_label,
                'method' => $checkpoint->method,
            ]);
        }

        foreach (DB::table('parcel_incidents')->where('parcel_id', $parcel->id)->orderBy('id')->get() as $issue) {
            $order = ParcelStep::ReadyForBilling->value + 2 * $issue->id;
            $items->push([
                'at' => Carbon::parse($issue->created_at),
                'order' => $order,
                'label' => self::IncidentLabels[$issue->kind],
                'location' => $showNotes ? $issue->note : null,
                'method' => null,
            ]);
            if ($issue->resolved_at !== null && $issue->resolved_by !== null) {
                $items->push([
                    'at' => Carbon::parse($issue->resolved_at),
                    'order' => $order + 1,
                    'label' => in_array($issue->kind, self::ReturnHandlingKinds, true) ? self::ReturnedLabel : 'Afwijking afgehandeld',
                    'location' => $showNotes ? $issue->resolution : null,
                    'method' => null,
                ]);
            }
        }

        return $items->sortBy([['at', 'desc'], ['order', 'desc']])->values();
    }

    /**
     * Vlak voor een wijziging lees ik de accountstatus en rollen opnieuw uit de database.
     */
    private function activeActor(User $actor): User
    {
        $current = User::query()->lockForUpdate()->findOrFail($actor->id);
        abort_unless($current->is_active && $current->hasVerifiedEmail() && $current->two_factor_confirmed_at !== null, 403);

        return $current;
    }

    /**
     * Bij een overdracht moet de gekozen koerier actief zijn en bij het rayon van het pakket horen.
     */
    private function courier(Parcel $parcel, int $courierId): User
    {
        $courier = User::query()->whereKey($courierId)->withRole('courier', $parcel->region_code)
            ->where('is_active', true)->lockForUpdate()->first();
        if ($courier === null) {
            $this->fail('courier_id', 'Kies een actieve koerier uit het rayon van dit pakket.');
        }

        return $courier;
    }

    /**
     * Bij een stap is een andere locatie van belang, zoals het depot, sorteervak of bezorgadres.
     */
    private function location(Parcel $parcel, ParcelStep $step): string
    {
        return match ($step) {
            ParcelStep::Packing, ParcelStep::ReadyForPickup, ParcelStep::PickedUp => $parcel->sender_city,
            ParcelStep::AtDepot, ParcelStep::Sorting => config('speedypackage.depot'),
            ParcelStep::ProvincialTransport => 'Naar '.$parcel->region->name,
            ParcelStep::AtRegionalHub => 'Verzamelpunt '.$parcel->region->name,
            ParcelStep::Sorted => $parcel->region->sorting_bin,
            ParcelStep::OutForDelivery, ParcelStep::OnTheWayToRecipient => 'Rayon '.$parcel->region->name,
            ParcelStep::Delivered => $parcel->recipient_city,
        };
    }

    /**
     * Ik geef bezorging bij buren of op een andere locatie een herkenbaar label.
     */
    private function deliveryLabel(?string $outcome): string
    {
        return self::DeliveryLabels[$outcome] ?? ParcelStep::Delivered->label();
    }

    /**
     * De fout gaat terug naar het juiste veld van het formulier.
     */
    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
