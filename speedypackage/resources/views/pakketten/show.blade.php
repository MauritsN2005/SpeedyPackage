@extends('layouts.app')

@use('App\Services\Pakketten\ParcelProcess')
@use('App\Services\Pakketten\ParcelStep')

@section('title', 'Pakket '.$parcel->displayCode())

@section('content')
    @php($next = $state['next'])
    @php($issue = $state['issue'])
    @php($details = $state['details'])
    @php($delivered = $state['step'] === ParcelStep::Delivered)
    @php($isReturn = in_array($issue?->kind, ParcelProcess::ReturnKinds, true))
    @php($selectCourier = in_array($next, [ParcelStep::PickedUp, ParcelStep::OutForDelivery], true))
    @php($readyForBilling = $billingLabel === ParcelStep::ReadyForBilling->label())

    <a class="back-link" href="{{ route(auth()->user()->dashboardRoute()) }}">Terug naar overzicht</a>
    <section class="parcel-heading">
        <div>
            <div class="status-group">
                <span class="status-pill" data-status="{{ $issue ? 'issue' : ($delivered ? 'done' : 'active') }}">{{ $state['label'] }}</span>
                @if ($readyForBilling)
                    <span class="status-pill" data-status="billing">{{ $billingLabel }}</span>
                @endif
            </div>
            <h1>Pakket {{ $parcel->displayCode() }}</h1>
            <p>{{ $parcel->region->name }} <span aria-hidden="true">·</span> {{ $parcel->recipient_city }}</p>
        </div>
        <div class="button-row">
            @can('label', $parcel)
                <a class="button button-white" href="{{ route('pakket.etiket', $parcel) }}">Verzendetiket PDF</a>
            @endcan
            @if ($recipient)
                <a class="button button-white" href="{{ route('pakket.retour', $parcel) }}">Retourbon PDF</a>
            @endif
        </div>
    </section>

    <div class="detail-grid">
        <div class="stack">
            @if ($staff && $issue && $issue->resolved_at === null)
                <section class="panel action-panel">
                    <h2>{{ ParcelProcess::IncidentLabels[$issue->kind] }}</h2>
                    @if ($issue->note)
                        <p>{{ $issue->note }}</p>
                    @endif
                    @if ($issue->kind === 'niet_thuis' && $canAdvance)
                        <p>Bevestig de aflevering zodra het pakket bezorgd is of leg hieronder het vervolg vast.</p>
                    @endif
                    @if (auth()->user()->hasRole('depot'))
                        <form method="post" action="{{ route('distributie.afhandelen', [$parcel, $issue->id]) }}" class="stack">
                            @csrf
                            <x-scan-input :value="$scanProof" />
                            <label>{{ $isReturn ? 'Ontvangstnotitie' : 'Noteer de afhandeling' }}
                                <textarea name="resolution" maxlength="500" rows="3" required>{{ old('resolution') }}</textarea>
                            </label>
                            <button type="submit" class="button button-primary">
                                @if ($isReturn)
                                    Retourontvangst bevestigen
                                @elseif ($issue->kind === 'naar_verzamelpunt')
                                    Bezorging hervatten
                                @else
                                    Afhandeling bevestigen
                                @endif
                            </button>
                        </form>
                    @endif
                </section>
            @endif

            @if ($canAdvance)
                <section class="panel action-panel" id="volgende-stap">
                    <h2>Volgende stap</h2>
                    <p class="action-title">{{ $next->label() }}</p>
                    @if ($next === ParcelStep::Sorted)
                        <div class="bin-callout">
                            <span>{{ $parcel->region->name }}</span>
                            <strong>{{ $parcel->region->sorting_bin }}</strong>
                        </div>
                    @endif
                    <form method="post" action="{{ route('pakket.bevestigen', $parcel) }}" class="stack" data-process>
                        @csrf
                        <input type="hidden" name="step" value="{{ $next->value }}">
                        @if ($requiresScan)
                            <x-scan-input :value="$scanProof" />
                        @endif

                        @if ($selectCourier)
                            <label>Koerier in {{ $parcel->region->name }}
                                <select name="courier_id" required>
                                    <option value="">Kies een koerier</option>
                                    @foreach ($couriers as $courier)
                                        <option value="{{ $courier->id }}" @selected((string) old('courier_id') === (string) $courier->id)>{{ $courier->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            @if ($couriers->isEmpty())
                                <p class="notice notice-warning">Er is nog geen actieve koerier in dit rayon.</p>
                            @endif
                        @endif

                        @if ($next === ParcelStep::Sorted)
                            <label>Sorteervak op het pakket
                                <input name="sorting_bin" value="{{ old('sorting_bin') }}" placeholder="{{ $parcel->region->sorting_bin }}" maxlength="40" required>
                            </label>
                        @endif

                        @if ($next === ParcelStep::Delivered)
                            <label>Waar heb je bezorgd?
                                <select name="outcome" data-delivery-outcome required>
                                    <option value="">Kies een bezorguitkomst</option>
                                    <option value="ontvanger" @selected(old('outcome') === 'ontvanger')>Bij de ontvanger</option>
                                    <option value="buren" @selected(old('outcome') === 'buren')>Bij de buren</option>
                                </select>
                            </label>
                            <label data-neighbour-details @unless(old('outcome') === 'buren') hidden @endunless>Huisnummer buren
                                <input name="neighbour_house_number" maxlength="20" value="{{ old('neighbour_house_number') }}">
                            </label>
                        @endif

                        <div class="mobile-action">
                            <button type="submit" class="button button-primary button-large"
                                    @disabled($selectCourier && $couriers->isEmpty())>
                                {{ $next === ParcelStep::Delivered ? 'Aflevering bevestigen' : 'Stap bevestigen' }}
                            </button>
                        </div>
                    </form>
                </section>
            @endif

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
                    <div><dt>Sorteervak</dt><dd>{{ $parcel->region->sorting_bin }}</dd></div>
                    @if ($details)
                        <div><dt>Pakketsoort</dt><dd>{{ config('speedypackage.parcel_types.'.$details->parcel_type) }}</dd></div>
                        <div><dt>Gewicht</dt><dd>{{ number_format($details->weight_grams, 0, ',', '.') }} g</dd></div>
                        <div><dt>Afmetingen</dt><dd>{{ $details->length_cm }} × {{ $details->width_cm }} × {{ $details->height_cm }} cm</dd></div>
                    @endif
                    @if ($staff && $parcel->handoff)
                        <div><dt>Overgedragen aan</dt><dd>{{ $parcel->handoff->courier->name }}</dd></div>
                    @endif
                    @if ($billingLabel !== null && !$readyForBilling)
                        <div><dt>Facturatie</dt><dd>{{ $billingLabel }}</dd></div>
                    @endif
                </dl>
                @if (($staff || $recipient) && $state['proof']?->outcome === 'buren')
                    <p class="notice notice-success">Afgeleverd bij buren op huisnummer {{ $state['proof']->neighbour_house_number }}.</p>
                @endif
            </section>

            @if ($staff && ($preferences?->instructions || $preferences?->phone))
                <section class="panel">
                    <h2>Bezorginstructies</h2>
                    @if ($preferences->instructions)
                        <p>{{ $preferences->instructions }}</p>
                    @endif
                    @if ($preferences->phone)
                        <p>Contactnummer {{ $preferences->phone }}</p>
                    @endif
                </section>
            @endif

            @if ($recipient && !$delivered && !$isReturn)
                <section class="panel">
                    <h2>Bezorggegevens invullen</h2>
                    <form class="stack" method="post" action="{{ route('pakket.voorkeuren', $parcel) }}">
                        @csrf
                        @method('PATCH')
                        <label>Bezorginstructies
                            <textarea name="instructions" rows="3" maxlength="500">{{ old('instructions', $preferences?->instructions) }}</textarea>
                        </label>
                        <label>Contactnummer
                            <input name="phone" type="tel" value="{{ old('phone', $preferences?->phone) }}" maxlength="24" autocomplete="tel">
                        </label>
                        <button type="submit" class="button button-primary">Gegevens opslaan</button>
                    </form>
                </section>
            @endif

            @if ($incidentOptions !== [])
                <details class="panel disclosure incident-panel" @if ($issue || $errors->has('kind') || $errors->has('note')) open @endif>
                    <summary>{{ $issue ? 'Vervolg vastleggen' : 'Bezorg- of scanprobleem melden' }}</summary>
                    <form method="post" action="{{ route('pakket.afwijking', $parcel) }}" class="stack">
                        @csrf
                        <x-scan-input :value="$scanProof" />
                        <label>Afwijking
                            <select name="kind" required>
                                <option value="">Kies de afwijking</option>
                                @foreach ($incidentOptions as $kind => $label)
                                    <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Toelichting
                            <textarea name="note" rows="3" maxlength="500">{{ old('note') }}</textarea>
                        </label>
                        <button type="submit" class="button button-outline">Afwijking vastleggen</button>
                    </form>
                </details>
            @endif
        </div>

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
                            @if ($staff && in_array($event['method'], ['qr', 'handmatig'], true))
                                <span>· {{ $event['method'] === 'qr' ? 'QR-scan' : 'Track & Trace' }}</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
@endsection
