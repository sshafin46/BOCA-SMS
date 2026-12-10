<?php

namespace Boca\Sms\Http\Controllers;

use Boca\Sms\Models\AuditEvent;
use Boca\Sms\Models\Automation;
use Boca\Sms\Models\Message;
use Boca\Sms\Models\Patient;
use Boca\Sms\Models\Setting;
use Boca\Sms\Models\Template;
use Boca\Sms\Models\UserRole;
use Boca\Sms\Services\Automations;
use Boca\Sms\Services\Messenger;
use Boca\Sms\Support\Clock;
use Boca\Sms\Support\Roles;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Automations, Logs, Dashboard and Settings. */
class AdminController extends Controller
{
    // ------------------------------------------------------------------ automations

    public function automations()
    {
        $since = now()->subDays(30);
        $autos = Automation::with('template')->orderBy('id')->get();
        foreach ($autos as $a) {
            $a->sent_30 = $a->template
                ? Message::where('direction', 'out')->where('kind', $a->template->name)->whereIn('source', ['automation', 'keyword'])->where('created_at', '>=', $since)->count()
                : Message::where('source', 'keyword')->where('created_at', '>=', $since)->count();
        }
        $merged = Message::where('direction', 'out')->where('rx_count', '>', 1)->where('created_at', '>=', $since)
            ->selectRaw('coalesce(sum(rx_count),0) as n, count(*) as m')->first();

        return view('sms::pages.automations', [
            'autos' => $autos, 'templates' => Template::active()->where('kind', 'rx')->orderBy('name')->get(),
            'quietText' => Clock::quietLabel(), 'mergedSaved' => (int) $merged->n - (int) $merged->m, 'settings' => Setting::current(),
        ]);
    }

    public function automationsUpdate(Request $request, Automations $runner)
    {
        if ($request->input('action') === 'run') {
            $r = $runner->run();

            return back()->with($r['quiet'] ? 'sms_info' : 'sms_success', $r['quiet']
                ? "Quiet hours: only scheduled texts were sent ({$r['scheduled']}). The rest waits until morning."
                : "Ran automations: {$r['ready']} ready-for-pickup texts, {$r['reminders']} reminders, {$r['scheduled']} scheduled texts, {$r['skipped']} skipped (opted out, landline or no consent).");
        }
        if (! Roles::canManage($request->user())) {
            return back()->with('sms_error', 'Only managers can change automations.');
        }
        $auto = Automation::where('key', $request->input('key'))->firstOrFail();
        if ($request->input('action') === 'toggle' && ! $auto->locked) {
            $auto->update(['enabled' => ! $auto->enabled]);

            return back()->with('sms_success', "{$auto->name} turned ".($auto->enabled ? 'on' : 'off').'.');
        }
        if ($request->input('action') === 'template' && ! $auto->locked) {
            $auto->update(['template_id' => Template::find($request->input('template_id'))?->id]);

            return back()->with('sms_success', "{$auto->name} template updated.");
        }

        return back();
    }

    // ------------------------------------------------------------------ logs

    public const LOG_FILTERS = ['all' => 'All', 'delivered' => 'Delivered', 'failed' => 'Failed', 'scheduled' => 'Scheduled'];

    private function logQuery(Request $request)
    {
        $q = Message::where('direction', 'out')->with(['conversation.patient', 'sender'])->orderByDesc('created_at')->orderByDesc('id');
        match ($request->query('f', 'all')) {
            'delivered' => $q->whereIn('status', ['delivered', 'read']),
            'failed' => $q->where('status', 'failed'),
            'scheduled' => $q->where('status', 'scheduled'),
            default => null,
        };
        if ($ch = $request->query('channel')) {
            $q->whereHas('conversation', fn ($c) => $c->where('channel', $ch));
        }
        if ($kind = $request->query('kind')) {
            $q->where('kind', $kind);
        }
        if ($s = trim((string) $request->query('q', ''))) {
            $digits = preg_replace('/\D/', '', $s);
            $q->where(function ($w) use ($s, $digits) {
                $w->where('kind', 'like', "%$s%")
                    ->orWhere('pickup_code', strtoupper($s))
                    ->orWhereHas('conversation.patient', fn ($p) => $p->where('first_name', 'like', "%$s%")->orWhere('last_name', 'like', "%$s%"));
                if (strlen($digits) >= 3) {
                    $w->orWhereHas('conversation', fn ($c) => $c->where('phone', 'like', "%$digits%"));
                }
            });
        }

        return $q;
    }

    public function logs(Request $request)
    {
        $base = Message::where('direction', 'out');
        $counts = [
            'all' => (clone $base)->count(),
            'delivered' => (clone $base)->whereIn('status', ['delivered', 'read'])->count(),
            'failed' => (clone $base)->where('status', 'failed')->count(),
            'scheduled' => (clone $base)->where('status', 'scheduled')->count(),
        ];

        return view('sms::pages.logs', [
            'page' => $this->logQuery($request)->paginate(50)->withQueryString(),
            'filters' => self::LOG_FILTERS, 'counts' => $counts, 'f' => $request->query('f', 'all'),
            'q' => $request->query('q', ''), 'channel' => $request->query('channel', ''), 'kind' => $request->query('kind', ''),
            'kinds' => Message::where('direction', 'out')->whereNotNull('kind')->distinct()->orderBy('kind')->pluck('kind'),
        ]);
    }

    public function retry(Request $request, Messenger $messenger)
    {
        $msg = Message::where('status', 'failed')->findOrFail($request->input('retry'));
        $p = $msg->conversation->patient;
        if ($p && ($p->opted_out || $p->is_landline)) {
            return back()->with('sms_error', 'Not retried: the patient opted out or the number is a landline.');
        }
        $messenger->dispatch($msg);

        return back()->with('sms_info', 'Retried. Status: '.$msg->status_label.'.');
    }

    public function csv(Request $request)
    {
        $rows = $this->logQuery($request)->limit(5000)->get();
        $name = 'sms-log-'.Clock::local()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Time (ET)', 'Patient', 'Phone (masked)', 'Channel', 'Type', 'Rx', 'Segments', 'Sent by', 'Status', 'Error']);
            foreach ($rows as $m) {
                $c = $m->conversation;
                fputcsv($out, [Clock::show($m->created_at, 'Y-m-d H:i'), $c->display_name, \Boca\Sms\Support\Phone::mask($c->phone),
                    $c->channel === 'whatsapp' ? 'WhatsApp' : 'SMS', $m->kind, $m->rx_count, $m->segments, $m->sender_label, $m->status_label, $m->error]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }

    // ------------------------------------------------------------------ dashboard

    public function dashboard(Request $request)
    {
        $period = $request->query('period', '30');
        $now = Clock::local();
        $end = $now->copy();
        $start = match ($period) {
            'month' => $now->copy()->startOfMonth(),
            'last' => $now->copy()->startOfMonth()->subMonthNoOverflow(),
            '7' => $now->copy()->subDays(6)->startOfDay(),
            default => $now->copy()->subDays(29)->startOfDay(),
        };
        if ($period === 'last') {
            $end = $now->copy()->startOfMonth();
        }
        $from = $start->copy()->setTimezone(config('app.timezone', 'UTC'));
        $to = $end->copy()->setTimezone(config('app.timezone', 'UTC'));

        $out = Message::where('direction', 'out')->whereBetween('created_at', [$from, $to]);
        $sentQ = (clone $out)->whereIn('status', ['sent', 'delivered', 'read', 'failed']);
        $sent = (clone $sentQ)->count();
        $delivered = (clone $out)->whereIn('status', ['delivered', 'read'])->count();
        $failed = (clone $out)->where('status', 'failed')->count();
        $inbound = Message::where('direction', 'in')->whereBetween('created_at', [$from, $to]);
        $segments = (int) (clone $sentQ)->sum('segments');
        $merged = (clone $out)->where('rx_count', '>', 1)->selectRaw('coalesce(sum(rx_count),0) as n, count(*) as m')->first();

        // Per day, in the pharmacy's time zone.
        $days = [];
        for ($d = $start->copy()->startOfDay(); $d->lessThan($end); $d->addDay()) {
            $days[$d->format('Y-m-d')] = ['day' => $d->copy(), 'sent' => 0, 'received' => 0];
        }
        foreach ((clone $sentQ)->get(['created_at']) as $m) {
            $k = Clock::local($m->created_at)->format('Y-m-d');
            if (isset($days[$k])) {
                $days[$k]['sent']++;
            }
        }
        foreach ((clone $inbound)->get(['created_at']) as $m) {
            $k = Clock::local($m->created_at)->format('Y-m-d');
            if (isset($days[$k])) {
                $days[$k]['received']++;
            }
        }
        $top = max(1, max(array_map(fn ($x) => max($x['sent'], $x['received']), $days ?: [['sent' => 1, 'received' => 1]])));

        $byKind = (clone $sentQ)->selectRaw('kind, count(*) as n')->groupBy('kind')->orderByDesc('n')->limit(6)->get();

        // Median minutes from a patient's text to a direct staff reply (within a day).
        $waits = [];
        foreach ((clone $inbound)->orderByDesc('created_at')->limit(500)->get() as $m) {
            $next = Message::where('conversation_id', $m->conversation_id)->where('created_at', '>', $m->created_at)
                ->whereNotIn('direction', ['system', 'note'])->orderBy('created_at')->first();
            if ($next && $next->direction === 'out' && $next->source === 'manual' && $next->created_at->diffInSeconds($m->created_at, true) < 86400) {
                $waits[] = $next->created_at->diffInSeconds($m->created_at, true) / 60;
            }
        }
        sort($waits);
        $median = $waits ? round($waits[intdiv(count($waits), 2)]) : null;

        $staff = (clone $out)->where('source', 'manual')->whereNotNull('sent_by')
            ->selectRaw('sent_by, count(*) as texts, count(distinct conversation_id) as conversations')
            ->groupBy('sent_by')->orderByDesc('texts')->with('sender')->get();

        return view('sms::pages.dashboard', [
            'period' => $period, 'start' => $start, 'end' => $end->copy()->subSecond(), 'sent' => $sent, 'delivered' => $delivered,
            'failed' => $failed, 'deliveredPct' => $sent ? round($delivered / $sent * 100, 1) : 0, 'received' => (clone $inbound)->count(),
            'optouts' => Patient::whereBetween('opted_out_at', [$from, $to])->count(),
            'segments' => $segments, 'cost' => $segments * config('sms.rate_per_segment'),
            'segPerText' => $sent ? round($segments / $sent, 1) : 0, 'mergedSaved' => (int) $merged->n - (int) $merged->m,
            'days' => array_values($days), 'top' => $top, 'byKind' => $byKind, 'kindMax' => max(1, (int) $byKind->max('n')),
            'median' => $median, 'staff' => $staff,
        ]);
    }

    // ------------------------------------------------------------------ settings

    public function settings(Request $request)
    {
        $userModel = config('auth.providers.users.model');

        return view('sms::pages.settings', [
            's' => Setting::current(), 'manager' => Roles::canManage($request->user()),
            'users' => $userModel::query()->limit(300)->get(), 'roles' => UserRole::pluck('role', 'user_id'),
            'audit' => AuditEvent::with('user')->latest()->limit(10)->get(),
        ]);
    }

    public function settingsUpdate(Request $request)
    {
        if (! Roles::canManage($request->user())) {
            return back()->with('sms_error', 'Only managers can change settings.');
        }
        if ($request->input('action') === 'roles') {
            foreach ((array) $request->input('role', []) as $userId => $role) {
                if (isset(Roles::ALL[$role])) {
                    UserRole::updateOrCreate(['user_id' => (int) $userId], ['role' => $role]);
                }
            }

            return back()->with('sms_success', 'Roles saved.');
        }
        $data = $request->validate([
            'quiet_start' => 'required|date_format:H:i', 'quiet_end' => 'required|date_format:H:i',
            'open_time' => 'required|date_format:H:i', 'close_time' => 'required|date_format:H:i',
            'store_hours' => 'required|string|max:120', 'help_reply' => 'required|string|max:300',
            'merge_window_minutes' => 'required|integer|min:0|max:240', 'confirm_bulk_over' => 'required|integer|min:1|max:1000',
        ]);
        $data['mask_phone_numbers'] = $request->boolean('mask_phone_numbers');
        $data['warn_on_drug_names'] = $request->boolean('warn_on_drug_names');
        $data['pickup_code_order'] = $request->input('pickup_code_order') === 'last_first' ? 'last_first' : 'first_last';
        Setting::current()->update($data);
        Setting::forget();

        return back()->with('sms_success', 'Settings saved.');
    }
}
