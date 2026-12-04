{{-- Distributie kan hier een pakket scannen en het overzicht op status filteren. --}}
@extends('layouts.app')

@section('title', 'Distributie')

@section('content')
    <section class="page-heading">
        <div>
            <h1>Distributie</h1>
            <p class="muted">Ontvang, sorteer en draag pakketten over aan koeriers.</p>
        </div>
        <a class="button button-primary" href="{{ route('pakket.create', auth()->user()->hasRole('customer') ? ['namens_klant' => 1] : []) }}">Pakket aanmelden</a>
    </section>

    <section class="panel scan-panel">
        <div>
            <h2>Pakket scannen</h2>
            <p class="muted">Open het pakket om het rayon, het vak en de volgende stap te zien.</p>
        </div>
        <form method="post" action="{{ route('distributie.scan') }}" class="stack">
            @csrf
            <x-scan-input />
            <button type="submit" class="button button-primary">Pakket openen</button>
        </form>
    </section>

    <form class="panel filter-bar" method="get" action="{{ route('distributie.index') }}">
        <label>Werkvoorraad
            <select name="werk">
                @foreach (['actief' => 'Actieve pakketten', 'retour' => 'Retouren', 'afgeleverd' => 'Afgeleverde pakketten', 'alles' => 'Alle pakketten'] as $value => $label)
                    <option value="{{ $value }}" @selected($value === $tab)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Rayon
            <select name="rayon">
                <option value="">Alle rayons</option>
                @foreach ($regions as $region)
                    <option value="{{ $region->code }}" @selected($selectedRegion === $region->code)>{{ $region->name }} · {{ $region->sorting_bin }}</option>
                @endforeach
            </select>
        </label>
        <x-parcel-status-filter :options="$statuses" :selected="$selectedStatus" />
        <button type="submit" class="button button-outline">Filter toepassen</button>
    </form>

    {{-- Dezelfde pakketrij laat hier de status en het sorteervak zien. --}}
    <section class="panel parcel-list" aria-label="Pakketten in distributie">
        @forelse ($parcels as $parcel)
            <x-parcel-row :parcel="$parcel" :billing-ready="(bool) $parcel->ready_for_billing" />
        @empty
            <div class="empty-state"><h2>Geen pakketten gevonden</h2></div>
        @endforelse
    </section>
    <x-pagination :pages="$parcels" />
@endsection
