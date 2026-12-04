<?php

use App\Models\User;

return [

    /*
     * De gewone websessie en wachtwoordinstellingen komen uit deze standaardkeuze.
     */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
     * De webguard vertelt Laravel hoe het een ingelogde gebruiker herkent.
     */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
     * Laravel haalt de accounts op via het User-model.
     */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
     * Deze instellingen regelen de geldigheid van resetlinks en hoe snel iemand opnieuw een kan
     * aanvragen.
     */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
     * Hier staat hoelang een eerdere wachtwoordbevestiging geldig blijft.
     */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
