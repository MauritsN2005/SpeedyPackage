@extends('layouts.app')

@section('title', 'Bezorglijst')

@section('content')
    <section class="page-heading">
        <div>
            <h1>Bezorglijst</h1>
            <p class="muted">{{ $region?->name }} · {{ $parcels->count() }} openstaande {{ $parcels->count() === 1 ? 'stop' : 'stops' }} · {{ $completed }} vandaag afgeleverd</p>
        </div>
        <a class="button button-outline" href="{{ route('koerier.verkeer') }}">Verkeersmeldingen</a>
    </section>
    <section class="panel scan-panel">
        <div>
            <h2>Pakket scannen</h2>
            <p class="muted">Scan het etiket om het toegewezen pakket te openen.</p>
        </div>
        <form method="post" action="{{ route('koerier.scan') }}" class="stack">
            @csrf
            <x-scan-input />
            <button type="submit" class="button button-primary">Pakket openen</button>
        </form>
    </section>
    @if ($parcels->isNotEmpty())
        <form class="route-actions" method="post" action="{{ route('koerier.route') }}">
            @csrf
            <button type="submit" class="button button-primary">Route plannen met RouteXL</button>
        </form>
    @endif
    <section class="panel parcel-list" aria-label="Stops">
        @forelse ($parcels as $parcel)
            <x-parcel-row :parcel="$parcel" :position="$loop->iteration" :show-address="true" />
        @empty
            <div class="empty-state">
                <h2>Je bezorglijst is leeg</h2>
                <p class="muted">Pakketten verschijnen hier nadat het distributiecentrum ze aan je heeft overgedragen.</p>
            </div>
        @endforelse
    </section>
@endsection
