{{-- Deze rij toont een pakket in een lijst met zijn code, status en link naar de detailpagina. --}}
@props(['parcel', 'position' => null, 'showAddress' => false, 'reversed' => false, 'billingReady' => false])

@use('App\Services\Pakketten\ParcelStep')
@inject('parcelProcess', 'App\Services\Pakketten\ParcelProcess')
@php($parcelState = $parcelProcess->state($parcel))

<article class="parcel-row">
    @if ($position)
        <span class="stop-number" aria-label="Stop {{ $position }}">{{ $position }}</span>
    @endif
    <div class="parcel-identity">
        <a class="parcel-code" href="{{ route('pakket.show', $parcel) }}">{{ $parcel->displayCode() }}</a>
        <strong>{{ $reversed ? ($parcel->sender_company ?: $parcel->sender_name) : $parcel->recipient_name }}</strong>
        @if ($showAddress)
            <span class="muted">{{ $parcel->recipient_street }} {{ $parcel->recipient_house_number }} · {{ $parcel->recipient_city }}</span>
            <span class="muted">Brievenbuspakket {{ ($parcelState['details']->is_letterbox ?? false) ? 'ja' : 'nee' }} · Handtekening {{ ($parcelState['details']->requires_signature ?? false) ? 'ja' : 'nee' }}</span>
        @else
            <span class="muted">{{ $reversed ? $parcel->sender_city : $parcel->recipient_city }} · {{ $parcel->region->name }}</span>
        @endif
        @if ($reversed && $parcelProcess->canRequestReturn($parcelState))
            <a class="text-link" href="{{ route('pakket.show', $parcel) }}#retour">Retour aanmelden</a>
        @endif
    </div>
    <div class="status-group" role="group" aria-label="Pakketstatus">
        <span class="status-pill" data-status="{{ $parcelState['issue'] ? 'issue' : ($parcelState['step'] === ParcelStep::Delivered ? 'done' : 'active') }}">{{ $parcelState['label'] }}</span>
        @if ($billingReady)
            <span class="status-pill" data-status="billing">{{ ParcelStep::ReadyForBilling->label() }}</span>
        @endif
    </div>
    <a class="button button-outline parcel-open" href="{{ route('pakket.show', $parcel) }}">Open pakket</a>
</article>
