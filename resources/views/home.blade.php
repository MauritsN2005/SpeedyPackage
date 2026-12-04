{{-- De openbare startpagina vertelt wat SpeedyPackage doet en geeft een ingang naar aanmelden of inloggen. --}}
@extends('layouts.app')

@section('content')
    <section class="home-hero">
        <div class="home-copy">
            <h1>Je pakketten<br>op één plek<span class="hero-period">.</span></h1>
            <p class="hero-description">Meld een nieuw pakket aan, print je verzendetiket en volg de bezorging met Track & Trace.</p>
            <div class="button-row">
                <a class="button button-primary button-large" href="{{ route('pakket.create') }}">Pakket aanmelden</a>
                <a class="button button-outline button-large" href="{{ route('dashboard') }}">Mijn zendingen</a>
            </div>
        </div>
        <div class="home-art">
            <img src="{{ asset('images/speedypackage.webp') }}" width="940" height="940" alt="Zomerse illustratie van een pakket aan zee en een bezorgroute" fetchpriority="high">
        </div>
    </section>
    <section class="home-help" aria-label="Track & Trace">
        <span class="home-help-icon" aria-hidden="true">⌖</span>
        <div>
            <h2>Een Track & Trace-code ontvangen?</h2>
            <p>Log in met het e-mailadres waarop je de code kreeg. Je pakket verschijnt onder Ontvangen.</p>
        </div>
        <a class="text-link" href="{{ route('klant.index', ['lijst' => 'ontvangen']) }}">Ontvangen zendingen</a>
    </section>
@endsection
