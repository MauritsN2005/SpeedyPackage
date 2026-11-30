@extends('layouts.app')

@section('title', 'Veilig inloggen')

@section('content')
    <x-auth-panel title="Veilig inloggen" description="Voer de zescijferige code uit je authenticator in.">
        <form method="post" action="{{ route('two-factor.login.store') }}" class="stack">
            @csrf
            <label>Beveiligingscode
                <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
            </label>
            <button type="submit" class="button button-primary">Code bevestigen</button>
        </form>
        <details class="disclosure">
            <summary>Ik wil een herstelcode gebruiken</summary>
            <form method="post" action="{{ route('two-factor.login.store') }}" class="stack">
                @csrf
                <label>Herstelcode
                    <input name="recovery_code" autocomplete="off" required>
                </label>
                <button type="submit" class="button button-outline">Herstelcode bevestigen</button>
            </form>
        </details>
    </x-auth-panel>
@endsection
