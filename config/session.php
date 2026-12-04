<?php

use Illuminate\Support\Str;

return [

    /*
     * Laravel bewaart gegevens van een browsersessie via deze driver.
     */

    'driver' => env('SESSION_DRIVER', 'database'),

    /*
     * Hier staat hoelang een sessie bewaard wordt en of die weg moet als de browser sluit.
     */

    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    /*
     * Hier kan Laravel de opgeslagen sessiegegevens versleutelen.
     */

    'encrypt' => env('SESSION_ENCRYPT', false),

    /*
     * Bij de bestandsdriver bewaart Laravel de sessies in deze map.
     */

    'files' => storage_path('framework/sessions'),

    /*
     * Bij sessies in de database bepaalt dit welke verbinding Laravel gebruikt.
     */

    'connection' => env('SESSION_CONNECTION'),

    /*
     * Dit is de tabelnaam voor sessies als de databasedriver is gekozen.
     */

    'table' => env('SESSION_TABLE', 'sessions'),

    /*
     * Bij een cache-driver kiest Laravel met deze optie de opslag voor de sessies.
     */

    'store' => env('SESSION_STORE'),

    /*
     * Dit bepaalt hoe vaak Laravel bij een verzoek probeert om oude sessies op te ruimen.
     */

    'lottery' => [2, 100],

    /*
     * Met deze naam komt de sessiecookie in de browser terecht.
     */

    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug((string) env('APP_NAME', 'laravel')).'-session'
    ),

    /*
     * De cookie wordt meegestuurd bij verzoeken naar dit pad op de site.
     */

    'path' => env('SESSION_PATH', '/'),

    /*
     * Dit bepaalt voor welke domeinen of subdomeinen de sessiecookie geldt.
     */

    'domain' => env('SESSION_DOMAIN'),

    /*
     * Met deze optie stuurt de browser de sessiecookie alleen via een beveiligde HTTPS-verbinding.
     */

    'secure' => env('SESSION_SECURE_COOKIE'),

    /*
     * Deze optie zorgt dat scripts in de browser de sessiecookie niet zelf kunnen lezen.
     */

    'http_only' => env('SESSION_HTTP_ONLY', true),

    /*
     * Dit bepaalt wanneer de browser de cookie meestuurt bij een verzoek dat via een andere site begint.
     */

    'same_site' => env('SESSION_SAME_SITE', 'lax'),

    /*
     * Met deze instelling kan de browser de cookie apart bewaren per site die de app insluit.
     */

    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

    /*
     * Deze keuze bepaalt hoe Laravel de gegevens voor een sessie omzet om ze te bewaren.
     */

    'serialization' => 'json',

];
