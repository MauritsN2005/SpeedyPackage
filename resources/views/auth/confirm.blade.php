{{-- Voor het wijzigen van gevoelige instellingen moet de gebruiker zijn wachtwoord opnieuw bevestigen. --}}
@extends('layouts.app')

@section('title', 'Wachtwoord bevestigen')

@section('content')
    <x-auth-panel title="Bevestig je wachtwoord" description="Voer je wachtwoord in om je beveiligingsinstellingen te openen.">
        <form method="post" action="{{ route('password.confirm.store') }}" class="stack">
            @csrf
            <label>Wachtwoord
                <input type="password" name="password" autocomplete="current-password" required autofocus>
            </label>
            <button type="submit" class="button button-primary">Verder</button>
        </form>
    </x-auth-panel>
@endsection
