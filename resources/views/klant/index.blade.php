{{-- Hier kan de klant wisselen tussen verzonden en ontvangen pakketten en zoeken op status of code. --}}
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
        @php($statusQuery = $selectedStatus === '' ? [] : ['status' => $selectedStatus])
        <a href="{{ route('klant.index', ['lijst' => 'verzonden'] + $statusQuery) }}" @if($tab === 'verzonden') aria-current="page" @endif>Verzonden <span>{{ $sentCount }}</span></a>
        <a href="{{ route('klant.index', ['lijst' => 'ontvangen'] + $statusQuery) }}" @if($tab === 'ontvangen') aria-current="page" @endif>Ontvangen <span>{{ $receivedCount }}</span></a>
        <a href="{{ route('klant.index', ['lijst' => 'retouren'] + $statusQuery) }}" @if($tab === 'retouren') aria-current="page" @endif>Retouren <span>{{ $returnCount }}</span></a>
    </div>
    <form class="panel filter-bar" method="get" action="{{ route('klant.index') }}">
        <input type="hidden" name="lijst" value="{{ $tab }}">
        <x-parcel-status-filter :options="$statuses" :selected="$selectedStatus" />
        <button type="submit" class="button button-outline">Filter toepassen</button>
    </form>
    <section class="parcel-list panel" aria-label="{{ ucfirst($tab) }} pakketten">
        @forelse ($parcels as $parcel)
            <x-parcel-row :parcel="$parcel" :reversed="$tab === 'ontvangen' || ($tab === 'retouren' && (int) $parcel->sender_user_id !== auth()->id())" />
        @empty
            <div class="empty-state">
                @if ($selectedStatus !== '')
                    <h2>Geen zendingen met deze status</h2>
                    <a class="text-link" href="{{ route('klant.index', ['lijst' => $tab]) }}">Toon alle statussen</a>
                @elseif ($tab === 'verzonden')
                    <h2>Je hebt nog geen pakketten verzonden</h2>
                    <a class="text-link" href="{{ route('pakket.create') }}">Meld je eerste pakket aan</a>
                @elseif ($tab === 'retouren')
                    <h2>Er zijn nog geen retouren</h2>
                @else
                    <h2>Er staan nog geen pakketten voor je klaar</h2>
                    <p class="muted">Zendingen met je bevestigde e-mailadres verschijnen hier.</p>
                @endif
            </div>
        @endforelse
    </section>
    <x-pagination :pages="$parcels" />
@endsection
