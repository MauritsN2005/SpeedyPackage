{{-- Dit scherm stuurt het e-mailadres en wachtwoord naar de inlogroute van Fortify. --}}
@extends('layouts.app')

@section('title', 'Inloggen')

@section('content')
    <x-auth-panel title="Inloggen" description="Ga naar jouw SpeedyPackage-overzicht.">
        @if (session('status'))
            <p class="notice notice-success" role="status">{{ __(session('status')) }}</p>
        @endif
        <form method="post" action="{{ route('login.store') }}" class="stack">
            @csrf
            <label>E-mailadres
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
            </label>
            <label>Wachtwoord
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit" class="button button-primary">Inloggen</button>
        </form>
        <div class="auth-links">
            <a href="{{ route('password.request') }}">Wachtwoord vergeten?</a>
            <a href="{{ route('register') }}">Account aanmaken</a>
        </div>
    </x-auth-panel>
@endsection
