{{-- Dit is het vaste raamwerk voor de pagina's, met navigatie, accountlinks en statusmeldingen. --}}
@use('Illuminate\Support\Arr')

<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title', 'SpeedyPackage')@hasSection('title') · SpeedyPackage @endif</title>
    <link rel="icon" type="image/png" href="{{ asset('images/speedypackage-logo.png') }}">
    @fonts
    {{-- Via Vite laden alle schermen dezelfde CSS en JavaScript. --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a class="skip-link" href="#inhoud">Direct naar inhoud</a>
    @php($account = auth()->user())
    @php($ready = $account && $account->hasVerifiedEmail() && $account->hasEnabledTwoFactorAuthentication())
    <header class="site-header">
        <div class="header-inner">
            <a class="brand" href="{{ $ready ? route('dashboard') : route('home') }}">
                <span class="brand-mark" aria-hidden="true">
                    <img src="{{ asset('images/speedypackage-logo.png') }}" width="600" height="388" alt="">
                </span>
                <span>Speedy<span>Package</span></span>
            </a>
            @if ($ready)
                <nav class="main-nav" aria-label="Hoofdmenu">
                    @if ($account->hasRole('customer'))
                        <a href="{{ route('klant.index') }}" @if(request()->routeIs('klant.*')) aria-current="page" @endif>Mijn zendingen</a>
                    @endif
                    @if ($account->hasRole('depot'))
                        <a href="{{ route('distributie.index') }}" @if(request()->routeIs('distributie.*')) aria-current="page" @endif>Distributie</a>
                    @endif
                    @if ($account->hasRole('customer', 'depot'))
                        <a href="{{ route('pakket.create') }}" @if(request()->routeIs('pakket.create')) aria-current="page" @endif>Pakket aanmelden</a>
                    @endif
                    @if ($account->hasRole('courier'))
                        <a href="{{ route('koerier.index') }}" @if(request()->routeIs('koerier.index')) aria-current="page" @endif>Bezorglijst</a>
                        <a href="{{ route('koerier.verkeer') }}" @if(request()->routeIs('koerier.verkeer')) aria-current="page" @endif>Mijn route</a>
                    @endif
                    @if ($account->hasRole('admin'))
                        <a href="{{ route('beheer.index') }}" @if(request()->routeIs('beheer.*')) aria-current="page" @endif>Gebruikers</a>
                    @endif
                </nav>
            @endif
            <div class="header-actions">
                @auth
                    @if ($ready)
                        <a class="account-link" href="{{ route('beveiliging') }}" aria-label="Accountbeveiliging">{{ $account->name }}</a>
                    @endif
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="button button-quiet">Uitloggen</button>
                    </form>
                @else
                    <a class="button button-quiet" href="{{ route('login') }}">Inloggen</a>
                    <a class="button button-primary header-register" href="{{ route('register') }}">Registreren</a>
                @endauth
            </div>
        </div>
    </header>
    <main id="inhoud" class="shell">
        @if (session('success'))
            <div class="notice notice-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('warning'))
            <div class="notice notice-warning" role="status">{{ session('warning') }}</div>
        @endif
        @php($summaryErrors = Arr::flatten(Arr::except($errors->getMessages(), $inlineErrorFields ?? [])))
        @if ($summaryErrors)
            <div class="notice notice-error" role="alert">
                <ul>
                    @foreach ($summaryErrors as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        {{-- De gekozen pagina vult dit deel van de layout in. --}}
        @yield('content')
    </main>
</body>
</html>
