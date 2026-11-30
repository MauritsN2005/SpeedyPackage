<?php

namespace App\Http\Controllers\Klant;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddressLookupRequest;
use App\Http\Requests\StoreParcelRequest;
use App\Models\Parcel;
use App\Services\Pakketten\AddressLookup;
use App\Services\Pakketten\ParcelProcess;
use App\Services\Pakketten\ParcelRegistration;
use App\Services\Pakketten\RecipientLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ParcelController extends Controller
{
    public function index(Request $request, RecipientLinks $links): View
    {
        $user = $request->user();
        $links->forUser($user);
        $tab = $request->query('lijst') === 'ontvangen' ? 'ontvangen' : 'verzonden';
        $sent = Parcel::query()->where('sender_user_id', $user->id);
        $received = Parcel::query()->whereHas('recipients', fn ($query) => $query->whereKey($user->id));
        $parcels = ($tab === 'verzonden' ? clone $sent : clone $received)
            ->with(['region', 'lastEvent'])->latest()->paginate(12)->withQueryString();

        return view('klant.index', [
            'tab' => $tab,
            'parcels' => $parcels,
            'sentCount' => $sent->count(),
            'receivedCount' => $received->count(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Parcel::class);

        return view('klant.aanmelden');
    }

    public function store(StoreParcelRequest $request, ParcelRegistration $registration): RedirectResponse
    {
        $parcel = $registration->register($request->user(), $request->validated());

        return redirect()->route('pakket.show', $parcel)->with('success', 'Pakket aangemeld. Je kunt de zending nu volgen.');
    }

    public function show(Parcel $parcel, ParcelProcess $process): View
    {
        Gate::authorize('view', $parcel);
        $parcel->load(['region', 'lastEvent']);

        return view('pakketten.show', [
            'parcel' => $parcel,
            'state' => $process->state($parcel),
            'timeline' => $process->timeline($parcel),
            'recipient' => Gate::allows('recipient', $parcel),
        ]);
    }

    public function track(Request $request, RecipientLinks $links): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']]);
        $code = strtoupper(preg_replace('/[\s-]+/', '', $data['code']));
        if (! preg_match('/^[0123456789ABCDEFGHJKMNPQRSTVWXYZ]{16}$/D', $code)) {
            throw ValidationException::withMessages(['code' => 'Controleer de 16 tekens van de Track & Trace-code.']);
        }

        $links->forUser($request->user());
        $parcel = Parcel::query()->where('tracking_code', $code)->first();
        abort_unless($parcel !== null && Gate::allows('view', $parcel), 404);

        return redirect()->route('pakket.show', $parcel);
    }

    public function addresses(AddressLookupRequest $request, AddressLookup $addresses): JsonResponse
    {
        return response()->json(['addresses' => $addresses->search(
            $request->user(),
            $request->validated('postcode'),
            $request->validated('house_number'),
        )]);
    }
}
