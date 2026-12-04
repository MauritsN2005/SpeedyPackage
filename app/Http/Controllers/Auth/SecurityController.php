<?php

/*
 * Dit opent het beveiligingsscherm voor het account dat is ingelogd.
 */

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecurityController extends Controller
{
    /**
     * De view krijgt het eigen account om de status en instellingen voor 2FA te tonen.
     */
    public function __invoke(Request $request): View
    {
        return view('auth.security', ['account' => $request->user()]);
    }
}
