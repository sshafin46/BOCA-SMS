<?php

namespace Boca\Sms\Services;

use Boca\Sms\Exceptions\SendBlocked;
use Boca\Sms\Models\Message;
use Boca\Sms\Models\Prescription;
use Boca\Sms\Models\Template;
use Boca\Sms\Support\Clock;
use Boca\Sms\Support\Segments;
use Boca\Sms\Support\Text;

/** Bulk sends by prescription status: one text per patient, never one per prescription. */
class BulkSender
{
    public const TYPES = [
        'ready' => ['label' => 'Ready for pickup', 'template' => 'Ready for pickup'],
        'notpicked' => ['label' => 'Not picked up after 3 days', 'template' => 'Not picked up'],
        'refill' => ['label' => 'Refill due', 'template' => 'Refill due'],
    ];

    public function __construct(private Messenger $messenger)
    {
    }

    public function prescriptions(string $kind, ?string $facility = null, int $days = 1)
    {
        $q = Prescription::with('patient');
        if ($kind === 'ready') {
            $q->where('status', Prescription::READY)->where('status_changed_at', '>=', now()->subDays($days));
        } elseif ($kind === 'notpicked') {
            $q->where('status', Prescription::READY)->where('status_changed_at', '<=', now()->subDays(3));
        } else {
            $q->where('status', Prescription::REFILL_DUE);
        }
        if ($facility) {
            $q->where('facility', $facility);
        }

        return $q->get()->sortBy(fn ($rx) => $rx->patient->last_name)->values();
    }

    /** @return array{0: ?Template, 1: array<int, object>} rows with patient, rx_numbers, text, segments, single_rx_segments, reason */
    public function build(string $kind, ?string $facility = null, int $days = 1, $user = null): array
    {
        $template = Template::active()->where('name', self::TYPES[$kind]['template'])->first();
        $rows = [];
        foreach ($this->prescriptions($kind, $facility, $days) as $rx) {
            $rows[$rx->patient_id] ??= (object) ['patient' => $rx->patient, 'rx_numbers' => [], 'text' => '', 'segments' => 0, 'single_rx_segments' => 0, 'reason' => null];
            $rows[$rx->patient_id]->rx_numbers[] = $rx->rx_number;
        }
        $startOfDay = Clock::local()->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
        foreach ($rows as $row) {
            $p = $row->patient;
            if ($template) {
                $body = $template->body($p->language);
                $row->text = Text::fill($body, $p, $user, ['rx_count' => (string) count($row->rx_numbers), 'pickup_code' => null]);
                $row->segments = Segments::count($row->text)['segments'];
                $row->single_rx_segments = Segments::count(Text::fill($body, $p, $user, ['rx_count' => '1']))['segments'];
            }
            if ($p->opted_out) {
                $row->reason = 'Opted out '.Clock::show($p->opted_out_at, 'M j');
            } elseif ($p->is_landline) {
                $row->reason = 'Landline';
            } elseif (! $p->sms_consent) {
                $row->reason = 'No text consent';
            } elseif (Message::whereHas('conversation', fn ($q) => $q->where('patient_id', $p->id))
                ->where('direction', Message::OUT)->where('kind', self::TYPES[$kind]['template'])
                ->where('created_at', '>=', $startOfDay)->where('status', '!=', 'failed')->exists()) {
                $row->reason = 'Already texted today';
            }
        }

        return [$template, array_values($rows)];
    }

    /** @return array{0:int, 1:array<string>, 2:?\Carbon\Carbon} sent, failures, scheduled time (quiet hours) */
    /** $codes: pickup codes typed by staff, keyed by patient id. Anyone not in it gets an automatic code. */
    public function send(string $kind, array $patientIds, $user, ?string $facility = null, int $days = 1, array $codes = []): array
    {
        [$template, $rows] = $this->build($kind, $facility, $days, $user);
        $scheduled = Clock::inQuietHours() ? Clock::quietHoursEnd() : null;
        $sent = 0;
        $failed = [];
        foreach ($rows as $row) {
            if ($row->reason || ! in_array($row->patient->id, $patientIds)) {
                continue;
            }
            try {
                $msg = $this->messenger->send($this->messenger->conversationFor($row->patient), $row->text, [
                    'user' => $user, 'source' => 'bulk', 'template' => $template, 'kind' => $template?->name,
                    'rx_count' => count($row->rx_numbers), 'scheduled_for' => $scheduled, 'from_template' => true,
                    'pickup_code' => $codes[$row->patient->id] ?? null,
                ]);
                if ($msg->status === 'failed') {
                    $failed[] = "{$row->patient->name}: {$msg->error}";
                } else {
                    $sent++;
                }
            } catch (SendBlocked $e) {
                $failed[] = "{$row->patient->name}: {$e->getMessage()}";
            }
            // Tell the automations these prescriptions are handled, so nobody gets the same text twice.
            $rxs = Prescription::whereIn('rx_number', $row->rx_numbers);
            if ($kind === 'ready') {
                $rxs->update(['notified_ready_at' => now()]);
            } elseif ($kind === 'notpicked') {
                $rxs->increment('reminder_count');
            }
        }

        return [$sent, $failed, $scheduled];
    }
}
