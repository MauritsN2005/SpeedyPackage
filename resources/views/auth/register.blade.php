{{-- Nieuwe afzenders en ontvangers kunnen zich hier registreren als klant. --}}
@extends('layouts.app')

@section('title', 'Registreren')

@section('content')
    <x-auth-panel title="Account aanmaken" description="Gebruik het e-mailadres waarop je zendingen wilt ontvangen.">
        <form method="post" action="{{ route('register.store') }}" class="stack">
            @csrf
            <label>Naam
                <input name="name" value="{{ old('name') }}" maxlength="120" autocomplete="name" required autofocus>
            </label>
            <label>E-mailadres
                <input type="email" name="email" value="{{ old('email') }}" maxlength="254" autocomplete="username" required>
            </label>
            <label>Wachtwoord
                <input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required>
                <small>Minimaal 12 tekens met letters en cijfers.</small>
            </label>
            <label>Herhaal wachtwoord
                <input type="password" name="password_confirmation" minlength="12" maxlength="72" autocomplete="new-password" required>
            </label>
            <button type="submit" class="button button-primary">Account aanmaken</button>
        </form>
        <div class="auth-links"><a href="{{ route('login') }}">Ik heb al een account</a></div>
    </x-auth-panel>
@endsection
