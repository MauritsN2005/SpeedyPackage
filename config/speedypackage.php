<?php

/*
 * De vaste keuzes van SpeedyPackage staan hier, zoals de koppelingen met PDOK en welke provincies een
 * rayon vormen.
 */

return [
    'depot' => env('SPEEDYPACKAGE_DEPOT', 'Distributiecentrum SpeedyPackage'),
    'pdok_url' => 'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free',
    'province_url' => 'https://api.pdok.nl/kadaster/brk-bestuurlijke-gebieden/ogc/v1/collections/provinciegebied/items',
    'road_sections_url' => 'https://api.pdok.nl/rws/nationaal-wegenbestand-wegen/ogc/v1/collections/wegvakken/items',
    'regions' => [
        'GR' => 'Groningen', 'FR' => 'Fryslân', 'DR' => 'Drenthe',
        'OV' => 'Overijssel', 'FL' => 'Flevoland', 'GE' => 'Gelderland',
        'UT' => 'Utrecht', 'NH' => 'Noord-Holland', 'ZH' => 'Zuid-Holland',
        'ZE' => 'Zeeland', 'NB' => 'Noord-Brabant', 'LI' => 'Limburg',
    ],
    // Bij deze bekende bedrijven kan het formulier de afzendergegevens alvast invullen.
    'sender_companies' => [
        'Delta Kantoorartikelen' => ['contact' => 'Expeditie', 'postcode' => '3011 AD', 'house_number' => '40'],
        'Duin Webwinkel' => ['contact' => 'Verzendafdeling', 'postcode' => '2511 BT', 'house_number' => '70'],
        'PolderFiets' => ['contact' => 'Magazijn', 'postcode' => '9712 KN', 'house_number' => '1'],
        'Rivier Warenhuis' => ['contact' => 'Verzendteam', 'postcode' => '3512 AE', 'house_number' => '11'],
    ],
    // Deze maxima gebruiken de server en het formulier voor de controle op een brievenbuspakket.
    'letterbox' => [
        'dimensions_cm' => [3.2, 26.5, 38],
        'weight_grams' => 2000,
    ],
    // Uit deze lijst kan de afzender een pakkettype kiezen.
    'parcel_types' => [
        'standaard' => 'Standaardpakket',
        'breekbaar' => 'Breekbaar',
        'groot' => 'Groot pakket',
        'envelop' => 'Envelop',
    ],
];
