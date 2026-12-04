<?php

/*
 * Hier komen Nederlandse teksten vandaan als Laravel een ingevuld veld afkeurt.
 */

return [
    'between' => ['numeric' => 'Vul een waarde tussen :min en :max in.'],
    'boolean' => 'Kies een geldige waarde voor :attribute.',
    'confirmed' => 'De bevestiging van :attribute komt niet overeen.',
    'decimal' => 'Gebruik maximaal :max cijfers na de komma voor :attribute.',
    'email' => 'Vul een geldig e-mailadres in voor :attribute.',
    'exists' => 'De keuze voor :attribute is ongeldig.',
    'extensions' => 'Kies voor :attribute een bestand met extensie :values.',
    'file' => 'Kies een bestand voor :attribute.',
    'in' => 'Kies een geldige waarde voor :attribute.',
    'integer' => 'Vul een geheel getal in voor :attribute.',
    'max' => [
        'file' => 'Het bestand voor :attribute mag maximaal :max kilobyte groot zijn.',
        'numeric' => 'De waarde voor :attribute mag maximaal :max zijn.',
        'string' => 'Gebruik maximaal :max tekens voor :attribute.',
    ],
    'min' => [
        'numeric' => 'De waarde voor :attribute moet minstens :min zijn.',
        'string' => 'Gebruik minstens :min tekens voor :attribute.',
    ],
    'numeric' => 'Vul een getal in voor :attribute.',
    'password' => [
        'letters' => 'Gebruik minstens één letter in je wachtwoord.',
        'numbers' => 'Gebruik minstens één cijfer in je wachtwoord.',
    ],
    'regex' => 'Controleer de invoer voor :attribute.',
    'required' => 'Vul :attribute in.',
    'required_if' => 'Vul :attribute in voor deze keuze.',
    'string' => 'Vul tekst in voor :attribute.',
    'unique' => 'Deze waarde voor :attribute is al in gebruik.',
    'attributes' => [
        'email' => 'het e-mailadres', 'name' => 'de naam', 'password' => 'het wachtwoord',
        'postcode' => 'de postcode', 'house_number' => 'het huisnummer',
        'scan' => 'de QR-link of Track & Trace-code', 'code' => 'de code',
        'sender_name' => 'de naam van de afzender', 'recipient_name' => 'de naam van de ontvanger',
        'sender_email' => 'het e-mailadres van de afzender', 'recipient_email' => 'het e-mailadres van de ontvanger',
        'sender_company_choice' => 'het gekozen bedrijf', 'sender_company_other' => 'de bedrijfsnaam',
        'sender_postcode' => 'de postcode van de afzender', 'recipient_postcode' => 'de postcode van de ontvanger',
        'sender_house_number' => 'het huisnummer van de afzender', 'recipient_house_number' => 'het huisnummer van de ontvanger',
        'sender_address' => 'de adreskeuze voor de afzender', 'recipient_address' => 'de adreskeuze voor de ontvanger',
        'weight_grams' => 'het gewicht', 'length_cm' => 'de lengte', 'width_cm' => 'de breedte', 'height_cm' => 'de hoogte',
        'parcel_type' => 'de pakketsoort', 'courier_id' => 'de koerier', 'sorting_bin' => 'het sorteervak',
        'neighbour_house_number' => 'het huisnummer van de buren', 'outcome' => 'de bezorguitkomst',
        'requires_signature' => 'handtekening nodig', 'status' => 'de status',
        'delivery_location' => 'de afleverlocatie', 'signature' => 'de handtekening',
        'track' => 'het GPX-traject', 'rayon' => 'het rayon',
        'kind' => 'de afwijking', 'note' => 'de toelichting', 'resolution' => 'de afhandeling',
        'instructions' => 'de bezorginstructies', 'phone' => 'het contactnummer',
        'role' => 'de rol', 'region_code' => 'het rayon', 'is_active' => 'de accounttoegang',
    ],
];
