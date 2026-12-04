{{-- Dit overzicht combineert zoeken op naam of e-mail met filters op rol en accountstatus. --}}
@extends('layouts.app')

@section('title', 'Gebruikers')

@section('content')
    <section class="page-heading">
        <div>
            <h1>Gebruikers</h1>
            <p class="muted">Beheer rollen, rayons en de toegang tot SpeedyPackage.</p>
        </div>
        <a class="button button-primary" href="{{ route('beheer.create') }}">Gebruiker toevoegen</a>
    </section>
    <form class="panel filter-bar" method="get" action="{{ route('beheer.index') }}">
        <label>Zoek op naam of e-mailadres
            <input name="zoek" value="{{ $search }}" maxlength="120">
        </label>
        <label>Rol
            <select name="rol">
                <option value="">Alle rollen</option>
                @foreach (\App\Models\User::Roles as $value => $label)
                    <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Status
            <select name="status">
                <option value="">Alle statussen</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="button button-primary">Zoeken</button>
    </form>
    {{-- Per account laat ik zien welke rol en beveiligingsstatus bij die gebruiker horen. --}}
    <section class="panel parcel-list" aria-label="Gebruikers">
        @forelse ($users as $entry)
            <article class="user-row">
                <div class="parcel-identity"><strong>{{ $entry->name }}</strong><span class="muted">{{ $entry->email }}</span></div>
                <div>
                    <span>{{ \App\Models\User::Roles[$entry->role] }}</span>
                    @foreach ($entry->roleGrants->where('role', '!=', $entry->role) as $grant)
                        <span>· {{ \App\Models\User::Roles[$grant->role] }}</span>
                    @endforeach
                    @if ($region = $entry->courierRegion())
                        <span class="muted">· {{ $region->name }}</span>
                    @endif
                </div>
                <x-account-statuses :account="$entry" />
                <a class="button button-outline" href="{{ route('beheer.edit', $entry) }}">Bewerken</a>
            </article>
        @empty
            <div class="empty-state"><h2>Geen gebruikers gevonden</h2></div>
        @endforelse
    </section>
    <x-pagination :pages="$users" />
@endsection
