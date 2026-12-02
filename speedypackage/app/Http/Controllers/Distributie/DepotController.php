<?php

namespace App\Http\Controllers\Distributie;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\Region;
use App\Services\Facturatie\BillingExports;
use App\Services\Pakketten\ParcelProcess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepotController extends Controller
{
    public function index(Request $request, BillingExports $billing): View
    {
        $data = $request->validate([
            'rayon' => ['nullable', 'string', 'exists:regions,code'],
            'werk' => ['nullable', Rule::in(['actief', 'afgeleverd', 'retour', 'alles'])],
        ]);
        $tab = $data['werk'] ?? 'actief';
        $query = Parcel::query()->with(['region', 'lastEvent'])->addSelect([
            'ready_for_billing' => $billing->eligibleEvents()->whereColumn('parcel_events.parcel_id', 'parcels.id')->selectRaw('1'),
        ]);
        $returns = DB::table('parcel_incidents')->whereColumn('parcel_incidents.parcel_id', 'parcels.id')
            ->whereIn('kind', ParcelProcess::ReturnKinds)->select('id');

        match ($tab) {
            'actief' => $query->whereDoesntHave('events', fn ($events) => $events->where('stage', 5))->whereNotExists($returns),
            'afgeleverd' => $query->whereHas('events', fn ($events) => $events->where('stage', 5)),
            'retour' => $query->whereExists($returns),
            default => $query,
        };

        return view('distributie.index', [
            'parcels' => $query->when($data['rayon'] ?? null, fn ($parcels, $region) => $parcels->where('region_code', $region))
                ->latest()->paginate(14)->withQueryString(),
            'regions' => Region::query()->orderBy('name')->get(),
            'selectedRegion' => $data['rayon'] ?? '',
            'tab' => $tab,
        ]);
    }
}
