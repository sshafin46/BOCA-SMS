<?php

namespace Boca\Sms\Http\Controllers;

use Boca\Sms\Exceptions\SendBlocked;
use Boca\Sms\Models\Conversation;
use Boca\Sms\Models\Patient;
use Boca\Sms\Models\Prescription;
use Boca\Sms\Models\Setting;
use Boca\Sms\Models\Template;
use Boca\Sms\Services\BulkSender;
use Boca\Sms\Services\Messenger;
use Boca\Sms\Support\Clock;
use Boca\Sms\Support\Phone;
use Boca\Sms\Support\Roles;
use Boca\Sms\Support\Text;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SendController extends Controller
{
    public function __construct(private Messenger $messenger, private BulkSender $bulk)
    {
    }

    private function searchPatients(string $q)
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return collect();
        }
        $digits = preg_replace('/\D/', '', $q);
        $parts = preg_split('/\s+/', $q);

        return Patient::where(function ($w) use ($q, $digits, $parts) {
            $w->where('first_name', 'like', "%$q%")->orWhere('last_name', 'like', "%$q%");
            if (count($parts) >= 2) {
                $w->orWhere(fn ($x) => $x->where('first_name', 'like', "%{$parts[0]}%")->where('last_name', 'like', '%'.end($parts).'%'));
            }
            if (strlen($digits) >= 3) {
                $w->orWhere('phone', 'like', "%$digits%");
            }
        })->limit(8)->get();
    }

    // ------------------------------------------------------------------ one patient

    public function single(Request $request)
    {
        $patient = $request->query('patient') ? Patient::find($request->query('patient')) : null;
        $phone = ! $patient && $request->query('phone') ? Phone::normalize($request->query('phone')) : '';
        $q = (string) $request->query('q', '');
        $data = ['q' => $q, 'patient' => $patient, 'phone' => $phone];

        if (! $patient && ! $phone) {
            $data['results'] = $this->searchPatients($q);
            $digits = preg_replace('/\D/', '', $q);
            $data['newNumber'] = strlen($digits) === 10 && $data['results']->isEmpty() ? Phone::normalize($digits) : '';
        } else {
            $lang = $request->query('lang') ?: ($patient->language ?? 'en');
            $draft = session()->pull('sms_draft_single', []);
            if ($request->query('tpl') && ($t = Template::active()->find($request->query('tpl')))) {
                $text = Text::fill($t->body($lang), $patient, $request->user());
                $draft = ['body' => $text, 'template_id' => $t->id, 'template_text' => $text];
            }
            $conv = new Conversation(['phone' => $patient ? $patient->phone : $phone, 'channel' => 'sms']);
            $conv->setRelation('patient', $patient);
            $data += ['lang' => $lang, 'draft' => $draft, 'grouped' => InboxController::groupedTemplates($patient),
                      'state' => $this->messenger->composeState($conv)];
        }

        return view('sms::pages.send-single', $data);
    }

    public function sendSingle(Request $request)
    {
        $patient = $request->input('patient_id') ? Patient::find($request->input('patient_id')) : null;
        $phone = $patient ? '' : Phone::normalize((string) $request->input('phone'));
        $body = trim((string) $request->input('body'));
        $template = $request->filled('template_id') ? Template::find($request->input('template_id')) : null;
        $templateText = (string) $request->input('template_text', '');
        $keep = ['body' => $body, 'template_id' => $template?->id, 'template_text' => $templateText, 'pickup_code' => (string) $request->input('pickup_code', '')];
        $back = redirect()->route('sms.send', $patient ? ['patient' => $patient->id] : ['phone' => $phone]);

        $drug = Setting::current()->warn_on_drug_names ? Text::mentionedDrug($body) : null;
        if ($drug && ! $request->boolean('confirm_drug')) {
            session()->put('sms_draft_single', $keep + ['confirm_drug' => true]);

            return $back->with('sms_warning', "This message names a medication (\"$drug\"). Press Send again to send anyway.");
        }
        $conv = $this->messenger->conversationFor($patient, $phone);
        try {
            $msg = $this->messenger->send($conv, $body, ['user' => $request->user(), 'template' => $template,
                'pickup_code' => $request->input('pickup_code'),
                'from_template' => $template && $body === trim($templateText)]);
        } catch (SendBlocked $e) {
            session()->put('sms_draft_single', $keep);

            return $back->with('sms_error', $e->getMessage());
        }
        if ($msg->status === 'failed') {
            return redirect()->route('sms.conversation', $conv)->with('sms_error', "Not sent: {$msg->error}");
        }

        return redirect()->route('sms.conversation', $conv)->with('sms_success', "Sent to {$conv->display_name}. Replies land in the Inbox.");
    }

    // ------------------------------------------------------------------ bulk

    private function bulkParams(Request $request): array
    {
        $kind = $request->input('kind', 'ready');
        $kind = array_key_exists($kind, BulkSender::TYPES) ? $kind : 'ready';

        return [$kind, (string) $request->input('facility', ''), max(1, (int) $request->input('days', 1))];
    }

    public function bulk(Request $request)
    {
        [$kind, $facility, $days] = $this->bulkParams($request);
        [$template, $rows] = $this->bulk->build($kind, $facility ?: null, $days, $request->user());
        $included = array_values(array_filter($rows, fn ($r) => ! $r->reason));
        $segments = array_sum(array_map(fn ($r) => $r->segments, $included));

        return view('sms::pages.bulk', [
            'types' => BulkSender::TYPES, 'kind' => $kind, 'facility' => $facility, 'days' => $days,
            'facilities' => Prescription::query()->distinct()->orderBy('facility')->pluck('facility'),
            'rows' => $rows, 'template' => $template, 'included' => $included,
            'rxTotal' => array_sum(array_map(fn ($r) => count($r->rx_numbers), $rows)),
            'segments' => $segments, 'cost' => $segments * config('sms.rate_per_segment'),
            'unmergedTexts' => array_sum(array_map(fn ($r) => count($r->rx_numbers), $included)),
            'unmergedSegments' => array_sum(array_map(fn ($r) => count($r->rx_numbers) * $r->single_rx_segments, $included)),
            'quietText' => Clock::quietLabel(), 'canBulk' => Roles::canBulk($request->user()),
            'fromNumber' => config('sms.twilio.from') ?: config('sms.store.phone'),
        ]);
    }

    public function bulkPost(Request $request)
    {
        if (! Roles::canBulk($request->user())) {
            return redirect()->route('sms.bulk')->with('sms_error', 'Only pharmacists and managers can send in bulk.');
        }
        [$kind, $facility, $days] = $this->bulkParams($request);
        $ids = array_map('intval', (array) $request->input('patient', []));
        [$template, $rows] = $this->bulk->build($kind, $facility ?: null, $days, $request->user());
        $chosen = array_values(array_filter($rows, fn ($r) => ! $r->reason && in_array($r->patient->id, $ids, true)));

        if ($request->input('action') === 'send') {
            if (! $request->boolean('confirm')) {
                return redirect()->route('sms.bulk', compact('kind', 'facility', 'days'))
                    ->with('sms_error', 'Tick the box to confirm you checked the recipients and message.');
            }
            $codes = array_filter(array_map('strval', (array) $request->input('pickup_code', [])), fn ($c) => trim($c) !== '');
            foreach ($codes as $pid => $c) {
                try {
                    \Boca\Sms\Support\PickupCode::clean($c);
                } catch (\Boca\Sms\Exceptions\SendBlocked $e) {
                    $who = collect($rows)->first(fn ($r) => $r->patient->id === (int) $pid)?->patient->name ?? 'a patient';
                    // Show the review page again with the typed codes kept, so nothing has to be re-entered.
                    session()->now('sms_error', "Pickup code for $who: ".$e->getMessage());
                    $request->merge(['action' => null]);

                    return $this->bulkPost($request);
                }
            }
            [$sent, $failed, $when] = $this->bulk->send($kind, $ids, $request->user(), $facility ?: null, $days, $codes);
            $redirect = redirect()->route('sms.logs', ['kind' => $template?->name])
                ->with($when ? 'sms_info' : 'sms_success', $when
                    ? "It's quiet hours, so $sent texts are scheduled for ".Clock::show($when, 'g:i A').'.'
                    : "$sent texts sent. Delivery receipts are in Logs.");
            if ($failed) {
                $redirect->with('sms_error', implode(' · ', $failed));
            }

            return $redirect;
        }

        $segments = array_sum(array_map(fn ($r) => $r->segments, $chosen));

        return view('sms::pages.bulk-confirm', [
            'kind' => $kind, 'label' => BulkSender::TYPES[$kind]['label'], 'facility' => $facility, 'days' => $days,
            'chosen' => $chosen, 'excluded' => array_values(array_filter($rows, fn ($r) => (bool) $r->reason)),
            'template' => $template, 'segments' => $segments, 'cost' => $segments * config('sms.rate_per_segment'),
            'quiet' => Clock::inQuietHours(),
            'usesCode' => $template && (\Boca\Sms\Support\PickupCode::needed($template->body_en) || \Boca\Sms\Support\PickupCode::needed($template->body_es)),
            'codes' => (array) $request->input('pickup_code', []),
        ]);
    }
}
