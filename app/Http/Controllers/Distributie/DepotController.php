<?php

/*
 * Deze controller levert de pakketlijsten en statusfilters voor Distributie.
 */

namespace App\Http\Controllers\Distributie;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\Region;
use App\Services\Facturatie\BillingExports;
use App\Services\Pakketten\ParcelProcess;
use App\Services\Pakketten\ParcelStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepotController extends Controller
{
    /**
     * Per onderdeel van het distributiescherm haal ik de bijpassende pakketten op. De facturatielijst
     * komt uit dezelfde selectie als de export.
     */
    public function index(Request $request, BillingExports $billing, ParcelProcess $process): View
    {
        $statuses = $process->statusOptions() + ['factureren' => ParcelStep::ReadyForBilling->label()];
        $data = $request->validate([
            'rayon' => ['nullable', 'string', 'exists:regions,code'],
            'werk' => ['nullable', Rule::in(['actief', 'afgeleverd', 'retour', 'alles'])],
            'status' => ['nullable', 'string', Rule::in(array_keys($statuses))],
        ]);
        $status = $data['status'] ?? '';
        $tab = $data['werk'] ?? ($status === '' ? 'actief' : 'alles');
        $eligible = $billing->eligibleEvents()->whereColumn('parcel_events.parcel_id', 'parcels.id');
        $query = Parcel::query()->with(['region', 'lastEvent'])->addSelect([
            'ready_for_billing' => (clone $eligible)->selectRaw('1'),
        ]);
        $returns = DB::table('parcel_incidents')->whereColumn('parcel_incidents.parcel_id', 'parcels.id')
            ->whereIn('kind', ParcelProcess::ReturnHandlingKinds)->select('id');

        match ($tab) {
            'actief' => $query->whereDoesntHave('events', fn ($events) => $events->where('stage', 5))->whereNotExists($returns),
            'afgeleverd' => $query->whereHas('events', fn ($events) => $events->where('stage', 5)),
            'retour' => $query->whereExists($returns),
            default => $query,
        };

        if ($status === 'factureren') {
            $query->whereExists($eligible);
        } elseif ($status !== '') {
            $process->filterStatus($query, $status);
        }

        return view('distributie.index', [
            'parcels' => $query->when($data['rayon'] ?? null, fn ($parcels, $region) => $parcels->where('region_code', $region))
                ->latest()->paginate(14)->withQueryString(),
            'regions' => Region::query()->orderBy('name')->get(),
            'selectedRegion' => $data['rayon'] ?? '',
            'tab' => $tab,
            'statuses' => $statuses,
            'selectedStatus' => $status,
        ]);
    }
}
