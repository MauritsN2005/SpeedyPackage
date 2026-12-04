{{-- De beheerder kiest hier het e-mailadres, de naam en rol voor een nieuw account. --}}
@extends('layouts.app')

@section('title', 'Gebruiker toevoegen')

@section('content')
    <a class="back-link" href="{{ route('beheer.index') }}">Terug naar gebruikers</a>
    <section class="page-heading">
        <div>
            <h1>Gebruiker toevoegen</h1>
            <p class="muted">De gebruiker kiest via een uitnodiging per e-mail een eigen wachtwoord.</p>
        </div>
    </section>
    <form class="panel stack settings-form" method="post" action="{{ route('beheer.store') }}" data-account-settings>
        @csrf
        <label>Naam
            <input name="name" value="{{ old('name') }}" maxlength="120" autocomplete="off" required>
        </label>
        <label>E-mailadres
            <input type="email" name="email" value="{{ old('email') }}" maxlength="254" autocomplete="off" required>
        </label>
        @include('beheer.rolvelden', ['selectedRole' => 'customer', 'selectedRegion' => null])
        <button type="submit" class="button button-primary">Gebruiker toevoegen</button>
    </form>
@endsection
