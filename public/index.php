<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Als onderhoud actief is, laat Laravel eerst de onderhoudspagina zien.
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Via Composer zijn de klassen van Laravel en SpeedyPackage beschikbaar.
require __DIR__.'/../vendor/autoload.php';

// Start Laravel en geef het verzoek van de browser door.
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
