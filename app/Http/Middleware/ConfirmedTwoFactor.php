<?php

/*
 * Dit houdt de werkruimtes achter een afgeronde tweestapsverificatie.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfirmedTwoFactor
{
    /**
     * Wie 2FA nog moet bevestigen, gaat eerst naar de beveiligingsinstellingen.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('beveiliging');
        }

        return $next($request);
    }
}
