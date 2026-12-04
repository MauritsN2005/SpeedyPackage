<?php

/*
 * Hier vertel ik Laravel waar de routes zitten en welke controles om de webpagina's heen staan.
 */

use App\Http\Middleware\ActiveAccount;
use App\Http\Middleware\ConfirmedTwoFactor;
use App\Http\Middleware\UserRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // De namen 2fa en role in de routes wijzen naar deze twee middlewareklassen.
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [ActiveAccount::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
        $middleware->alias([
            '2fa' => ConfirmedTwoFactor::class,
            'role' => UserRole::class,
        ]);
    })
    // Voor de API of een verzoek om JSON geeft Laravel ook fouten als JSON terug.
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
