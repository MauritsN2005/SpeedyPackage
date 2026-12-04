<?php

/*
 * Webroutes geven aan welke rollen door deze controle heen mogen.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserRole
{
    /**
     * De gebruiker mag door als een hoofdrol of extra rol bij de route past.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless($request->user()->hasRole(...$roles), 403);

        return $next($request);
    }
}
