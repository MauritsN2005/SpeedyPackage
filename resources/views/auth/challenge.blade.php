{{-- Bij inloggen met 2FA vraagt dit scherm om een authenticatorcode of herstelcode. --}}
@extends('layouts.app', ['inlineErrorFields' => ['code', 'recovery_code']])

@section('title', 'Veilig inloggen')

@section('content')
    <x-auth-panel title="Veilig inloggen" description="Voer de zescijferige code uit je authenticator in.">
        <form method="post" action="{{ route('two-factor.login.store') }}" class="stack">
            @csrf
            <x-security-code-field :error="$errors->first('code')" :autofocus="! $errors->has('recovery_code')" />
            <button type="submit" class="button button-primary">Code bevestigen</button>
        </form>
        <details class="disclosure" @if ($errors->has('recovery_code')) open @endif>
            <summary>Ik wil een herstelcode gebruiken</summary>
            <form method="post" action="{{ route('two-factor.login.store') }}" class="stack">
                @csrf
                <label>Herstelcode
                    <input name="recovery_code" autocomplete="off" required
                        @if ($errors->has('recovery_code')) aria-invalid="true" aria-describedby="recovery-code-error" autofocus @endif>
                </label>
                @error('recovery_code')
                    <p id="recovery-code-error" class="notice notice-error" role="alert">{{ $message }}</p>
                @enderror
                <button type="submit" class="button button-outline">Herstelcode bevestigen</button>
            </form>
        </details>
    </x-auth-panel>
@endsection
