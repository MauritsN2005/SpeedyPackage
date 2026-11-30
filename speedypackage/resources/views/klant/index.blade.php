@extends('layouts.app')

@section('title', 'Mijn zendingen')

@section('content')
    <section class="page-heading">
        <div>
            <h1>Mijn zendingen</h1>
            <p class="muted">Verzonden en ontvangen pakketten op één plek.</p>
        </div>
        <a class="button button-primary" href="{{ route('pakket.create') }}">Pakket aanmelden</a>
    </section>

    <form class="tracking-bar panel" method="get" action="{{ route('klant.volgen') }}">
        <label>Track &amp; Trace
            <input name="code" maxlength="30" placeholder="Vul je pakketcode in" autocomplete="off" autocapitalize="characters" required>
        </label>
        <button class="button button-primary" type="submit">Pakket zoeken</button>
    </form>

    <div class="tabs" aria-label="Zendingen filteren">
        <a href="{{ route('klant.index', ['lijst' => 'verzonden']) }}" @if($tab === 'verzonden') aria-current="page" @endif>Verzonden <span>{{ $sentCount }}</span></a>
        <a href="{{ route('klant.index', ['lijst' => 'ontvangen']) }}" @if($tab === 'ontvangen') aria-current="page" @endif>Ontvangen <span>{{ $receivedCount }}</span></a>
    </div>
    <section class="parcel-list panel" aria-label="{{ ucfirst($tab) }} pakketten">
        @forelse ($parcels as $parcel)
            <x-parcel-row :parcel="$parcel" :reversed="$tab === 'ontvangen'" />
        @empty
            <div class="empty-state">
                <h2>{{ $tab === 'verzonden' ? 'Je hebt nog geen pakketten verzonden' : 'Er staan nog geen pakketten voor je klaar' }}</h2>
                @if ($tab === 'verzonden')
                    <a class="text-link" href="{{ route('pakket.create') }}">Meld je eerste pakket aan</a>
                @else
                    <p class="muted">Zendingen met je bevestigde e-mailadres verschijnen hier.</p>
                @endif
            </div>
        @endforelse
    </section>
    <x-pagination :pages="$parcels" />
@endsection
