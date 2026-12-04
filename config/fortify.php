<?php

/*
 * Deze instellingen gebruiken e-mail bij het inloggen en sturen iemand door naar zijn eigen dashboard.
 */

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'middleware' => ['web'],
    'auth_middleware' => 'auth',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/dashboard',
    'views' => true,
    // De limieten houden het aantal pogingen voor inloggen, 2FA en verificatie bij.
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
        'verification' => '6,1',
    ],
    // De openbare links naar inloggen en registreren hebben Nederlandse adressen.
    'paths' => [
        'login' => '/inloggen',
        'logout' => '/uitloggen',
        'register' => '/registreren',
    ],
    'redirects' => ['logout' => '/'],
    // Dit zijn de functies voor registratie, wachtwoordherstel, e-mailbevestiging en 2FA.
    'features' => [
        Features::registration(),
        Features::resetPasswords(),
        Features::emailVerification(),
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
    ],
];
