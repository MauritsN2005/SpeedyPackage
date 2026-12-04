{{-- Mijn route geeft de bezorgstops en NDW-afsluitingen voor het gekozen rayon naast elkaar. --}}
@extends('layouts.app')

@section('title', 'Mijn route')

@section('content')
    @php
        $roadInput = old('wegen', implode("\n", $roads));
        $postcode = old('postcode');
        $houseNumber = old('house_number');
        $noticeTitle = match (true) {
            $planning => 'Geplande wegafsluitingen',
            $hasRouteTrack => 'Wegafsluitingen langs je traject',
            $roads !== [] => 'Wegafsluitingen bij je gekozen wegen',
            $hasRoadSelection => 'Wegafsluitingen in dit rayon',
            default => 'Verkeersmeldingen in je rayon',
        };
    @endphp
    <a class="back-link" href="{{ route('koerier.index') }}">Terug naar bezorglijst</a>
    <section class="page-heading">
        <div>
            <h1>Mijn route</h1>
            <p class="muted">Kies een rayon en vul de wegen van je bezorgtraject in.</p>
            @if ($lastChecked)
                <p class="muted">
                    NDW gecontroleerd op {{ $lastChecked->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}
                    @if ($source?->last_publication_at)
                        · NDW-publicatie {{ \Carbon\CarbonImmutable::parse($source->last_publication_at, 'UTC')->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}
                    @endif
                </p>
            @endif
        </div>
        @if (auth()->user()->hasRole('customer'))
            <a class="button button-outline" href="{{ route('klant.index') }}">Mijn zendingen</a>
        @endif
    </section>
    <div class="route-actions stack">
        <form class="panel stack" method="post" action="{{ route('koerier.verkeer.filter', $trafficView) }}" data-route-filter>
            @csrf
            <label>Rayon
                <select name="rayon">
                    <option value="">Kies een rayon</option>
                    @foreach ($regions as $option)
                        <option value="{{ $option->code }}" @selected(old('rayon', $region?->code) === $option->code)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Wegen van je traject
                <textarea name="wegen" rows="3" maxlength="1600" placeholder="A12, N230, Europalaan" aria-describedby="wegen-hulp">{{ is_string($roadInput) ? $roadInput : '' }}</textarea>
                <small id="wegen-hulp">Scheid wegen met een komma of een nieuwe regel. Laat dit veld leeg voor alle afsluitingen in het rayon.</small>
            </label>
            <details class="disclosure" @if($errors->hasAny(['postcode', 'house_number'])) open @endif>
                <summary>Rayon bepalen met postcode en huisnummer</summary>
                <div class="form-grid form-grid-two">
                    <label>Postcode
                        <input type="text" name="postcode" maxlength="7" placeholder="3511 AA" value="{{ is_string($postcode) ? $postcode : '' }}">
                    </label>
                    <label>Huisnummer
                        <input type="text" name="house_number" maxlength="18" placeholder="12A" value="{{ is_string($houseNumber) ? $houseNumber : '' }}">
                    </label>
                </div>
                <p class="muted">Met dit adres kiest PDOK het bijbehorende rayon.</p>
            </details>
            <div><button type="submit" class="button button-primary">Toon stops en afsluitingen</button></div>
        </form>
        @if ($hasRouteTrack)
            <form method="post" action="{{ route('koerier.traject.destroy', $trafficView) }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="button button-quiet">GPX-filter wissen</button>
            </form>
        @endif
    </div>
    {{-- Dit zijn alleen de eigen stops die nog in het gekozen rayon bezorgd moeten worden. --}}
    <section class="route-actions stack" aria-labelledby="route-stops">
        <h2 id="route-stops">{{ $region ? 'Stops in '.$region->name : 'Stops in je rayon' }}</h2>
        <div class="panel parcel-list">
            @forelse ($stops as $parcel)
                <x-parcel-row :parcel="$parcel" :position="$loop->iteration" :show-address="true" />
            @empty
                <div class="empty-state">
                    <p>{{ $region ? 'Er zijn geen openstaande stops aan jou toegewezen in dit rayon.' : 'Kies een rayon om je stops te bekijken.' }}</p>
                </div>
            @endforelse
        </div>
    </section>
    @if ($stale && $refreshStatus === null)
        <p class="notice notice-warning">De laatste NDW-controle was langer dan {{ $staleMinutes }} minuten geleden.</p>
    @endif
    @if ($roadLookupFailed)
        <p class="notice notice-warning">De wegvakken van PDOK zijn tijdelijk niet beschikbaar. Meldingen met een bekende weg blijven zichtbaar.</p>
    @endif
    {{-- Hier kan de koerier tussen planning en actueel verkeer wisselen en zien of de bron nog wordt opgehaald. --}}
    <section class="stack" aria-labelledby="route-meldingen">
        <div class="ndw-actions">
            <nav class="ndw-views" aria-label="NDW-overzicht">
                <a class="button {{ $planning ? 'button-outline' : 'button-primary' }}" href="{{ route('koerier.verkeer') }}" @if(!$planning) aria-current="page" @endif>Actuele NDW</a>
                <form method="post" action="{{ route('koerier.verkeer.planning') }}">
                    @csrf
                    <button type="submit" class="button {{ $planning ? 'button-primary' : 'button-outline' }}" @if($planning) aria-current="page" data-ndw-refresh-button @endif @disabled($planning && $refreshStatus === 'running')>NDW-planning</button>
                </form>
            </nav>
            <form method="post" action="{{ route('koerier.verkeer.vernieuwen') }}" @if($autoRefresh) data-ndw-auto-refresh @endif>
                @csrf
                <button type="submit" class="button button-outline" @if(!$planning) data-ndw-refresh-button @endif @disabled(!$planning && $refreshStatus === 'running')>Actuele NDW vernieuwen</button>
            </form>
        </div>
        @if ($refreshStatus === 'running')
            <p class="notice notice-warning" role="status" data-ndw-refresh-status="{{ route('koerier.verkeer.verversstatus', $trafficView) }}">{{ $planning ? 'De NDW-planning wordt opgehaald.' : 'De actuele NDW-meldingen worden opgehaald.' }}</p>
        @elseif ($refreshStatus === 'ready')
            <p class="notice notice-success" role="status">{{ $planning ? 'De NDW-planning is opgehaald.' : 'De actuele NDW-meldingen zijn opgehaald.' }}</p>
        @elseif ($refreshStatus === 'failed')
            <p class="notice notice-warning" role="status">Ophalen bij NDW is mislukt. De laatst ingelezen meldingen blijven beschikbaar.</p>
        @elseif ($refreshStatus === 'unknown')
            <p class="notice notice-warning" role="status">De status van de NDW-verversing is niet meer beschikbaar.</p>
        @endif
        <div>
            <h2 id="route-meldingen">{{ $noticeTitle }}</h2>
            <p class="muted">
                @if ($hasRouteTrack)
                    Binnen {{ $routeDistance }} meter van het geladen GPX-traject ·
                @else
                    {{ $region?->name }}{{ $region ? ' · ' : '' }}
                @endif
                {{ $planning ? 'NDW-planning' : 'NDW Actueel beeld' }}
                @if ($planning) · komende {{ \App\Services\Verkeer\NdwTraffic::PlanningDays }} dagen @endif
                · {{ $notices->total() }} {{ $notices->total() === 1 ? 'melding zichtbaar' : 'meldingen zichtbaar' }}
            </p>
            @if ($source?->last_success_at)
                <p class="muted">
                    {{ number_format($source->imported_count, 0, ',', '.') }} {{ (int) $source->imported_count === 1 ? 'afsluitingsmelding ingelezen' : 'afsluitingsmeldingen ingelezen' }} in heel Nederland.
                    {{ number_format($source->unnamed_count, 0, ',', '.') }} zonder afzonderlijke wegnaam of wegnummer.
                    @if ($source->unnamed_count > 0)
                        Een locatieomschrijving of toelichting kan nog wel doorzoekbaar zijn.
                    @endif
                </p>
            @endif
        </div>
        <div class="panel parcel-list">
            {{-- Voor iedere melding laat ik het wegvak of de beste locatie uit de bron zien. --}}
            @forelse ($notices as $notice)
                @php($roadLabel = $notice->road ?: (isset($matchedRoads[$notice->id]) ? 'Bij '.implode(', ', $matchedRoads[$notice->id]) : ''))
                <article class="traffic-row">
                    <span class="status-pill" data-status="{{ $notice->kind === 'afsluiting' ? 'issue' : 'active' }}">{{ ucfirst($notice->kind) }}</span>
                    <div>
                        <h3>{{ $roadLabel ? $roadLabel.' · ' : '' }}{{ $notice->location_label }}</h3>
                        <p class="muted">{{ $notice->description }}</p>
                        @if ($notice->starts_at || $notice->ends_at)
                            <p class="muted">
                                @if ($notice->starts_at)
                                    Vanaf <time datetime="{{ $notice->starts_at->toAtomString() }}">{{ $notice->starts_at->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</time>
                                @endif
                                @if ($notice->ends_at)
                                    {{ $notice->starts_at ? 'tot' : 'Tot' }} <time datetime="{{ $notice->ends_at->toAtomString() }}">{{ $notice->ends_at->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</time>
                                @endif
                            </p>
                        @endif
                    </div>
                    <span>{{ $notice->delay_minutes === null ? 'Vertraging onbekend' : $notice->delay_minutes.' min. vertraging' }}</span>
                </article>
            @empty
                <div class="empty-state">
                    <p>{{ match (true) {
                        $planning && !$source?->last_success_at => 'Open NDW-planning om de geplande afsluitingen op te halen.',
                        !$source?->last_success_at => 'Verkeersinformatie wacht op de eerste verversing.',
                        $planning => 'Geen geplande wegafsluitingen gevonden voor deze selectie.',
                        $hasRouteTrack => 'Geen wegafsluitingen gevonden langs dit traject.',
                        $roads !== [] => 'Geen wegafsluitingen gevonden bij de ingevoerde wegen in dit rayon.',
                        default => 'Geen actieve meldingen in dit rayon.',
                    } }}</p>
                </div>
            @endforelse
        </div>
    </section>
    <x-pagination :pages="$notices" />
@endsection
