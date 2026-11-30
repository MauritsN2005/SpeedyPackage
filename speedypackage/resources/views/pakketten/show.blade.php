@extends('layouts.app')

@section('title', 'Pakket '.$parcel->displayCode())

@section('content')
    @php($issue = $state['issue'])
    @php($details = $state['details'])
    @php($delivered = $state['step']->value === 11)

    <a class="back-link" href="{{ route('klant.index') }}">Terug naar overzicht</a>
    <section class="parcel-heading">
        <div>
            <div class="status-pill" data-status="{{ $issue ? 'issue' : ($delivered ? 'done' : 'active') }}">{{ $state['label'] }}</div>
            <h1>Pakket {{ $parcel->displayCode() }}</h1>
            <p>{{ $parcel->region->name }} <span aria-hidden="true">·</span> {{ $parcel->recipient_city }}</p>
        </div>
    </section>

    <div class="detail-grid">
        <section class="panel">
            <h2>Verzendgegevens</h2>
            <div class="address-grid">
                <div class="address-card">
                    <h3>Ontvanger</h3>
                    <strong>{{ $parcel->recipient_name }}</strong>
                    <div>{{ $parcel->recipient_street }} {{ $parcel->recipient_house_number }}</div>
                    <div>{{ substr_replace($parcel->recipient_postcode, ' ', 4, 0) }} {{ $parcel->recipient_city }}</div>
                </div>
                <div class="address-card">
                    <h3>Afzender</h3>
                    <strong>{{ $parcel->sender_name }}</strong>
                    <div>{{ $parcel->sender_street }} {{ $parcel->sender_house_number }}</div>
                    <div>{{ substr_replace($parcel->sender_postcode, ' ', 4, 0) }} {{ $parcel->sender_city }}</div>
                </div>
            </div>
            <dl class="data-grid">
                <div><dt>Rayon</dt><dd>{{ $parcel->region->name }}</dd></div>
                @if ($details)
                    <div><dt>Pakketsoort</dt><dd>{{ config('speedypackage.parcel_types.'.$details->parcel_type) }}</dd></div>
                    <div><dt>Gewicht</dt><dd>{{ number_format($details->weight_grams, 0, ',', '.') }} g</dd></div>
                    <div><dt>Afmetingen</dt><dd>{{ $details->length_cm }} × {{ $details->width_cm }} × {{ $details->height_cm }} cm</dd></div>
                @endif
            </dl>
            @if ($recipient && $state['proof']?->outcome === 'buren')
                <p class="notice notice-success">Afgeleverd bij de buren op huisnummer {{ $state['proof']->neighbour_house_number }}.</p>
            @endif
        </section>

        <section class="panel timeline-panel">
            <h2>Tijdlijn</h2>
            <ol class="timeline">
                @foreach ($timeline as $event)
                    <li>
                        <div class="timeline-dot" aria-hidden="true"></div>
                        <strong>{{ $event['label'] }}</strong>
                        @if ($event['location'])
                            <p>{{ $event['location'] }}</p>
                        @endif
                        <div class="timeline-meta">
                            <time datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->copy()->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</time>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
@endsection
