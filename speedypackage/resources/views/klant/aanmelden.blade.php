@extends('layouts.app')

@section('title', 'Pakket aanmelden')

@section('content')
    <a class="back-link" href="{{ route($forCustomer ? 'distributie.index' : 'klant.index') }}">Terug naar overzicht</a>
    <section class="page-heading">
        <div>
            <h1>Pakket aanmelden</h1>
            <p class="muted">Bevestig beide adressen en vul de gegevens voor het verzendetiket in.</p>
        </div>
    </section>

    <form class="stack registration-form" method="post" action="{{ route('pakket.store') }}" data-registration>
        @csrf
        @if ($forCustomer)
            <input name="namens_klant" type="hidden" value="1">
        @endif
        <div class="form-grid form-grid-two">
            <fieldset class="panel stack">
                <legend>Afzender</legend>
                <label>Naam afzender
                    <input name="sender_name" value="{{ old('sender_name', $forCustomer ? '' : auth()->user()->name) }}" maxlength="120" autocomplete="section-afzender name" required>
                </label>
                @if ($forCustomer)
                    <label>E-mailadres van het klantaccount
                        <input name="sender_email" type="email" value="{{ old('sender_email') }}" maxlength="254" required>
                    </label>
                @endif
                <x-address-fields side="sender" />
            </fieldset>
            <fieldset class="panel stack">
                <legend>Ontvanger</legend>
                <label>Naam ontvanger
                    <input name="recipient_name" value="{{ old('recipient_name') }}" maxlength="120" autocomplete="section-ontvanger name" required>
                </label>
                <label>E-mailadres ontvanger
                    <input type="email" name="recipient_email" value="{{ old('recipient_email') }}" maxlength="254" autocomplete="section-ontvanger email" required>
                    <small>Hier gaat de Track &amp; Trace-code naartoe.</small>
                </label>
                <x-address-fields side="recipient" />
            </fieldset>
        </div>
        <fieldset class="panel stack">
            <legend>Pakketgegevens</legend>
            <div class="form-grid form-grid-two">
                <label>Pakketsoort
                    <select name="parcel_type" required>
                        <option value="">Kies een pakketsoort</option>
                        @foreach (config('speedypackage.parcel_types') as $type => $label)
                            <option value="{{ $type }}" @selected(old('parcel_type') === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Gewicht in gram
                    <input type="number" name="weight_grams" value="{{ old('weight_grams') }}" min="1" max="1000000" inputmode="numeric" required>
                </label>
            </div>
            <div class="form-grid form-grid-three">
                @foreach (['length_cm' => 'Lengte', 'width_cm' => 'Breedte', 'height_cm' => 'Hoogte'] as $field => $label)
                    <label>{{ $label }} in cm
                        <input type="number" name="{{ $field }}" value="{{ old($field) }}" min="0.1" max="1000" step="0.1" inputmode="decimal" required>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <button type="submit" class="button button-primary button-large">Aanmelden en etiket maken</button>
    </form>
@endsection
