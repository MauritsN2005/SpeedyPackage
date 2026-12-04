{{-- Dit scherm verschijnt als de opgevraagde pagina of zending ontbreekt. --}}
@extends('layouts.app')

@section('title', 'Pagina niet gevonden')

@section('content')
    <x-auth-panel title="Pagina niet gevonden" description="Controleer de link of ga terug naar je overzicht.">
        <a class="button button-primary" href="{{ route(auth()->check() ? 'dashboard' : 'home') }}">Naar overzicht</a>
    </x-auth-panel>
@endsection
