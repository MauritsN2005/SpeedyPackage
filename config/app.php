<?php

return [

    /*
     * Deze naam komt terug in de site en in berichten die Laravel verstuurt.
     */

    'name' => env('APP_NAME', 'Laravel'),

    /*
     * Met APP_ENV vertel ik Laravel of dit de lokale, test- of productieomgeving is.
     */

    'env' => env('APP_ENV', 'production'),

    /*
     * Lokaal zijn extra foutdetails handig. Op een openbare omgeving zet ik APP_DEBUG uit.
     */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
     * APP_URL is het basisadres voor links die Laravel maakt, bijvoorbeeld in een verificatiemail.
     */

    'url' => env('APP_URL', 'http://localhost'),

    /*
     * De applicatie gebruikt deze tijdzone bij datum- en tijdbewerkingen.
     */

    'timezone' => 'UTC',

    /*
     * Hier staat de standaardtaal voor Laravel en de taal die het als terugval gebruikt.
     */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
     * Met de appsleutel kan Laravel versleutelde gegevens en cookies lezen en wegschrijven.
     */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
     * Hier staat waar Laravel bijhoudt of de site in onderhoud staat.
     */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
