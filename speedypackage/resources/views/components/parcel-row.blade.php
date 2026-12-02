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
        <strong>{{ $reversed ? $parcel->sender_name : $parcel->recipient_name }}</strong>
        @if ($showAddress)
            <span class="muted">{{ $parcel->recipient_street }} {{ $parcel->recipient_house_number }} · {{ $parcel->recipient_city }}</span>
        @else
            <span class="muted">{{ $reversed ? $parcel->sender_city : $parcel->recipient_city }} · {{ $parcel->region->name }}</span>
        @endif
    </div>
    <div class="status-group">
        <span class="status-pill" data-status="{{ $parcelState['issue'] ? 'issue' : ($parcelState['step'] === ParcelStep::Delivered ? 'done' : 'active') }}">{{ $parcelState['label'] }}</span>
        @if ($billingReady)
            <span class="status-pill" data-status="billing">{{ ParcelStep::ReadyForBilling->label() }}</span>
        @endif
    </div>
    <a class="button button-outline parcel-open" href="{{ route('pakket.show', $parcel) }}">Open pakket</a>
</article>
