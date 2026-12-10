<?php

namespace Boca\Sms\Http\Middleware;

use Boca\Sms\Drivers\TwilioDriver;
use Closure;
use Illuminate\Http\Request;

/** Rejects fake webhook calls. Only active when the Twilio driver is used. */
class VerifyTwilioSignature
{
    public function handle(Request $request, Closure $next)
    {
        if (config('sms.driver') !== 'twilio' || ! config('sms.twilio.validate_signature')) {
            return $next($request);
        }
        $base = config('sms.public_url') ? rtrim(config('sms.public_url'), '/') : $request->getSchemeAndHttpHost();
        $url = $base.$request->getRequestUri();
        if (! TwilioDriver::signatureIsValid($url, $request->post(), $request->header('X-Twilio-Signature'))) {
            abort(403, 'Bad signature');
        }

        return $next($request);
    }
}
