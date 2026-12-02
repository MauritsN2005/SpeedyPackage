<?php

return [
    'depot' => env('SPEEDYPACKAGE_DEPOT', 'Distributiecentrum SpeedyPackage'),
    'depot_latitude' => env('SPEEDYPACKAGE_DEPOT_LATITUDE'),
    'depot_longitude' => env('SPEEDYPACKAGE_DEPOT_LONGITUDE'),
    'pdok_url' => 'https://api.pdok.nl/bzk/locatieserver/search/v3_1/free',
    'province_url' => 'https://api.pdok.nl/kadaster/brk-bestuurlijke-gebieden/ogc/v1/collections/provinciegebied/items',
    'routexl' => [
        'url' => 'https://api.routexl.com/tour/',
        'username' => env('ROUTEXL_USERNAME'),
        'password' => env('ROUTEXL_PASSWORD'),
        'limit' => (int) env('ROUTEXL_LOCATION_LIMIT', 10),
    ],
    'regions' => [
        'GR' => 'Groningen', 'FR' => 'Fryslân', 'DR' => 'Drenthe',
        'OV' => 'Overijssel', 'FL' => 'Flevoland', 'GE' => 'Gelderland',
        'UT' => 'Utrecht', 'NH' => 'Noord-Holland', 'ZH' => 'Zuid-Holland',
        'ZE' => 'Zeeland', 'NB' => 'Noord-Brabant', 'LI' => 'Limburg',
    ],
    'parcel_types' => [
        'standaard' => 'Standaardpakket',
        'breekbaar' => 'Breekbaar',
        'groot' => 'Groot pakket',
        'envelop' => 'Envelop',
    ],
];
