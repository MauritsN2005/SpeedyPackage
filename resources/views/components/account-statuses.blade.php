{{-- Dit component laat in één rij zien of het account actief, geverifieerd en met 2FA bevestigd is. --}}
@props(['account'])

@php
    $twoFactorEnabled = $account->hasEnabledTwoFactorAuthentication();
    $twoFactorLabel = match (true) {
        $twoFactorEnabled => '2FA actief',
        $account->two_factor_secret !== null => '2FA te bevestigen',
        default => '2FA uit',
    };
@endphp

<div class="status-group" role="group" aria-label="Accountstatus">
    <span class="status-pill" data-status="{{ $account->is_active ? 'done' : 'issue' }}">
        {{ $account->is_active ? 'Account actief' : 'Gedeactiveerd' }}
    </span>
    <span class="status-pill" data-status="{{ $account->hasVerifiedEmail() ? 'done' : 'issue' }}">
        {{ $account->hasVerifiedEmail() ? 'E-mail bevestigd' : 'E-mail te bevestigen' }}
    </span>
    <span class="status-pill" data-status="{{ $twoFactorEnabled ? 'done' : 'issue' }}">{{ $twoFactorLabel }}</span>
</div>
