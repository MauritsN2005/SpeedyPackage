<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfirmedTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('beveiliging');
        }

        return $next($request);
    }
}
