<?php

namespace App\Http\Controllers\Koerier;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\TrafficNotice;
use App\Models\User;
use App\Services\Pakketten\ParcelProcess;
use App\Services\Routeplanning\RouteXLService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CourierController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $positions = array_flip($request->session()->get('routevolgorde.'.$user->id, []));
        $parcels = $this->pending($user)->with(['region', 'lastEvent'])->latest()->get()
            ->sortBy(fn (Parcel $parcel) => $positions[$parcel->tracking_code] ?? PHP_INT_MAX)->values();

        return view('koerier.index', [
            'parcels' => $parcels,
            'region' => $user->courierRegion(),
            'completed' => Parcel::query()->whereHas('handoff', fn ($event) => $event->where('courier_id', $user->id))
                ->whereHas('events', fn ($event) => $event->where('stage', 5)->whereDate('created_at', today()))
                ->count(),
        ]);
    }

    public function plan(Request $request, RouteXLService $routing): RedirectResponse
    {
        $user = $request->user();
        $order = $routing->order($user, $this->pending($user)
            ->whereNotExists(DB::table('parcel_incidents')->whereColumn('parcel_incidents.parcel_id', 'parcels.id')
                ->where('kind', 'naar_verzamelpunt')->whereNull('resolved_at')->select('id'))
            ->get());
        $request->session()->put('routevolgorde.'.$user->id, $order);

        return redirect()->route('koerier.index')->with('success', 'De bezorglijst staat in RouteXL-volgorde.');
    }

    public function traffic(Request $request): View
    {
        $region = $request->user()->courierRegion();
        $source = DB::table('traffic_sources')->where('code', 'ndw_actueel')->first();
        $notices = TrafficNotice::query()->where('is_active', true)
            ->whereHas('regions', fn ($regions) => $regions->whereKey($region?->code))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->latest('source_updated_at')->paginate(12);

        return view('koerier.verkeer', [
            'region' => $region,
            'source' => $source,
            'notices' => $notices,
        ]);
    }

    private function pending(User $user): Builder
    {
        return Parcel::query()->whereHas('handoff', fn ($event) => $event->where('courier_id', $user->id))
            ->whereDoesntHave('events', fn ($event) => $event->where('stage', 5))
            ->whereNotExists(DB::table('parcel_incidents')->whereColumn('parcel_incidents.parcel_id', 'parcels.id')
                ->whereIn('kind', ParcelProcess::ReturnKinds)->select('id'));
    }
}
