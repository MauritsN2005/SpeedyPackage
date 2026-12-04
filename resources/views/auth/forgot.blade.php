{{-- Hier vraagt iemand een link voor een nieuw wachtwoord aan met zijn e-mailadres. --}}
@extends('layouts.app')

@section('title', 'Wachtwoord vergeten')

@section('content')
    <x-auth-panel title="Wachtwoord vergeten" description="Vul je e-mailadres in om een herstelbericht aan te vragen.">
        @if (session('status'))
            <p class="notice notice-success" role="status">{{ __(session('status')) }}</p>
        @endif
        <form method="post" action="{{ route('password.email') }}" class="stack">
            @csrf
            <label>E-mailadres
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
            </label>
            <button type="submit" class="button button-primary">Herstellink aanvragen</button>
        </form>
    </x-auth-panel>
@endsection
