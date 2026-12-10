<?php

namespace Boca\Sms\Drivers;

use Boca\Sms\Exceptions\DriverException;
use Illuminate\Support\Facades\Http;

/** Real texts through Twilio's REST API (no extra package needed). */
class TwilioDriver implements SmsDriver
{
    public function send(string $to, string $body, string $channel = 'sms'): string
    {
        $cfg = config('sms.twilio');
        if (empty($cfg['sid']) || empty($cfg['token'])) {
            throw new DriverException('Twilio keys are missing. Set TWILIO_ACCOUNT_SID and TWILIO_AUTH_TOKEN in .env.');
        }
        $params = ['To' => $to, 'From' => $cfg['from'], 'Body' => $body];
        if ($channel === 'whatsapp') {
            $params['To'] = 'whatsapp:'.$to;
            $params['From'] = $cfg['whatsapp_from'];
        }
        if ($url = config('sms.public_url')) {
            $params['StatusCallback'] = rtrim($url, '/').'/'.trim(config('sms.route_prefix'), '/').'/webhooks/twilio/status';
        }

        try {
            $response = Http::asForm()->withBasicAuth($cfg['sid'], $cfg['token'])->timeout(15)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$cfg['sid']}/Messages.json", $params);
        } catch (\Throwable $e) {
            throw new DriverException('Could not reach Twilio: '.$e->getMessage());
        }
        if (! $response->successful()) {
            throw new DriverException(($response->json('code') ?? $response->status()).': '.($response->json('message') ?? 'Twilio refused the message'));
        }

        return (string) $response->json('sid');
    }

    public function immediateStatus(): ?string
    {
        return null;
    }

    public function name(): string
    {
        return 'twilio';
    }

    /** Twilio signs every webhook: HMAC-SHA1 of the URL + sorted POST fields, keyed with the auth token. */
    public static function signatureIsValid(string $url, array $post, ?string $signature): bool
    {
        $token = config('sms.twilio.token');
        if (! $token || ! $signature) {
            return false;
        }
        ksort($post);
        $data = $url;
        foreach ($post as $k => $v) {
            $data .= $k.(is_array($v) ? implode('', $v) : $v);
        }

        return hash_equals(base64_encode(hash_hmac('sha1', $data, $token, true)), $signature);
    }
}
