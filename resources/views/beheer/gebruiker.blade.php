{{-- De beheerder ziet de accountstatus en kan de rol, het rayon en de toegang aanpassen. --}}
@extends('layouts.app')

@section('title', 'Gebruiker bewerken')

@section('content')
    <a class="back-link" href="{{ route('beheer.index') }}">Terug naar gebruikers</a>
    <section class="page-heading">
        <div>
            <h1>{{ $account->name }}</h1>
            <p class="muted">{{ $account->email }}</p>
        </div>
        <x-account-statuses :account="$account" />
    </section>
    <div class="stack settings-form">
        <form class="panel stack" method="post" action="{{ route('beheer.update', $account) }}" data-account-settings>
            @csrf
            @method('PATCH')
            @include('beheer.rolvelden', ['selectedRole' => $account->role, 'selectedRegion' => $account->region_code])
            <label>Accounttoegang
                <select name="is_active" required>
                    <option value="1" @selected((bool) old('is_active', $account->is_active))>Actief</option>
                    <option value="0" @selected(!(bool) old('is_active', $account->is_active))>Gedeactiveerd</option>
                </select>
            </label>
            <button type="submit" class="button button-primary">Wijzigingen opslaan</button>
        </form>
        @if ($account->is_active && ! $account->hasVerifiedEmail())
            <form class="panel stack" method="post" action="{{ route('beheer.invite', $account) }}">
                @csrf
                <div>
                    <h2>Uitnodiging</h2>
                    <p class="muted">Stuur een link om een wachtwoord te kiezen en het e-mailadres te bevestigen.</p>
                </div>
                <button type="submit" class="button button-outline">Uitnodiging versturen</button>
            </form>
        @endif
    </div>
@endsection
