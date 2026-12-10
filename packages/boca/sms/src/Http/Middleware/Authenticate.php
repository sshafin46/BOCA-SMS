<?php

namespace Boca\Sms\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** Sends logged-out users to the PMP's login page (or the demo login). */
class Authenticate
{
    public function handle(Request $request, Closure $next)
    {
        if (auth()->check()) {
            return $next($request);
        }
        $url = config('sms.login_url')
            ?: (config('sms.demo_login') ? route('sms.login') : (Route::has('login') ? route('login') : '/'));

        return redirect()->guest($url);
    }
}
