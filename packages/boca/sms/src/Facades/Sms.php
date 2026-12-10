<?php

namespace Boca\Sms\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * Use from anywhere in the PMP:
 *   Sms::prescriptionStatusChanged('1451688', 'ready', ['pmp_id' => 10897, 'first_name' => 'Maria', ...]);
 *   Sms::syncPatient([...]);
 *
 * @method static \Boca\Sms\Models\Prescription prescriptionStatusChanged(string $rxNumber, string $status, array $patient = [], ?string $facility = null)
 * @method static \Boca\Sms\Models\Patient syncPatient(array $data)
 * @method static \Boca\Sms\Models\Message send(\Boca\Sms\Models\Conversation $conv, string $body, array $options = [])
 * @method static \Boca\Sms\Models\Conversation conversationFor(?\Boca\Sms\Models\Patient $patient = null, ?string $phone = null, string $channel = 'sms')
 *
 * @see \Boca\Sms\Services\Messenger
 */
class Sms extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Boca\Sms\Services\Messenger::class;
    }
}
