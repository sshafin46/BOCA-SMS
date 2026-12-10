<?php

namespace Boca\Sms\Console;

use Boca\Sms\Exceptions\SendBlocked;
use Boca\Sms\Models\Automation;
use Boca\Sms\Models\Conversation;
use Boca\Sms\Models\Message;
use Boca\Sms\Models\Patient;
use Boca\Sms\Models\Prescription;
use Boca\Sms\Models\Setting;
use Boca\Sms\Models\Template;
use Boca\Sms\Services\Automations;
use Boca\Sms\Services\BulkSender;
use Boca\Sms\Services\Messenger;
use Boca\Sms\Support\Clock;
use Boca\Sms\Support\Phone;
use Boca\Sms\Support\Segments;
use Boca\Sms\Support\Text;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * php artisan sms:self-test
 * Checks the important rules inside a database transaction that is rolled back,
 * so it never changes real data. Run it after installing or updating the module.
 */
class SelfTest extends Command
{
    protected $signature = 'sms:self-test';
    protected $description = 'Check the SMS rules (billing, opt-outs, merging, WhatsApp, quiet hours) without changing data';

    private int $passed = 0;
    private array $failed = [];

    private function check(string $name, callable $fn): void
    {
        try {
            $ok = $fn();
        } catch (\Throwable $e) {
            $ok = false;
            $name .= ' — '.get_class($e).': '.$e->getMessage();
        }
        if ($ok) {
            $this->passed++;
            $this->line("  <info>✓</info> $name");
        } else {
            $this->failed[] = $name;
            $this->line("  <error>✗</error> $name");
        }
    }

    private function blocked(callable $fn): bool
    {
        try {
            $fn();
        } catch (SendBlocked) {
            return true;
        }

        return false;
    }

    public function handle(Messenger $m, BulkSender $bulk, Automations $automations): int
    {
        $this->info('Text rules');
        $this->check('160 plain characters = 1 text, 161 = 2', fn () => Segments::count(str_repeat('a', 160))['segments'] === 1 && Segments::count(str_repeat('a', 161))['segments'] === 2);
        $this->check('"á" switches to Unicode', fn () => Segments::count('Sus recetas están listas')['culprit'] === 'á');
        $this->check('é, ñ, ¿, ¡, ü stay plain GSM', fn () => Segments::count('é ñ ¿ ¡ ü')['encoding'] === 'GSM-7');
        $this->check('160-character friendly swap', fn () => Text::smsFriendly('están aquí 💧') === 'estan aqui');
        $this->check('Phone numbers normalize to +1', fn () => Phone::normalize('(347) 555-0142') === '+13475550142' && Phone::mask('+13475550142') === '•••-•••-0142');
        $this->check('Old placeholders are caught', fn () => Text::unfilledPlaceholder('Hi <PATIENT_NAME>') && Text::unfilledPlaceholder('code [ ]') && Text::unfilledPlaceholder('Hi {first_name}'));

        DB::beginTransaction();
        try {
            $this->info('Sending rules (inside a transaction that is rolled back)');
            $p = Patient::create(['first_name' => 'Selftest', 'last_name' => 'Patient', 'phone' => '+15550000001', 'language' => 'es', 'whatsapp_consent' => true]);
            $conv = $m->conversationFor($p);
            foreach (['1', '2', '3'] as $n) {
                Prescription::create(['patient_id' => $p->id, 'rx_number' => "SELFTEST$n", 'status' => 'ready', 'status_changed_at' => now()->subMinutes(30)]);
            }
            $this->check('Templates fill name and Rx count', fn () => Text::fill('Hola {first_name}, {rx_count} recetas', $p) === 'Hola Selftest, 3 recetas');
            $this->check('Pickup code is made automatically (TAVERAS GLENNI 3:30 PM -> GT0330)', function () use ($m, $conv) {
                $t = new Patient(['first_name' => 'Glenni', 'last_name' => 'Taveras']);
                $at = \Carbon\Carbon::parse('2026-12-09 15:30', config('sms.timezone'));
                $msg = $m->send($conv, 'Your code is {pickup_code}');

                return \Boca\Sms\Support\PickupCode::make($t, $at) === 'GT0330'
                    && \Boca\Sms\Support\PickupCode::time(\Carbon\Carbon::parse('2026-12-09 23:05', config('sms.timezone'))) === '1105'
                    && preg_match('/^SP\d{4}$/', (string) $msg->pickup_code) && ! $msg->pickup_code_manual
                    && $msg->body === "Your code is {$msg->pickup_code}";
            });
            $this->check('Staff can type their own pickup code', function () use ($m, $conv) {
                $msg = $m->send($conv, 'Your code is {pickup_code}', ['pickup_code' => ' ab-12 ']);

                return $msg->pickup_code === 'AB12' && $msg->pickup_code_manual && $msg->body === 'Your code is AB12';
            });
            $this->check('A bad typed pickup code is refused', fn () => $this->blocked(fn () => $m->send($conv, 'Code {pickup_code}', ['pickup_code' => 'T!'])));
            $this->check('{pickup_code} needs a patient (or a typed code)', function () use ($m) {
                $anon = $m->conversationFor(null, '+15550000009');

                return $this->blocked(fn () => $m->send($anon, 'Code {pickup_code}'))
                    && $m->send($anon, 'Code {pickup_code}', ['pickup_code' => 'WALK1'])->body === 'Code WALK1';
            });
            $this->check('A normal text is sent', fn () => in_array($m->send($conv, 'Hello from the self-test')->status, ['delivered', 'sent'], true));
            $this->check('STOP opts out and blocks texts', function () use ($m, $p, $conv) {
                $m->handleInbound($p->phone, 'stop');

                return $p->fresh()->opted_out && $this->blocked(fn () => $m->send($conv->fresh(), 'Hello'));
            });
            $this->check('START opts back in', function () use ($m, $p) {
                $m->handleInbound($p->phone, 'START');

                return ! $p->fresh()->opted_out;
            });
            $this->check('Landlines are blocked', function () use ($m, $p, $conv) {
                $p->update(['is_landline' => true]);
                $ok = $this->blocked(fn () => $m->send($conv->fresh(), 'Hello'));
                $p->update(['is_landline' => false]);

                return $ok;
            });
            $this->check('WhatsApp: templates only after 24 hours', function () use ($m, $p) {
                $wa = $m->conversationFor($p->fresh(), null, 'whatsapp');
                $wa->update(['last_inbound_at' => now()->subHours(30)]);
                $blocked = $this->blocked(fn () => $m->send($wa->fresh(), 'Free text'));
                $m->send($wa->fresh(), 'Approved template text', ['from_template' => true]);
                $wa->update(['last_inbound_at' => now()->subHours(2)]);
                $m->send($wa->fresh(), 'Free text inside the window');

                return $blocked;
            });
            $this->check('Marketing needs marketing consent', function () use ($m, $conv) {
                $t = Template::create(['name' => 'Selftest tip', 'kind' => 'marketing', 'status' => 'active', 'body_en' => 'Tip. Reply STOP to opt out.']);

                return $this->blocked(fn () => $m->send($conv->fresh(), $t->body_en, ['template' => $t, 'from_template' => true]));
            });
            $this->check('Unknown numbers open an unmatched conversation', fn () => $m->handleInbound('(555) 000-0002', 'Hi')->patient_id === null);

            $this->info('Bulk and automations');
            $t = Template::create(['name' => 'Ready for pickup', 'status' => 'active', 'body_en' => 'Hi {first_name}, your {rx_count} prescription(s) are ready.', 'body_es' => 'Hola {first_name}, sus {rx_count} receta(s) estan listas.']);
            Template::where('name', 'Ready for pickup')->where('id', '!=', $t->id)->update(['status' => 'draft']);
            $this->check('Bulk merges 3 prescriptions into 1 text', function () use ($bulk, $p) {
                [, $rows] = $bulk->build('ready');
                $row = collect($rows)->first(fn ($r) => $r->patient->id === $p->id);

                return $row && count($row->rx_numbers) === 3 && str_contains($row->text, 'sus 3 receta(s)');
            });
            $this->check('Ready-for-pickup automation sends once', function () use ($automations, $p, $t) {
                Automation::updateOrCreate(['key' => 'ready_for_pickup'], ['name' => 'Ready for pickup', 'description' => '', 'trigger' => '', 'enabled' => true, 'template_id' => $t->id]);
                $noon = Clock::local()->addDay()->setTime(12, 0);
                $automations->run($noon);
                $automations->run($noon);
                $texts = Message::whereHas('conversation', fn ($q) => $q->where('patient_id', $p->id))->where('kind', 'Ready for pickup')->get();

                return $texts->count() === 1 && $texts->first()->rx_count === 3;
            });
            $this->check('Quiet hours cross midnight', function () {
                $s = Setting::current();
                $late = Clock::local()->setTime(22, 0);

                return Clock::inQuietHours($late) && Clock::inQuietHours($late->copy()->setTime(7, 0)) && ! Clock::inQuietHours($late->copy()->setTime(12, 0)) && $s->quiet_end === '08:00';
            });
            $this->check('PMP status update creates patient and Rx', function () use ($m) {
                $rx = $m->prescriptionStatusChanged('SELFTEST9', 'ready', ['pmp_id' => 'ST9', 'first_name' => 'Ana', 'last_name' => 'R', 'phone' => '5550000009']);

                return $rx->patient->phone === '+15550000009' && $rx->status === 'ready';
            });
        } finally {
            DB::rollBack();
            Setting::forget();
        }

        $this->newLine();
        if ($this->failed) {
            $this->error(count($this->failed).' check(s) failed, '.$this->passed.' passed.');

            return self::FAILURE;
        }
        $this->info("All {$this->passed} checks passed.");

        return self::SUCCESS;
    }
}
