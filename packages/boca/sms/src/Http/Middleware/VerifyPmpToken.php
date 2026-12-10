<?php

namespace Boca\Sms\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class VerifyPmpToken
{
    public function handle(Request $request, Closure $next)
    {
        $token = (string) config('sms.pmp_token');
        if ($token === '' || ! hash_equals($token, (string) $request->header('X-PMP-Token'))) {
            return response()->json(['error' => 'invalid token'], 403);
        }

        return $next($request);
    }
}
