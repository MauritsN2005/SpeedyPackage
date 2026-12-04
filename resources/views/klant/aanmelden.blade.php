{{-- Dit is het formulier waarin ik de afzender, ontvanger en pakketgegevens laat invullen. --}}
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
            <div class="panel">
                <fieldset class="stack registration-section">
                    <legend>Afzender</legend>
                    <label>Naam afzender
                        @php($defaultSenderName = $forCustomer ? '' : auth()->user()->name)
                        <input name="sender_name" value="{{ old('sender_name', $defaultSenderName) }}" data-default-name="{{ $defaultSenderName }}" maxlength="120" autocomplete="section-afzender name" required>
                    </label>
                    <label>Bedrijf afzender
                        {{-- De bedrijven in deze lijst komen uit de SpeedyPackage-configuratie. Hier kan ook een ander bedrijf worden ingevuld. --}}
                        <select name="sender_company_choice" data-sender-company>
                            <option value="">Geen bedrijf</option>
                            <optgroup label="Voorbeeldbedrijven">
                                @foreach (config('speedypackage.sender_companies') as $company => $profile)
                                    <option value="{{ $company }}" data-contact="{{ $profile['contact'] }}" data-postcode="{{ $profile['postcode'] }}"
                                        data-house-number="{{ $profile['house_number'] }}" @selected(old('sender_company_choice') === $company)>{{ $company }}</option>
                                @endforeach
                            </optgroup>
                            <option value="anders" @selected(old('sender_company_choice') === 'anders')>Ander bedrijf</option>
                        </select>
                    </label>
                    <label data-other-company>Naam van het andere bedrijf
                        <input name="sender_company_other" value="{{ old('sender_company_other') }}" maxlength="120" autocomplete="section-afzender organization">
                    </label>
                    @if ($forCustomer)
                        <label>E-mailadres van het klantaccount
                            <input name="sender_email" type="email" value="{{ old('sender_email') }}" maxlength="254" required>
                        </label>
                    @endif
                    <x-address-fields side="sender" />
                </fieldset>
            </div>
            <div class="panel">
                <fieldset class="stack registration-section">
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
        </div>
        <div class="panel">
            <fieldset class="stack registration-section">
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
                        <input type="number" id="weight_grams" name="weight_grams" value="{{ old('weight_grams') }}" min="1" max="1000000" inputmode="numeric" required>
                    </label>
                </div>
                <div class="form-grid form-grid-three">
                    {{-- De drie maatvelden volgen dezelfde opmaak en worden samen gebruikt voor de brievenbuscontrole. --}}
                    @foreach (['length_cm' => 'Lengte', 'width_cm' => 'Breedte', 'height_cm' => 'Hoogte'] as $field => $label)
                        <label>{{ $label }} in cm
                            <input type="number" id="{{ $field }}" name="{{ $field }}" value="{{ old($field) }}" min="0.1" max="1000" step="0.1" inputmode="decimal" data-letterbox-dimension required>
                        </label>
                    @endforeach
                </div>
                <div class="form-grid form-grid-two">
                    <div class="stack">
                        <strong id="letterbox-label">Brievenbuspakket</strong>
                        <output for="length_cm width_cm height_cm weight_grams" aria-labelledby="letterbox-label" class="muted"
                            data-letterbox-result data-dimensions="{{ implode(',', config('speedypackage.letterbox.dimensions_cm')) }}"
                            data-weight="{{ config('speedypackage.letterbox.weight_grams') }}">Vul het gewicht en de afmetingen in.</output>
                    </div>
                    <label>Handtekening nodig
                        <select name="requires_signature">
                            <option value="1" @selected((string) old('requires_signature', '1') === '1')>Ja</option>
                            <option value="0" @selected((string) old('requires_signature') === '0')>Nee</option>
                        </select>
                    </label>
                </div>
            </fieldset>
        </div>
        <button type="submit" class="button button-primary button-large">Aanmelden en etiket maken</button>
    </form>
@endsection
