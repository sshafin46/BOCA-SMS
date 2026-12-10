<?php

namespace Boca\Sms\Http\Controllers;

use Boca\Sms\Exceptions\SendBlocked;
use Boca\Sms\Models\AuditEvent;
use Boca\Sms\Models\Conversation;
use Boca\Sms\Models\Patient;
use Boca\Sms\Models\Setting;
use Boca\Sms\Models\Template;
use Boca\Sms\Services\Messenger;
use Boca\Sms\Support\Clock;
use Boca\Sms\Support\Roles;
use Boca\Sms\Support\Text;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class InboxController extends Controller
{
    public const FILTERS = ['needs' => 'Needs reply', 'mine' => 'Mine', 'unmatched' => 'Unmatched', 'failed' => 'Failed this week', 'all' => 'All'];

    public function __construct(private Messenger $messenger)
    {
    }

    private function filtered(string $f)
    {
        $q = Conversation::query();
        return match ($f) {
            'needs' => $q->where('is_open', true)->where('awaiting_reply', true),
            'mine' => $q->where('assigned_to', auth()->id()),
            'unmatched' => $q->whereNull('patient_id'),
            'failed' => $q->whereHas('messages', fn ($m) => $m->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))),
            default => $q,
        };
    }

    public function index(Request $request)
    {
        return $this->render($request, null);
    }

    public function show(Request $request, Conversation $conversation)
    {
        return $this->render($request, $conversation);
    }

    private function render(Request $request, ?Conversation $conversation)
    {
        $f = $request->query('f', $conversation ? 'all' : 'needs');
        $f = array_key_exists($f, self::FILTERS) ? $f : 'needs';
        $q = trim((string) $request->query('q', ''));
        $counts = collect(self::FILTERS)->map(fn ($label, $key) => $this->filtered($key)->count());

        $list = $this->filtered($f)->with(['patient', 'assignee']);
        if ($q !== '') {
            $digits = preg_replace('/\D/', '', $q);
            $list->where(function ($w) use ($q, $digits) {
                $w->whereHas('patient', fn ($p) => $p->where('first_name', 'like', "%$q%")->orWhere('last_name', 'like', "%$q%"));
                if (strlen($digits) >= 3) {
                    $w->orWhere('phone', 'like', "%$digits%");
                }
            });
        }
        $convs = $list->orderByDesc('activity_at')->orderByDesc('id')->limit(100)->get();
        $conv = $conversation ?? $convs->first();

        $data = ['filters' => self::FILTERS, 'counts' => $counts, 'f' => $f, 'q' => $q, 'convs' => $convs, 'conv' => $conv];
        if ($conv) {
            $conv->load(['patient.prescriptions', 'assignee']);
            if ($conv->unread) {
                $conv->unread = 0;
                $conv->save();
            }
            $p = $conv->patient;
            $lang = $request->query('lang') ?: ($p->language ?? 'en');
            $draft = session()->pull('sms_draft_'.$conv->id, []);
            if ($tplId = $request->query('tpl')) {
                if ($t = Template::active()->find($tplId)) {
                    $text = Text::fill($t->body($lang), $p, auth()->user());
                    $draft = ['body' => $text, 'template_id' => $t->id, 'template_text' => $text];
                }
            }
            $reveal = $request->query('reveal') === '1' && $p && Roles::canSeeFullNumbers(auth()->user());
            if ($reveal) {
                AuditEvent::record('Viewed full number', "{$p->name} {$p->phone}");
            }
            $userModel = config('auth.providers.users.model');
            $linkResults = collect();
            $linkGuess = collect();
            if (! $p) {
                if ($lq = trim((string) $request->query('lq', ''))) {
                    $linkResults = Patient::where('first_name', 'like', "%$lq%")->orWhere('last_name', 'like', "%$lq%")->limit(6)->get();
                } else {
                    $text = mb_strtolower($conv->messages->pluck('body')->implode(' '));
                    $linkGuess = Patient::all()->filter(fn ($x) => $x->first_name && str_contains($text, mb_strtolower($x->name)))->take(3);
                }
            }
            $data += [
                'patient' => $p,
                'thread' => $conv->messages()->with('sender')->get(),
                'state' => $this->messenger->composeState($conv),
                'lang' => $lang,
                'draft' => $draft,
                'grouped' => self::groupedTemplates($p),
                'suggested' => $this->messenger->suggestedTemplates($p),
                'reveal' => $reveal,
                'staff' => $userModel::query()->limit(200)->get(),
                'linkResults' => $linkResults,
                'linkGuess' => $linkGuess,
                'lq' => $request->query('lq', ''),
                'testMode' => config('sms.driver') !== 'twilio',
            ];
        }

        return view('sms::pages.inbox', $data);
    }

    /** Active templates grouped for a <select>; marketing disabled without consent. */
    public static function groupedTemplates(?Patient $patient): array
    {
        $groups = array_fill_keys(Template::GROUPS, []);
        foreach (Template::active()->orderBy('name')->get() as $t) {
            $t->blocked = $t->is_marketing && ! ($patient && $patient->marketing_consent);
            $groups[$t->group][] = $t;
        }

        return array_filter($groups);
    }

    public function send(Request $request, Conversation $conversation)
    {
        $conv = $conversation;
        $body = trim((string) $request->input('body'));
        $back = redirect()->route('sms.conversation', $conv);

        if ($request->input('mode') === 'note') {
            if ($body !== '') {
                $this->messenger->addNote($conv, $body, $request->user());

                return $back->with('sms_success', 'Note added. Only your team can see it.');
            }

            return $back;
        }

        $template = $request->filled('template_id') ? Template::find($request->input('template_id')) : null;
        $templateText = (string) $request->input('template_text', '');
        $keep = ['body' => $body, 'template_id' => $template?->id, 'template_text' => $templateText, 'pickup_code' => (string) $request->input('pickup_code', '')];

        $drug = Setting::current()->warn_on_drug_names ? Text::mentionedDrug($body) : null;
        if ($drug && ! $request->boolean('confirm_drug')) {
            session()->put('sms_draft_'.$conv->id, $keep + ['confirm_drug' => true]);

            return $back->with('sms_warning', "This message names a medication (\"$drug\"). Only include it if the patient agreed. Press Send again to send anyway.");
        }

        $scheduled = null;
        if ($request->filled('schedule_at')) {
            $scheduled = $this->messenger->parseLocal($request->input('schedule_at'));
            if ($scheduled->isPast()) {
                session()->put('sms_draft_'.$conv->id, $keep);

                return $back->with('sms_error', 'Pick a time in the future.');
            }
        }

        try {
            $msg = $this->messenger->send($conv, $body, [
                'user' => $request->user(), 'template' => $template, 'scheduled_for' => $scheduled,
                'pickup_code' => $request->input('pickup_code'),
                'from_template' => $template && $body === trim($templateText),
            ]);
        } catch (SendBlocked $e) {
            session()->put('sms_draft_'.$conv->id, $keep);

            return $back->with('sms_error', $e->getMessage());
        }
        if ($msg->status === 'failed') {
            return $back->with('sms_error', "Not sent: {$msg->error}");
        }

        return $back->with('sms_success', $scheduled ? 'Scheduled for '.Clock::show($scheduled, 'D M j, g:i A').'.' : "Sent to {$conv->display_name}.");
    }

    public function action(Request $request, Conversation $conversation)
    {
        $conv = $conversation->load('patient');
        $name = Roles::firstName($request->user());
        $back = redirect()->route('sms.conversation', $conv);

        switch ($request->input('action')) {
            case 'resolve':
            case 'reopen':
                $conv->is_open = $request->input('action') === 'reopen';
                if (! $conv->is_open) {
                    $conv->awaiting_reply = false;
                }
                $conv->save();
                $this->messenger->addSystem($conv, ($conv->is_open ? 'Reopened' : 'Resolved')." by $name");

                return $back->with('sms_success', $conv->is_open ? 'Conversation reopened.' : 'Resolved. It leaves Needs reply.');
            case 'assign':
                $conv->assigned_to = $request->input('user_id') ?: null;
                $conv->save();

                return $back->with('sms_success', $conv->assigned_to ? 'Assigned.' : 'Unassigned.');
            case 'link':
                if (! $conv->patient_id) {
                    $p = Patient::findOrFail($request->input('patient_id'));
                    $old = $p->pretty_phone;
                    $conv->patient_id = $p->id;
                    $conv->save();
                    if (! Patient::where('phone', $conv->phone)->where('id', '!=', $p->id)->exists()) {
                        $p->update(['phone' => $conv->phone]);
                    }
                    $this->messenger->addSystem($conv, "Linked to {$p->name} by $name. Mobile updated from $old.");

                    return $back->with('sms_success', "Linked to {$p->name}.");
                }
                break;
            case 'language':
                if ($conv->patient) {
                    $conv->patient->update(['language' => $request->input('language') === 'es' ? 'es' : 'en']);

                    return $back->with('sms_success', 'Preferred language saved.');
                }
                break;
        }

        return $back;
    }

    /** Test mode only: pretend a patient texted the store. */
    public function simulate(Request $request)
    {
        abort_if(config('sms.driver') === 'twilio', 403, 'Only available in test mode.');
        $conv = $this->messenger->handleInbound((string) $request->input('phone'), trim((string) $request->input('body')) ?: 'Hi',
            $request->input('channel') === 'whatsapp' ? 'whatsapp' : 'sms');

        return redirect()->route('sms.conversation', $conv)->with('sms_info', 'Simulated an incoming text.');
    }
}
