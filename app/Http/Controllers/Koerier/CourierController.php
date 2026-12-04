<?php

/*
 * De koerier krijgt hier zijn bezorglijst, bezorgstops en het verkeer voor zijn rayon.
 */

namespace App\Http\Controllers\Koerier;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\Region;
use App\Models\TrafficNotice;
use App\Models\User;
use App\Services\Pakketten\AddressLookup;
use App\Services\Pakketten\ParcelProcess;
use App\Services\Verkeer\NdwRefresh;
use App\Services\Verkeer\NdwTraffic;
use App\Services\Verkeer\RoadClosureFilter;
use App\Services\Verkeer\RouteClosureMatcher;
use App\Services\Verkeer\RouteTrack;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CourierController extends Controller
{
    private const NoticesPerPage = 12;

    private const PlanningRefreshMinutes = 30;

    /**
     * Ik haal openstaande pakketten voor deze koerier op en pas het gekozen rayon toe.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $region = $user->courierRegion();
        $selectedRegion = $this->selectedRegion($request);
        $pending = $this->pending($user);
        $regions = Region::query()->whereIn('code', (clone $pending)->select('region_code'))
            ->orWhere('code', $region?->code)->orderBy('name')->get();
        $parcels = $this->orderedStops($pending, $selectedRegion);

        return view('koerier.index', [
            'parcels' => $parcels,
            'region' => $region,
            'regions' => $regions,
            'selectedRegion' => $selectedRegion,
            'completed' => Parcel::query()->whereHas('handoff', fn ($event) => $event->where('courier_id', $user->id))
                ->whereHas('events', fn ($event) => $event->where('stage', 5)->whereDate('created_at', today()))
                ->count(),
        ]);
    }

    /**
     * De routepagina combineert eigen stops met NDW-meldingen. Een filter op wegen maakt de lijst
     * specifieker.
     */
    public function traffic(Request $request, RoadClosureFilter $roadFilter, NdwRefresh $refresh): View
    {
        $user = $request->user();
        $trafficView = $this->trafficView($request);
        $planning = $trafficView !== [];
        $sourceCode = $planning ? NdwTraffic::PlanningSource : NdwTraffic::Source;
        $now = now();
        $selection = $request->session()->get('koerier.wegen.'.$user->id);
        $regions = Region::query()->orderBy('name')->get();
        $region = $regions->firstWhere('code', $selection['rayon'] ?? $user->courierRegion()?->code);
        $roads = $selection['wegen'] ?? [];
        $track = $request->session()->get('koerier.traject.'.$user->id);
        $source = DB::table('traffic_sources as source')
            ->leftJoin('traffic_notices as notice', function (JoinClause $join): void {
                $join->on('notice.source_code', '=', 'source.code')
                    ->on('notice.last_seen_at', '=', 'source.last_success_at')
                    ->where('notice.kind', 'afsluiting');
            })
            ->where('source.code', $sourceCode)
            ->groupBy('source.last_success_at', 'source.last_publication_at')
            ->select('source.last_success_at', 'source.last_publication_at')
            ->selectRaw('COUNT(notice.id) AS imported_count')
            ->selectRaw("COUNT(CASE WHEN notice.road IS NULL OR TRIM(notice.road) = '' THEN notice.id END) AS unnamed_count")
            ->first();
        $lastChecked = $refresh->lastCheckedAt($planning)
            ?? ($source?->last_success_at ? CarbonImmutable::parse($source->last_success_at, 'UTC') : null);
        $staleMinutes = $planning ? self::PlanningRefreshMinutes : 20;
        $needsRefresh = $lastChecked === null || $lastChecked->lt($now->copy()->subMinutes($staleMinutes));
        $status = $refresh->status($planning);
        $refreshStatus = match (true) {
            $request->query('vernieuwen') === '1' => $status ?? 'unknown',
            ! $planning && $needsRefresh && in_array($status, ['running', 'failed'], true) => $status,
            default => null,
        };
        $matchedRoads = [];
        $roadLookupFailed = false;
        $query = TrafficNotice::query()->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
        if ($planning) {
            $query->where('starts_at', '>', $now)->orderBy('starts_at');
        } else {
            $query->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now));
        }
        if ($planning || $selection !== null || $track !== null) {
            $query->where('source_code', $sourceCode)->where('kind', 'afsluiting');
        } else {
            $query->where('source_code', '!=', NdwTraffic::PlanningSource);
        }
        $query->latest('source_updated_at')->latest('id');

        if ($track !== null) {
            $matcher = new RouteClosureMatcher($track);
            $matches = $query->whereNotNull('location_paths')->get()
                ->filter(fn (TrafficNotice $notice): bool => $matcher->matches($notice->location_paths));
            $notices = $this->paginateNotices($request, $matches);
        } else {
            $query->whereHas('regions', fn ($regions) => $regions->whereKey($region?->code));
            if ($roads !== [] && $region !== null) {
                $result = $roadFilter->filter($query->get(), $region->code, $roads);
                $notices = $this->paginateNotices($request, $result['notices']);
                $matchedRoads = $result['roads'];
                $roadLookupFailed = $result['lookupFailed'];
            } else {
                $notices = $query->paginate(self::NoticesPerPage);
            }
        }

        return view('koerier.verkeer', [
            'region' => $region,
            'regions' => $regions,
            'stops' => $region ? $this->orderedStops($this->pending($user), $region->code) : collect(),
            'source' => $source,
            'notices' => $notices->appends($trafficView),
            'trafficView' => $trafficView,
            'planning' => $planning,
            'lastChecked' => $lastChecked,
            'staleMinutes' => $staleMinutes,
            'stale' => $lastChecked !== null && $needsRefresh,
            'refreshStatus' => $refreshStatus,
            'autoRefresh' => ! $planning && $needsRefresh && $refreshStatus === null,
            'roads' => $roads,
            'matchedRoads' => $matchedRoads,
            'roadLookupFailed' => $roadLookupFailed,
            'hasRoadSelection' => $selection !== null,
            'hasRouteTrack' => $track !== null,
            'routeDistance' => RouteClosureMatcher::DistanceMeters,
        ]);
    }

    /**
     * Met deze actie vraag ik een verversing van de actuele NDW-meldingen aan.
     */
    public function refreshTraffic(NdwRefresh $refresh): RedirectResponse
    {
        return $this->startRefresh($refresh, planning: false);
    }

    /**
     * Ik open de planning en start een import als de gegevens aan verversing toe zijn.
     */
    public function refreshPlanning(NdwRefresh $refresh): RedirectResponse
    {
        $lastSuccess = DB::table('traffic_sources')->where('code', NdwTraffic::PlanningSource)->value('last_success_at');
        $lastChecked = $refresh->lastCheckedAt(planning: true)
            ?? ($lastSuccess !== null ? CarbonImmutable::parse($lastSuccess, 'UTC') : null);
        if ($lastChecked?->gte(now()->subMinutes(self::PlanningRefreshMinutes))) {
            return redirect()->route('koerier.verkeer', ['weergave' => 'planning']);
        }

        return $this->startRefresh($refresh, planning: true);
    }

    /**
     * JavaScript vraagt tijdens het verversen naar de status van de gekozen bron.
     */
    public function trafficRefreshStatus(Request $request, NdwRefresh $refresh): JsonResponse
    {
        return response()->json(['status' => $refresh->status($this->trafficView($request) !== [])])->header('Cache-Control', 'no-store');
    }

    /**
     * De koerier kan een rayon kiezen of dat via postcode en huisnummer laten bepalen. De wegenkeuze
     * blijft in de sessie staan.
     */
    public function filterTraffic(Request $request, RoadClosureFilter $roadFilter, AddressLookup $addresses): RedirectResponse
    {
        $input = $request->validate([
            'rayon' => ['nullable', 'required_without:postcode', 'string', 'exists:regions,code'],
            'wegen' => ['nullable', 'string', 'max:1600'],
            'postcode' => ['nullable', 'required_with:house_number', 'string', 'regex:/^[1-9][0-9]{3} ?[A-Z]{2}$/iD'],
            'house_number' => ['nullable', 'required_with:postcode', 'string', 'regex:/^[1-9][0-9]{0,4}(?:[ -]?[A-Z0-9][A-Z0-9 -]{0,11})?$/iD'],
        ], [
            'rayon.required_without' => 'Kies een rayon of vul een postcode en huisnummer in.',
            'rayon.exists' => 'Kies een geldig rayon.',
            'wegen.string' => 'Vul de wegen als tekst in.',
            'wegen.max' => 'Gebruik maximaal 1600 tekens voor de wegen van je traject.',
            'postcode.required_with' => 'Vul ook de postcode in.',
            'postcode.regex' => 'Vul een Nederlandse postcode in, bijvoorbeeld 3511 AA.',
            'house_number.required_with' => 'Vul ook het huisnummer in.',
            'house_number.regex' => 'Vul een geldig huisnummer in.',
        ]);
        $roads = $roadFilter->parse($input['wegen'] ?? null);
        $region = $input['rayon'] ?? null;
        if (isset($input['postcode'])) {
            $region = $addresses->regionFromAddress($input['postcode'], $input['house_number']);
            if ($region === null) {
                throw ValidationException::withMessages(['postcode' => 'Voor dit adres is geen rayon gevonden. Controleer de postcode en het huisnummer.']);
            }
        }

        $userId = $request->user()->id;
        $request->session()->put('koerier.wegen.'.$userId, ['rayon' => $region, 'wegen' => $roads]);
        $request->session()->forget('koerier.traject.'.$userId);

        return redirect()->route('koerier.verkeer', $this->trafficView($request));
    }

    /**
     * De server leest de punten uit het ingezonden GPX-bestand en zet die in de sessie.
     */
    public function loadTrack(Request $request, RouteTrack $track): RedirectResponse
    {
        $request->validate(['track' => ['required', 'file', 'extensions:gpx', 'max:1024']]);
        $request->session()->put('koerier.traject.'.$request->user()->id, $track->paths($request->file('track')));

        return redirect()->route('koerier.verkeer', $this->trafficView($request))->with('success', 'Het GPX-traject is geladen.');
    }

    /**
     * De opgeslagen GPX-punten gaan uit de sessie zodat de pagina verder kan zonder dat traject.
     */
    public function clearTrack(Request $request): RedirectResponse
    {
        $request->session()->forget('koerier.traject.'.$request->user()->id);

        return redirect()->route('koerier.verkeer', $this->trafficView($request));
    }

    /**
     * Bij terugsturen houd ik de keuze voor actuele meldingen of planning vast.
     *
     * @return array{weergave?: 'planning'}
     */
    private function trafficView(Request $request): array
    {
        return $request->query('weergave') === 'planning' ? ['weergave' => 'planning'] : [];
    }

    /**
     * De verversing draait op de achtergrond. De routepagina kan intussen al worden geopend.
     */
    private function startRefresh(NdwRefresh $refresh, bool $planning): RedirectResponse
    {
        $view = $planning ? ['weergave' => 'planning'] : [];
        try {
            $refresh->start($planning);
        } catch (Throwable $error) {
            report($error);

            return redirect()->route('koerier.verkeer', $view)
                ->with('warning', 'Het ophalen van NDW-meldingen kon niet worden gestart.');
        }

        return redirect()->route('koerier.verkeer', $view + ['vernieuwen' => 1]);
    }

    /**
     * De verkeerslijst wordt in pagina's opgeknipt zodat een grote lijst overzichtelijk blijft.
     *
     * @param  Collection<int, TrafficNotice>  $notices
     */
    private function paginateNotices(Request $request, Collection $notices): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator(
            $notices->forPage($page, self::NoticesPerPage)->values(),
            $notices->count(),
            self::NoticesPerPage,
            $page,
            ['path' => $request->url()],
        );
    }

    /**
     * Ik accepteer alleen de code van een rayon dat in de database staat.
     */
    private function selectedRegion(Request $request): ?string
    {
        return $request->validate(['rayon' => ['nullable', 'string', 'exists:regions,code']])['rayon'] ?? null;
    }

    /**
     * De stops komen uit de bezorglijst en staan met de nieuwste toewijzingen bovenaan.
     *
     * @return Collection<int, Parcel>
     */
    private function orderedStops(Builder $pending, ?string $region): Collection
    {
        return $pending->when($region, fn (Builder $query) => $query->where('region_code', $region))
            ->with(['region', 'lastEvent'])->latest()->get();
    }

    /**
     * Deze query zoekt alleen nog te bezorgen pakketten die aan de ingelogde koerier zijn overgedragen.
     */
    private function pending(User $user): Builder
    {
        return Parcel::query()->whereHas('handoff', fn ($event) => $event->where('courier_id', $user->id))
            ->whereDoesntHave('events', fn ($event) => $event->where('stage', 5))
            ->whereNotExists(DB::table('parcel_incidents')->whereColumn('parcel_incidents.parcel_id', 'parcels.id')
                ->whereIn('kind', ParcelProcess::ReturnKinds)->select('id'));
    }
}
