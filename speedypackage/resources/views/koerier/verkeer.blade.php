@extends('layouts.app')

@section('title', 'Verkeersmeldingen')

@section('content')
    <a class="back-link" href="{{ route('koerier.index') }}">Terug naar bezorglijst</a>
    <section class="page-heading">
        <div>
            <h1>Verkeersmeldingen</h1>
            <p class="muted">{{ $region?->name }} · NDW Actueel beeld</p>
        </div>
        @if ($source?->last_success_at)
            <span class="muted">Ververst {{ \Carbon\Carbon::parse($source->last_success_at, 'UTC')->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</span>
        @endif
    </section>
    @if ($source?->last_success_at && \Carbon\Carbon::parse($source->last_success_at, 'UTC')->lt(now()->subMinutes(20)))
        <p class="notice notice-warning">De laatste verversing is langer dan 20 minuten geleden.</p>
    @endif
    <section class="panel parcel-list" aria-label="Meldingen in je rayon">
        @forelse ($notices as $notice)
            <article class="traffic-row">
                <span class="status-pill" data-status="{{ $notice->kind === 'afsluiting' ? 'issue' : 'active' }}">{{ ucfirst($notice->kind) }}</span>
                <div>
                    <h2>{{ $notice->road ? $notice->road.' · ' : '' }}{{ $notice->location_label }}</h2>
                    <p class="muted">{{ $notice->description }}</p>
                    @if ($notice->starts_at && $notice->starts_at->isFuture())
                        <p>Vanaf {{ $notice->starts_at->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</p>
                    @endif
                </div>
                <span>{{ $notice->delay_minutes === null ? 'Vertraging onbekend' : $notice->delay_minutes.' min. vertraging' }}</span>
            </article>
        @empty
            <div class="empty-state">
                <h2>{{ $source?->last_success_at ? 'Geen actieve meldingen in dit rayon' : 'Verkeersinformatie wacht op de eerste verversing' }}</h2>
            </div>
        @endforelse
    </section>
    <x-pagination :pages="$notices" />
@endsection
