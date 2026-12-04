{{-- Afzender en ontvanger gebruiken dezelfde postcodezoeker. De gekozen adrescode gaat mee met het formulier. --}}
@props(['side'])

<div data-address-fields="{{ $side }}" data-endpoint="{{ route('adressen.zoeken') }}">
    <div class="form-grid form-grid-two">
        <label>Postcode
            <input name="{{ $side }}_postcode" value="{{ old($side.'_postcode') }}" data-postcode
                   maxlength="8" autocomplete="{{ $side === 'sender' ? 'section-afzender postal-code' : 'section-ontvanger postal-code' }}" required placeholder="1234 AB">
        </label>
        <label>Huisnummer en toevoeging
            <input name="{{ $side }}_house_number" value="{{ old($side.'_house_number') }}" data-house
                   maxlength="19" autocomplete="off" required placeholder="10 of 10A-BS">
        </label>
    </div>
    <input type="hidden" name="{{ $side }}_address" value="{{ old($side.'_address') }}" data-address-token>
    <div class="address-actions">
        <button type="button" class="button button-outline" data-find-address>Adres zoeken</button>
        <p class="field-status" data-address-status role="status">{{ old($side.'_address') ? 'Adres gekozen.' : '' }}</p>
    </div>
    <div class="address-choices" data-address-choices></div>
</div>
