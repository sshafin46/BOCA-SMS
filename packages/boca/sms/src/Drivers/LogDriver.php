<?php

namespace Boca\Sms\Drivers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Test mode: nothing leaves the server. Texts go to storage/logs/laravel.log. */
class LogDriver implements SmsDriver
{
    public function send(string $to, string $body, string $channel = 'sms'): string
    {
        Log::info('[SMS test mode] '.strtoupper($channel)." to $to: $body");

        return 'TEST'.Str::upper(Str::random(28));
    }

    public function immediateStatus(): ?string
    {
        return 'delivered';
    }

    public function name(): string
    {
        return 'log';
    }
}
