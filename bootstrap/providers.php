<?php

/*
 * Deze providers worden bij het starten geladen voor Fortify en de lokale mailkopie.
 */

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
];
