@extends('layouts.app')

@section('title', 'Geen toegang')

@section('content')
    <x-auth-panel title="Geen toegang" description="Je account heeft geen toegang tot dit scherm of deze handeling.">
        <a class="button button-primary" href="{{ route(auth()->check() ? 'dashboard' : 'home') }}">Naar overzicht</a>
    </x-auth-panel>
@endsection
