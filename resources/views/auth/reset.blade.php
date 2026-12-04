{{-- De gebruiker stelt hier met de ontvangen link een nieuw wachtwoord in. --}}
@extends('layouts.app')

@section('title', 'Nieuw wachtwoord')

@section('content')
    <x-auth-panel title="Kies een nieuw wachtwoord">
        <form method="post" action="{{ route('password.update') }}" class="stack">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">
            <label>E-mailadres
                <input type="email" name="email" value="{{ old('email', $request->query('email')) }}" autocomplete="username" required>
            </label>
            <label>Nieuw wachtwoord
                <input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required autofocus>
            </label>
            <label>Herhaal wachtwoord
                <input type="password" name="password_confirmation" minlength="12" maxlength="72" autocomplete="new-password" required>
            </label>
            <button type="submit" class="button button-primary">Wachtwoord opslaan</button>
        </form>
    </x-auth-panel>
@endsection
