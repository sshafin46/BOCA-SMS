<?php

namespace Boca\Sms\Services;

use Boca\Sms\Drivers\LogDriver;
use Boca\Sms\Drivers\SmsDriver;
use Boca\Sms\Drivers\TwilioDriver;
use Boca\Sms\Exceptions\DriverException;
use Boca\Sms\Exceptions\SendBlocked;
use Boca\Sms\Models\Automation;
use Boca\Sms\Models\Conversation;
use Boca\Sms\Models\Message;
use Boca\Sms\Models\Patient;
use Boca\Sms\Models\Prescription;
use Boca\Sms\Models\Setting;
use Boca\Sms\Models\Template;
use Boca\Sms\Support\Clock;
use Boca\Sms\Support\Phone;
use Boca\Sms\Support\PickupCode;
use Boca\Sms\Support\Segments;
use Boca\Sms\Support\Text;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * All the rules for texting patients live here. Controllers, automations and the
 * PMP integration call these methods; nothing else talks to the SMS provider.
 */
class Messenger
{
    public const STOP_WORDS = ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT'];
    public const START_WORDS = ['START', 'UNSTOP'];
    public const HELP_WORDS = ['HELP', 'INFO'];

    private ?SmsDriver $driver = null;

    public function driver(): SmsDriver
    {
        return $this->driver ??= config('sms.driver') === 'twilio' ? new TwilioDriver() : new LogDriver();
    }

    public function setDriver(SmsDriver $driver): void
    {
        $this->driver = $driver;
    }

    // ------------------------------------------------------------------ conversations

    public function conversationFor(?Patient $patient = null, ?string $phone = null, string $channel = 'sms'): Conversation
    {
        $phone = $patient ? $patient->phone : Phone::normalize($phone);
        $conv = Conversation::firstOrCreate(
            ['phone' => $phone, 'channel' => $channel],
            ['patient_id' => $patient?->id, 'activity_at' => now()]
        );
        if ($patient && ! $conv->patient_id) {
            $conv->patient_id = $patient->id;
            $conv->save();
        }

        return $conv;
    }

    public function addNote(Conversation $conv, string $body, $user): Message
    {
        return $conv->messages()->create(['direction' => Message::NOTE, 'body' => trim($body), 'sent_by' => $user?->getAuthIdentifier()]);
    }

    public function addSystem(Conversation $conv, string $text): Message
    {
        return $conv->messages()->create(['direction' => Message::SYSTEM, 'body' => $text]);
    }

    // ------------------------------------------------------------------ sending rules

    /** What the compose box allows for this conversation. */
    public function composeState(Conversation $conv): array
    {
        $p = $conv->patient;
        $state = ['lock' => null, 'template_only' => false, 'window_hours_left' => null, 'unverified' => $p === null];
        if ($p && $p->opted_out) {
            $state['lock'] = "{$p->first_name} opted out on ".Clock::show($p->opted_out_at, 'M j').' by replying STOP. Texts are blocked until they reply START. You can still add internal notes.';
        } elseif ($p && $p->is_landline && $conv->channel === 'sms') {
            $state['lock'] = "{$p->pretty_phone} is a landline and can't receive texts. Call the patient or update the number in PMP.";
        } elseif ($p && $conv->channel === 'sms' && ! $p->sms_consent) {
            $state['lock'] = "{$p->first_name} hasn't agreed to receive texts.";
        } elseif ($conv->channel === 'whatsapp') {
            $h = $conv->hoursSinceInbound();
            if ($h === null || $h >= 24) {
                $state['template_only'] = true;
            } elseif ($h >= 20) {
                $state['window_hours_left'] = max(1, (int) round(24 - $h));
            }
        }

        return $state;
    }

    public function checkCanSend(Conversation $conv, string $body, bool $fromTemplate = false, ?Template $template = null): void
    {
        $p = $conv->patient;
        if (trim($body) === '') {
            throw new SendBlocked('Write a message first.');
        }
        if (PickupCode::needed($body) && ! $p) {
            throw new SendBlocked('Link this conversation to a patient first. The pickup code is made from their name.');
        }
        // {pickup_code} is filled automatically at the moment of sending, so it doesn't count as unfilled.
        if ($ph = Text::unfilledPlaceholder(str_replace(PickupCode::PLACEHOLDER, '', $body))) {
            throw new SendBlocked("Fill in $ph before sending.");
        }
        $state = $this->composeState($conv);
        if ($state['lock']) {
            throw new SendBlocked($state['lock']);
        }
        if ($conv->channel === 'whatsapp' && $p && ! $p->whatsapp_consent) {
            throw new SendBlocked("{$p->first_name} hasn't agreed to WhatsApp messages.");
        }
        if ($state['template_only'] && ! $fromTemplate) {
            throw new SendBlocked('Outside the 24-hour window, WhatsApp only allows approved templates. Pick one from the template list.');
        }
        if ($template && $template->is_marketing && ! ($p && $p->marketing_consent)) {
            throw new SendBlocked("This patient hasn't agreed to marketing texts.");
        }
    }

    /**
     * Save an outbound text and send it (or schedule it). Throws SendBlocked.
     * Options: user, source, template, kind, rx_count, scheduled_for, from_template, check,
     *          pickup_code (a code typed by staff; empty = made automatically when the text goes out)
     */
    public function send(Conversation $conv, string $body, array $o = []): Message
    {
        $body = trim($body);
        $template = $o['template'] ?? null;
        // Staff typed their own pickup code: use it instead of the automatic one.
        $manualCode = PickupCode::needed($body) ? PickupCode::clean($o['pickup_code'] ?? null) : null;
        if ($manualCode) {
            $body = str_replace(PickupCode::PLACEHOLDER, $manualCode, $body);
        }
        if ($o['check'] ?? true) {
            $this->checkCanSend($conv, $body, $o['from_template'] ?? false, $template);
        }
        $info = Segments::count($body);
        $scheduled = $o['scheduled_for'] ?? null;
        $source = $o['source'] ?? 'manual';
        $msg = $conv->messages()->create([
            'direction' => Message::OUT,
            'body' => $body,
            'status' => $scheduled ? 'scheduled' : 'queued',
            'sent_by' => isset($o['user']) ? $o['user']->getAuthIdentifier() : null,
            'source' => $source,
            'template_id' => $template?->id,
            'kind' => $o['kind'] ?? ($template ? $template->name : 'Manual'),
            'rx_count' => $o['rx_count'] ?? 0,
            'segments' => $info['segments'],
            'encoding' => $info['encoding'],
            'scheduled_for' => $scheduled,
            'pickup_code' => $manualCode,
            'pickup_code_manual' => (bool) $manualCode,
        ]);
        $conv->awaiting_reply = false;
        if ($source === 'manual') {
            $conv->is_open = true;
        }
        $conv->activity_at = now();
        $conv->save();
        if (! $scheduled) {
            $this->dispatch($msg);
        }

        return $msg;
    }

    /** Hand a saved message to the provider and record what happened. */
    public function dispatch(Message $msg): Message
    {
        $conv = $msg->conversation;
        if (PickupCode::needed($msg->body)) {
            // Made now, at the real send time (also right for texts that waited for quiet hours to end).
            [$msg->body, $msg->pickup_code] = PickupCode::apply($msg->body, $conv->patient, now());
            $info = Segments::count($msg->body);
            $msg->segments = $info['segments'];
            $msg->encoding = $info['encoding'];
        }
        try {
            $msg->provider_sid = $this->driver()->send($conv->phone, $msg->body, $conv->channel);
            $msg->status = $this->driver()->immediateStatus() ?? 'sent';
            $msg->error = null;
        } catch (DriverException $e) {
            $msg->status = 'failed';
            $msg->error = mb_substr($e->getMessage(), 0, 250);
        }
        $msg->save();

        return $msg;
    }

    /** Templates that fit what's happening with this patient's prescriptions. */
    public function suggestedTemplates(?Patient $patient)
    {
        if (! $patient) {
            $names = ['Confirm name and date of birth', 'Missed call'];
        } else {
            $map = [
                Prescription::READY => ['Ready for pickup', 'Pickup code'],
                Prescription::OUT_FOR_DELIVERY => ['Out for delivery'],
                Prescription::INSURANCE_HOLD => ['Insurance ID needed'],
                Prescription::REFILL_DUE => ['Refill due'],
            ];
            $names = [];
            foreach ($patient->prescriptions()->pluck('status') as $status) {
                foreach ($map[$status] ?? [] as $n) {
                    $names[$n] = true;
                }
            }
            $names = array_keys($names);
        }
        $found = Template::active()->whereIn('name', $names)->get()->keyBy('name');

        return collect($names)->map(fn ($n) => $found->get($n))->filter()->values();
    }

    // ------------------------------------------------------------------ incoming texts

    public function handleInbound(string $from, string $body, string $channel = 'sms', string $sid = ''): Conversation
    {
        return DB::transaction(function () use ($from, $body, $channel, $sid) {
            $phone = Phone::normalize($from);
            $patient = Patient::where('phone', $phone)->first();
            $conv = $this->conversationFor($patient, $phone, $channel);
            $now = now();
            $conv->messages()->create(['direction' => Message::IN, 'body' => $body, 'status' => 'received', 'provider_sid' => $sid ?: null]);
            $conv->unread = $conv->unread + 1;
            $conv->last_inbound_at = $now;
            $conv->awaiting_reply = true;
            $conv->is_open = true;
            $conv->activity_at = $now;
            $conv->save();

            $word = rtrim(mb_strtoupper(trim($body)), '.!');
            if (in_array($word, self::STOP_WORDS, true)) {
                $patient?->update(['opted_out_at' => $now]);
                $this->keywordReply($conv, "You're unsubscribed from BOCA Pharmacy texts. Reply START to resubscribe.", 'STOP confirmation');
                $this->addSystem($conv, "{$conv->display_name} opted out. Texts to this number are now blocked.");
                $conv->awaiting_reply = false;
                $conv->is_open = false;
            } elseif (in_array($word, self::START_WORDS, true)) {
                $patient?->update(['opted_out_at' => null]);
                $this->keywordReply($conv, "You're subscribed to BOCA Pharmacy texts again. Reply STOP to opt out.", 'START confirmation');
                $this->addSystem($conv, "{$conv->display_name} opted back in.");
                $conv->awaiting_reply = false;
            } elseif (in_array($word, self::HELP_WORDS, true)) {
                $this->keywordReply($conv, Setting::current()->help_reply, 'HELP reply');
                $conv->awaiting_reply = false;
            } elseif ($word === 'REFILL' && $patient && ! $patient->opted_out) {
                $this->keywordReply($conv, "Thanks {$patient->first_name}, we got your refill request. We'll text you when it's ready.", 'REFILL');
                $this->addSystem($conv, 'Refill requested by keyword. Queue it in PMP, then resolve.');
                $conv->awaiting_reply = true;
            } elseif (! Clock::storeIsOpen($now)) {
                $this->afterHoursReply($conv, $patient);
            }
            $conv->save();

            return $conv;
        });
    }

    /** Keyword confirmations skip consent checks: carriers require STOP and HELP replies. */
    private function keywordReply(Conversation $conv, string $text, string $kind): void
    {
        $awaiting = $conv->awaiting_reply;
        $this->send($conv, $text, ['source' => 'keyword', 'kind' => $kind, 'check' => false]);
        $conv->awaiting_reply = $awaiting;
    }

    private function afterHoursReply(Conversation $conv, ?Patient $patient): void
    {
        $auto = Automation::where('key', 'after_hours')->where('enabled', true)->with('template')->first();
        if (! $auto || ! $auto->template || ($patient && $patient->opted_out)) {
            return;
        }
        $recent = $conv->messages()->where('kind', $auto->template->name)->where('created_at', '>=', now()->subHours(12))->exists();
        if ($recent) {
            return;
        }
        $this->send($conv, Text::fill($auto->template->body($patient?->language ?? 'en'), $patient), [
            'source' => 'automation', 'template' => $auto->template, 'kind' => $auto->template->name, 'check' => false,
        ]);
        $conv->awaiting_reply = true; // still needs a person in the morning
    }

    // ------------------------------------------------------------------ delivery receipts

    public const TWILIO_STATUS = [
        'accepted' => 'queued', 'queued' => 'queued', 'sending' => 'sent', 'sent' => 'sent',
        'delivered' => 'delivered', 'read' => 'read', 'undelivered' => 'failed', 'failed' => 'failed',
    ];

    public const TWILIO_ERRORS = [
        '30003' => 'Phone unreachable or switched off',
        '30004' => "Message blocked by the patient's phone or carrier",
        '30005' => 'Unknown number or number no longer active',
        '30006' => 'Landline. This number cannot receive texts',
        '30007' => 'Carrier filtered the message as spam',
        '21610' => 'Patient has replied STOP to this number',
        '63016' => "Outside WhatsApp's 24-hour window; send an approved template",
    ];

    public function updateStatus(string $sid, string $status, ?string $errorCode = null): ?Message
    {
        $msg = Message::where('provider_sid', $sid)->first();
        if (! $msg) {
            return null;
        }
        $msg->status = self::TWILIO_STATUS[$status] ?? $msg->status;
        if ($errorCode) {
            $msg->error = (self::TWILIO_ERRORS[$errorCode] ?? 'Carrier error')." (code $errorCode).";
            $p = $msg->conversation->patient;
            if ($errorCode === '30006' && $p && ! $p->is_landline) {
                $p->update(['is_landline' => true]);
            }
        }
        $msg->save();

        return $msg;
    }

    // ------------------------------------------------------------------ PMP integration

    /** Create or update the mirror of a PMP patient. Keys: pmp_id, first_name, last_name, phone, language, dob, consents. */
    public function syncPatient(array $data): Patient
    {
        $phone = Phone::normalize($data['phone'] ?? '');
        $patient = (! empty($data['pmp_id']) ? Patient::where('pmp_id', (string) $data['pmp_id'])->first() : null)
            ?? Patient::where('phone', $phone)->first()
            ?? new Patient();
        $fields = array_intersect_key($data, array_flip(['first_name', 'last_name', 'language', 'dob', 'sms_consent', 'whatsapp_consent', 'marketing_consent']));
        $patient->fill($fields);
        if ($phone) {
            $patient->phone = $phone;
        }
        if (! empty($data['pmp_id'])) {
            $patient->pmp_id = (string) $data['pmp_id'];
        }
        $patient->first_name ??= '';
        $patient->last_name ??= '';
        $patient->save();

        return $patient;
    }

    /** Call this from the PMP whenever a prescription changes status. */
    public function prescriptionStatusChanged(string $rxNumber, string $status, array $patient = [], ?string $facility = null): Prescription
    {
        if (! array_key_exists($status, Prescription::STATUSES)) {
            throw new \InvalidArgumentException('Status must be one of: '.implode(', ', array_keys(Prescription::STATUSES)));
        }
        $rx = Prescription::where('rx_number', $rxNumber)->first();
        if (! $rx) {
            if (empty($patient['phone']) && empty($patient['pmp_id'])) {
                throw new \InvalidArgumentException("Unknown Rx $rxNumber: include the patient's details so it can be created.");
            }
            $rx = new Prescription(['rx_number' => $rxNumber, 'patient_id' => $this->syncPatient($patient)->id]);
        } elseif ($patient) {
            $this->syncPatient($patient + ['pmp_id' => $rx->patient->pmp_id, 'phone' => $rx->patient->phone]);
        }
        if ($rx->status !== $status || ! $rx->exists) {
            $rx->status = $status;
            $rx->status_changed_at = now();
            if ($status === Prescription::READY) {
                $rx->notified_ready_at = null;
                $rx->reminder_count = 0;
            }
        }
        if ($facility) {
            $rx->facility = $facility;
        }
        $rx->save();

        return $rx;
    }

    public function parseLocal(string $value): CarbonInterface
    {
        return \Carbon\Carbon::parse($value, Clock::tz())->setTimezone(config('app.timezone', 'UTC'));
    }
}
