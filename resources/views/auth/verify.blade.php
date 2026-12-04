{{-- Een nieuw account komt hier om zijn e-mailadres te bevestigen of opnieuw een mail aan te vragen. --}}
@extends('layouts.app')

@section('title', 'E-mailadres bevestigen')

@section('content')
    <x-auth-panel title="Bevestig je e-mailadres" description="Open de link in de verificatiemail om verder te gaan.">
        @if (session('status') === 'verification-link-sent')
            <p class="notice notice-success" role="status">Er is een nieuwe link verstuurd.</p>
        @endif
        <form method="post" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit" class="button button-primary">Stuur de link opnieuw</button>
        </form>
    </x-auth-panel>
@endsection
