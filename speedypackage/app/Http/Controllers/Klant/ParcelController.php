<?php

namespace App\Http\Controllers\Klant;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddressLookupRequest;
use App\Http\Requests\ProcessParcelRequest;
use App\Http\Requests\StoreParcelRequest;
use App\Models\Parcel;
use App\Models\User;
use App\Services\Documenten\ParcelDocuments;
use App\Services\Pakketten\AddressLookup;
use App\Services\Pakketten\ParcelProcess;
use App\Services\Pakketten\ParcelRegistration;
use App\Services\Pakketten\ParcelScan;
use App\Services\Pakketten\ParcelStep;
use App\Services\Pakketten\RecipientLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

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

    public function create(Request $request): View
    {
        Gate::authorize('create', Parcel::class);

        return view('klant.aanmelden', [
            'forCustomer' => $request->user()->registersForCustomer($request->boolean('namens_klant')),
        ]);
    }

    public function store(StoreParcelRequest $request, ParcelRegistration $registration): RedirectResponse
    {
        $parcel = $registration->register($request->user(), $request->validated());

        return redirect()->route('pakket.show', $parcel)->with('success', 'Pakket aangemeld. Het verzendetiket is klaar.');
    }

    public function show(Request $request, Parcel $parcel, ParcelProcess $process): View
    {
        Gate::authorize('view', $parcel);
        $parcel->load(['region', 'lastEvent', 'handoff.courier']);
        $user = $request->user();
        $state = $process->state($parcel);
        $recipient = Gate::allows('recipient', $parcel);
        $staff = $user->hasRole('depot', 'courier');
        $billingLabel = null;
        if ($user->hasRole('depot')) {
            $exported = DB::table('billing_export_items')->where('parcel_id', $parcel->id)->exists();
            $invoiced = $exported && DB::table('billing_confirmations')->where('parcel_id', $parcel->id)->exists();
            $billingLabel = match (true) {
                $invoiced => 'Gefactureerd',
                $exported => 'Geëxporteerd',
                $state['issue'] !== null => 'Wacht op afhandeling',
                $state['step'] === ParcelStep::Delivered => ParcelStep::ReadyForBilling->label(),
                default => 'Nog niet bezorgd',
            };
        }
        $couriers = $user->hasRole('depot') && in_array($state['next'], [ParcelStep::PickedUp, ParcelStep::OutForDelivery], true)
            ? User::query()->withRole('courier', $parcel->region_code)->where('is_active', true)->orderBy('name')->get()
            : collect();

        return view('pakketten.show', [
            'parcel' => $parcel,
            'state' => $state,
            'timeline' => $process->timeline($parcel, $staff, $state['proof']?->outcome),
            'canAdvance' => $process->mayAdvance($user, $parcel, $state['next']),
            'requiresScan' => $process->requiresScan($user, $parcel, $state['next']),
            'incidentOptions' => $process->incidentOptions($user, $parcel, $state),
            'couriers' => $couriers,
            'staff' => $staff,
            'recipient' => $recipient,
            'billingLabel' => $billingLabel,
            'preferences' => $staff || $recipient
                ? DB::table('parcel_delivery_preferences')->where('parcel_id', $parcel->id)->first()
                : null,
            'scanProof' => $request->session()->get('scan_proof.'.$parcel->id),
        ]);
    }

    public function track(Request $request, RecipientLinks $links, ParcelScan $scanner): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']]);
        $links->forUser($request->user());
        $parcel = $scanner->identify($data['code'])['parcel'];
        abort_unless(Gate::allows('trackFromEmail', $parcel), 404);

        return redirect()->route('pakket.show', $parcel);
    }

    public function scan(Request $request, ParcelScan $scanner): RedirectResponse
    {
        $data = $request->validate(['scan' => ['required', 'string', 'max:1600']]);
        $parcel = $scanner->identify($data['scan'])['parcel'];
        Gate::authorize('view', $parcel);
        abort_if($request->routeIs('koerier.scan') && (int) $parcel->handoff?->courier_id !== $request->user()->id, 403);

        return redirect()->route('pakket.show', $parcel)->with('scan_proof.'.$parcel->id, $data['scan']);
    }

    public function scanLink(Request $request, string $versie, Parcel $parcel, ParcelScan $scanner): RedirectResponse
    {
        Gate::authorize('view', $parcel);
        abort_unless($versie === '1' && $scanner->evidence($parcel, $request->fullUrl()) === 'qr', 404);

        return redirect()->route('pakket.show', $parcel)->with('scan_proof.'.$parcel->id, $request->fullUrl());
    }

    public function addresses(AddressLookupRequest $request, AddressLookup $addresses): JsonResponse
    {
        return response()->json(['addresses' => $addresses->search(
            $request->user(),
            $request->validated('postcode'),
            $request->validated('house_number'),
        )]);
    }

    public function label(Parcel $parcel, ParcelDocuments $documents): Response
    {
        Gate::authorize('label', $parcel);

        return $documents->label($parcel);
    }

    public function returns(Parcel $parcel, ParcelDocuments $documents): Response
    {
        Gate::authorize('recipient', $parcel);

        return $documents->returnSlip($parcel);
    }

    public function confirm(ProcessParcelRequest $request, Parcel $parcel, ParcelProcess $process): RedirectResponse
    {
        $changed = $process->confirm($request->user(), $parcel, ParcelStep::from((int) $request->validated('step')), $request->validated());

        return redirect()->route('pakket.show', $parcel)->with('success', $changed ? 'De pakketstap is bevestigd.' : 'Deze pakketstap was al bevestigd.');
    }

    public function incident(Request $request, Parcel $parcel, ParcelProcess $process): RedirectResponse
    {
        Gate::authorize('view', $parcel);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(ParcelProcess::IncidentLabels))],
            'scan' => ['required', 'string', 'max:1600'],
            'note' => ['required_if:kind,schade,niet_bezorgbaar,verkeerde_scan', 'nullable', 'string', 'max:500'],
        ]);
        $process->report($request->user(), $parcel, $data);

        return redirect()->route('pakket.show', $parcel)->with('success', 'De afwijking is vastgelegd in de tijdlijn.');
    }

    public function resolveIncident(Request $request, Parcel $parcel, int $issue, ParcelProcess $process): RedirectResponse
    {
        $data = $request->validate([
            'scan' => ['required', 'string', 'max:1600'],
            'resolution' => ['required', 'string', 'max:500'],
        ]);
        $changed = $process->resolve($request->user(), $parcel, $issue, $data);

        return redirect()->route('pakket.show', $parcel)->with('success', $changed ? 'De afhandeling is vastgelegd.' : 'Deze afwijking was al afgehandeld.');
    }

    public function preferences(Request $request, Parcel $parcel, ParcelProcess $process): RedirectResponse
    {
        Gate::authorize('recipient', $parcel);
        $data = $request->validate([
            'instructions' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ()-]{7,23}$/D'],
        ]);
        $process->preferences($request->user(), $parcel, $data);

        return redirect()->route('pakket.show', $parcel)->with('success', 'Je bezorggegevens zijn opgeslagen.');
    }
}
