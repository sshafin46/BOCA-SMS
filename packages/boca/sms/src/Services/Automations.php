<?php

namespace Boca\Sms\Services;

use Boca\Sms\Exceptions\SendBlocked;
use Boca\Sms\Models\Automation;
use Boca\Sms\Models\Message;
use Boca\Sms\Models\Patient;
use Boca\Sms\Models\Prescription;
use Boca\Sms\Models\Setting;
use Boca\Sms\Support\Clock;
use Boca\Sms\Support\Text;
use Carbon\CarbonInterface;

/** Runs every minute from the scheduler (php artisan sms:run-automations). */
class Automations
{
    public function __construct(private Messenger $messenger)
    {
    }

    public function run(?CarbonInterface $now = null): array
    {
        // Compare against the database in the app's time zone.
        $now = \Carbon\Carbon::instance($now ?? now())->copy()->setTimezone(config('app.timezone', 'UTC'));
        $result = ['ready' => 0, 'reminders' => 0, 'scheduled' => 0, 'skipped' => 0, 'quiet' => Clock::inQuietHours($now)];

        // Scheduled texts whose time has come.
        foreach (Message::where('status', 'scheduled')->where('scheduled_for', '<=', $now)->get() as $msg) {
            $this->messenger->dispatch($msg);
            $result['scheduled']++;
        }
        if ($result['quiet']) {
            return $result; // everything else waits until quiet hours end
        }

        $autos = Automation::where('enabled', true)->with('template')->get()->keyBy('key');

        // Ready for pickup: one text per patient for everything that became ready.
        $auto = $autos->get('ready_for_pickup');
        if ($auto && $auto->template) {
            $window = Setting::current()->merge_window_minutes;
            $pending = Prescription::with('patient')->where('status', Prescription::READY)->whereNull('notified_ready_at')
                ->where('status_changed_at', '<=', $now->copy()->subMinutes($window))->get()->groupBy('patient_id');
            foreach ($pending as $rxs) {
                $ok = $this->sendTo($rxs->first()->patient, $auto, $rxs->count(), ['rx_count' => (string) $rxs->count()]);
                $result[$ok ? 'ready' : 'skipped']++;
                Prescription::whereIn('id', $rxs->pluck('id'))->update(['notified_ready_at' => $now]);
            }
        }

        // Not picked up: reminder on day 3 and day 7, then stop.
        $auto = $autos->get('not_picked_up');
        if ($auto && $auto->template) {
            $due = Prescription::with('patient')->where('status', Prescription::READY)->whereNotNull('notified_ready_at')
                ->where('reminder_count', '<', 2)->get()
                ->filter(function ($rx) use ($now) {
                    $days = $rx->status_changed_at ? $rx->status_changed_at->diffInSeconds($now, true) / 86400 : 0;

                    return ($rx->reminder_count === 0 && $days >= 3) || ($rx->reminder_count === 1 && $days >= 7);
                })->groupBy('patient_id');
            foreach ($due as $rxs) {
                $patient = $rxs->first()->patient;
                $already = Message::whereHas('conversation', fn ($q) => $q->where('patient_id', $patient->id))
                    ->where('direction', Message::OUT)->where('kind', $auto->template->name)
                    ->where('created_at', '>=', $now->copy()->subDay())->exists();
                $ok = ! $already && $this->sendTo($patient, $auto, $rxs->count());
                $result[$ok ? 'reminders' : 'skipped']++;
                Prescription::whereIn('id', $rxs->pluck('id'))->increment('reminder_count');
            }
        }

        return $result;
    }

    private function sendTo(Patient $patient, Automation $auto, int $rxCount, array $extra = []): bool
    {
        try {
            $this->messenger->send($this->messenger->conversationFor($patient),
                Text::fill($auto->template->body($patient->language), $patient, null, $extra), [
                    'source' => 'automation', 'template' => $auto->template, 'kind' => $auto->template->name,
                    'rx_count' => $rxCount, 'from_template' => true,
                ]);

            return true;
        } catch (SendBlocked) {
            return false;
        }
    }
}
