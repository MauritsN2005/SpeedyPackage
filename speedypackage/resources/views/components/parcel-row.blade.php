@props(['parcel', 'reversed' => false])

@inject('parcelProcess', 'App\Services\Pakketten\ParcelProcess')
@php($parcelState = $parcelProcess->state($parcel))

<article class="parcel-row">
    <div class="parcel-identity">
        <a class="parcel-code" href="{{ route('pakket.show', $parcel) }}">{{ $parcel->displayCode() }}</a>
        <strong>{{ $reversed ? $parcel->sender_name : $parcel->recipient_name }}</strong>
        <span class="muted">{{ $reversed ? $parcel->sender_city : $parcel->recipient_city }} · {{ $parcel->region->name }}</span>
    </div>
    <span class="status-pill" data-status="{{ $parcelState['issue'] ? 'issue' : ($parcelState['step']->value === 11 ? 'done' : 'active') }}">{{ $parcelState['label'] }}</span>
    <a class="button button-outline parcel-open" href="{{ route('pakket.show', $parcel) }}">Open pakket</a>
</article>
