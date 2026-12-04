{{-- Hier kan de gebruiker 2FA aanzetten en zijn QR-code en herstelcodes zien. --}}
@extends('layouts.app')

@section('title', 'Tweestapsverificatie')

@section('content')
    <x-auth-panel title="Tweestapsverificatie">
        <p class="muted">Gebruik <strong>{{ $account->twoFactorIssuer() }}</strong> als naam in je authenticator.</p>
        @if ($account->hasEnabledTwoFactorAuthentication())
            <p class="notice notice-success">Tweestapsverificatie is actief.</p>
            <details class="disclosure" @if(session('status') === 'two-factor-authentication-confirmed') open @endif>
                <summary>Herstelcodes</summary>
                <p class="muted">Bewaar codes op een veilige plek. Elke code is één keer te gebruiken.</p>
                <ul class="recovery-codes">
                    @foreach ($account->recoveryCodes() as $code)
                        <li><code>{{ $code }}</code></li>
                    @endforeach
                </ul>
            </details>
            <a class="button button-primary" href="{{ route('dashboard') }}">Naar mijn overzicht</a>
        @elseif ($account->two_factor_secret)
            <p class="muted">Scan de code met je authenticator en voer de getoonde beveiligingscode in.</p>
            <div class="auth-qr" role="img" aria-label="QR-code voor je authenticator">{!! $account->twoFactorQrCodeSvg() !!}</div>
            <form method="post" action="{{ route('two-factor.confirm') }}" class="stack">
                @csrf
                @php($codeError = $errors->getBag('confirmTwoFactorAuthentication')->first('code'))
                <x-security-code-field :error="$codeError" :autofocus="$codeError !== ''" />
                <button type="submit" class="button button-primary">Tweestapsverificatie bevestigen</button>
            </form>
        @else
            <p class="muted">Stel een authenticator in om je SpeedyPackage-account te openen.</p>
            <form method="post" action="{{ route('two-factor.enable') }}">
                @csrf
                <button type="submit" class="button button-primary">Authenticator instellen</button>
            </form>
        @endif
    </x-auth-panel>
@endsection
