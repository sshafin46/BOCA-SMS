<?php

namespace Boca\Sms\Drivers;

interface SmsDriver
{
    /** Send a text and return the provider's message id. Throws DriverException. */
    public function send(string $to, string $body, string $channel = 'sms'): string;

    /** Status to record right away ("delivered" in test mode), or null to wait for a receipt. */
    public function immediateStatus(): ?string;

    public function name(): string;
}
