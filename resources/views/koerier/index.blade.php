{{-- De bezorglijst geeft per rayon de pakketten die aan de ingelogde koerier zijn toegewezen. --}}
@extends('layouts.app')

@section('title', 'Bezorglijst')

@section('content')
    <section class="page-heading">
        <div>
            <h1>Bezorglijst</h1>
            <p class="muted">@if($region) Koeriersrayon {{ $region->name }} · @endif {{ $parcels->count() }} openstaande {{ $parcels->count() === 1 ? 'stop' : 'stops' }} · {{ $completed }} vandaag afgeleverd</p>
        </div>
        <a class="button button-outline" href="{{ route('koerier.verkeer') }}">Mijn route</a>
    </section>
    <form class="panel filter-bar" method="get" action="{{ route('koerier.index') }}">
        <label>Rayon
            <select name="rayon">
                <option value="">Alle toegewezen pakketten</option>
                @foreach ($regions as $option)
                    <option value="{{ $option->code }}" @selected($selectedRegion === $option->code)>{{ $option->name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="button button-outline">Toepassen</button>
    </form>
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
