@extends(config('sms.layout') ?: 'sms::layouts.standalone')
@section('title', 'Inbox')
@section(config('sms.layout_section', 'content'))
<div class="sms-app">
@include('sms::partials.top')
<div class="sms-inbox {{ config('sms.layout') ? 'embedded' : '' }} {{ request()->route('conversation') ? 'open' : '' }}" data-refresh>

  {{-- Conversation list --}}
  <section class="inbox-list" aria-label="Conversations">
    <div class="head">
      <form method="get" action="{{ route('sms.inbox') }}" class="input-group input-group-sm">
        <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
        <input type="hidden" name="f" value="{{ $f }}">
        <input type="search" name="q" value="{{ $q }}" class="form-control" placeholder="Search name or phone" aria-label="Search conversations">
      </form>
      <div class="seg">
        @foreach ($filters as $key => $label)
          <a href="{{ route('sms.inbox', array_filter(['f' => $key, 'q' => $q])) }}" class="{{ $f === $key ? 'on' : '' }}">{{ $label }}<span class="n">{{ $counts[$key] }}</span></a>
        @endforeach
      </div>
    </div>
    <div class="items">
      @forelse ($convs as $c)
        @php($m = $c->lastMessage())
        <a href="{{ route('sms.conversation', [$c, 'f' => $f]) }}" class="conv {{ $conv && $c->id === $conv->id ? 'on' : '' }} {{ $c->unread ? 'unread' : '' }}">
          <span class="nm">{{ $c->display_name }}</span>
          <span class="tm">@if($c->channel === 'whatsapp')<i class="fab fa-whatsapp text-success"></i>@else<i class="fas fa-sms text-muted"></i>@endif {{ $m ? \Boca\Sms\Support\Clock::show($m->created_at, \Boca\Sms\Support\Clock::local($m->created_at)->isToday() ? 'g:i A' : 'M j') : '' }}</span>
          <span class="pv">@if($m){{ $m->direction === 'note' ? 'Note: ' : ($m->direction === 'out' ? 'Sent: ' : '') }}{{ $m->body }}@endif</span>
          <span>@if($c->unread)<span class="badge-n">{{ $c->unread }}</span>@endif</span>
          @if ($m && $m->status === 'failed')<span class="tags"><span class="tag bad"><i class="fas fa-exclamation-circle"></i>Failed</span></span>
          @elseif ($c->patient && $c->patient->opted_out)<span class="tags"><span class="tag neu"><i class="fas fa-ban"></i>Opted out</span></span>
          @elseif (! $c->patient)<span class="tags"><span class="tag warn">Unmatched number</span></span>
          @elseif ($c->assignee)<span class="tags"><span class="tag neu">{{ \Boca\Sms\Support\Roles::firstName($c->assignee) }}</span></span>@endif
        </a>
      @empty
        <p class="text-center text-muted p-4 mb-0">Nothing here. Every conversation is answered.</p>
      @endforelse
    </div>
  </section>

  {{-- Thread --}}
  <section class="thread">
  @if ($conv)
    <div class="th-head">
      <a class="btn btn-sm btn-outline-secondary back" href="{{ route('sms.inbox', ['f' => $f]) }}" aria-label="Back to conversations"><i class="fas fa-arrow-left"></i></a>
      <div class="th-id">
        <h2>{{ $conv->display_name }}</h2>
        <div class="sub">
          @if ($patient){{ $reveal ? $patient->pretty_phone : $patient->masked_phone }} · Prefers {{ $patient->language_label }}@else Number not linked to a patient @endif
        </div>
      </div>
      @if ($conv->channel === 'whatsapp')<span class="tag wa"><i class="fab fa-whatsapp"></i>WhatsApp</span>@else<span class="tag neu"><i class="fas fa-sms"></i>SMS</span>@endif
      @if ($conv->assignee)<span class="tag neu">Assigned to {{ $conv->assigned_to == auth()->id() ? 'you' : \Boca\Sms\Support\Roles::displayName($conv->assignee) }}</span>@endif
      <form method="post" action="{{ route('sms.conversation.action', $conv) }}" class="d-inline">@csrf
        @if ($conv->is_open)
          <button class="btn btn-sm btn-outline-secondary" name="action" value="resolve"><i class="fas fa-check"></i> Resolve</button>
        @else
          <button class="btn btn-sm btn-outline-secondary" name="action" value="reopen"><i class="fas fa-undo"></i> Reopen</button>
        @endif
      </form>
      <button class="btn btn-sm btn-outline-secondary ptoggle" type="button" data-toggle-panel><i class="fas fa-id-card"></i> {{ $patient ? 'Patient' : 'Link' }}</button>
    </div>

    <div class="msgs" id="sms-msgs">
      @forelse ($thread as $m)
        @if ($m->direction === 'system')
          <div class="sys">{{ $m->body }}</div>
        @elseif ($m->direction === 'note')
          <div class="m note"><div class="b"><i class="fas fa-sticky-note me-1"></i>{{ $m->body }}</div>
            <div class="meta">Internal note · {{ $m->sender ? \Boca\Sms\Support\Roles::displayName($m->sender) : 'Staff' }} · {{ \Boca\Sms\Support\Clock::show($m->created_at) }} · the patient can't see this</div></div>
        @elseif ($m->direction === 'in')
          <div class="m in"><div class="b">{{ $m->body }}</div><div class="meta">{{ \Boca\Sms\Support\Clock::show($m->created_at) }}</div></div>
        @else
          <div class="m out {{ $m->status === 'failed' ? 'failed' : '' }}"><div class="b">{{ $m->body }}</div>
            <div class="meta">{{ $m->sender_label }} · {{ \Boca\Sms\Support\Clock::show($m->created_at) }} · @include('sms::partials.status', ['status' => $m->status])
              @if ($m->status === 'scheduled' && $m->scheduled_for) for {{ \Boca\Sms\Support\Clock::show($m->scheduled_for, 'D M j, g:i A') }}@endif · {{ $m->segments }} seg
              @if ($m->pickup_code) · <span class="tag info" title="{{ $m->pickup_code_manual ? 'Typed by staff before sending' : 'Made automatically when this text was sent' }}"><i class="fas fa-key"></i>Pickup code {{ $m->pickup_code }}{{ $m->pickup_code_manual ? ' (edited)' : '' }}</span>@endif</div>
            @if ($m->error)<div class="err"><i class="fas fa-exclamation-circle"></i> {{ $m->error }}</div>@endif
          </div>
        @endif
      @empty
        <p class="text-muted text-center">No messages yet.</p>
      @endforelse
    </div>

    <div>
      @if ($state['lock'])<div class="banner bad"><i class="fas fa-ban"></i><span>{{ $state['lock'] }}</span></div>
      @elseif ($state['template_only'])<div class="banner warn"><i class="fas fa-lock"></i><span>WhatsApp's 24-hour window is closed. Only an approved template can be sent.</span></div>
      @elseif ($state['window_hours_left'])<div class="banner info"><i class="fas fa-hourglass-half"></i><span>WhatsApp window closes in about {{ $state['window_hours_left'] }} h. After that, only approved templates.</span></div>
      @elseif ($state['unverified'])<div class="banner warn"><i class="fas fa-question-circle"></i><span>Unverified number. Don't share prescription details until you link and verify the patient.</span></div>@endif

      @unless ($state['lock'])
      <form method="get" class="compose pb-0 border-top-0" style="border-top:1px solid var(--sms-line)">
        <input type="hidden" name="f" value="{{ $f }}">
        <div class="row-tools">
          <div style="min-width:260px;flex:1">
            <select name="tpl" class="form-select form-select-sm js-select2" data-autosubmit aria-label="Insert a template">
              <option value="">Insert a template…</option>
              @if ($suggested->isNotEmpty())
                <optgroup label="Suggested for this patient">@foreach ($suggested as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</optgroup>
              @endif
              @foreach ($grouped as $g => $items)
                <optgroup label="{{ $g }}">@foreach ($items as $t)<option value="{{ $t->id }}" @disabled($t->blocked)>{{ $t->name }}{{ $t->blocked ? ' (no marketing consent)' : '' }}</option>@endforeach</optgroup>
              @endforeach
            </select>
          </div>
          <select name="lang" class="form-select form-select-sm" style="width:auto" data-autosubmit aria-label="Template language">
            <option value="en" @selected($lang === 'en')>English</option>
            <option value="es" @selected($lang === 'es')>Spanish</option>
          </select>
        </div>
      </form>
      @endunless

      <form method="post" action="{{ route('sms.conversation.send', $conv) }}" class="compose" @if(! $state['lock']) style="border-top:0" @endif>@csrf
        <input type="hidden" name="template_id" value="{{ $draft['template_id'] ?? '' }}">
        <input type="hidden" name="template_text" value="{{ $draft['template_text'] ?? '' }}">
        @if (! empty($draft['confirm_drug']))<input type="hidden" name="confirm_drug" value="1">@endif
        <textarea id="sms-draft" name="body" class="form-control" rows="3" data-count="sms-count" aria-label="Message"
          placeholder="{{ $state['lock'] ? 'Write an internal note. The patient never sees it.' : ($state['template_only'] ? 'Pick an approved template above' : 'Write a message. Ctrl + Enter sends.') }}"
          @readonly($state['template_only'] && empty($draft['template_id']))>{{ $draft['body'] ?? '' }}</textarea>
        @include('sms::partials.pickup-code', ['patient' => $conv->patient, 'id' => 'sms-pickup', 'value' => $draft['pickup_code'] ?? ''])
        <div class="foot">
          @unless ($state['lock'])
            <label class="small text-muted d-flex align-items-center gap-2">Send later <input type="datetime-local" name="schedule_at" class="form-control form-control-sm" style="width:auto"></label>
          @endunless
          <span class="segcount" id="sms-count"></span>
          <button class="btn btn-outline-secondary" name="mode" value="note"><i class="fas fa-sticky-note"></i> Add as note</button>
          @unless ($state['lock'])<button class="btn btn-primary" name="mode" value="reply"><i class="fas fa-paper-plane"></i> Send</button>@endunless
        </div>
      </form>

      @if ($testMode)
      <form method="post" action="{{ route('sms.simulate') }}" class="sim">@csrf
        <i class="fas fa-flask"></i><b>Test mode:</b> pretend the patient replies
        <input type="hidden" name="phone" value="{{ $conv->phone }}"><input type="hidden" name="channel" value="{{ $conv->channel }}">
        <input name="body" class="form-control form-control-sm" placeholder="Try STOP, START, HELP or REFILL" aria-label="Simulated reply" required>
        <button class="btn btn-sm btn-outline-secondary">Receive</button>
      </form>
      @endif
    </div>
  @else
    <p class="text-muted text-center p-5">Pick a conversation</p>
  @endif
  </section>

  {{-- Patient panel --}}
  @if ($conv)
  <aside class="side" aria-label="Patient">
    <button class="btn btn-sm btn-outline-secondary ptoggle justify-self-end" type="button" data-toggle-panel aria-label="Close patient panel"><i class="fas fa-times"></i></button>
    @if ($patient)
      <div class="who"><h2>{{ $patient->name }}</h2><div class="small text-muted">DOB {{ $patient->dob ? $patient->dob->format('m/d/Y') : 'not on file' }}@if($patient->pmp_id) · PMP {{ $patient->pmp_id }}@endif</div></div>
      <dl class="kv">
        <dt>Mobile</dt>
        <dd>@if ($reveal){{ $patient->pretty_phone }}@else{{ $patient->masked_phone }} @if($smsCanBulk)<a href="{{ route('sms.conversation', [$conv, 'reveal' => 1, 'f' => $f]) }}" class="small">Show</a>@endif @endif</dd>
        <dt>Language</dt>
        <dd><form method="post" action="{{ route('sms.conversation.action', $conv) }}">@csrf<input type="hidden" name="action" value="language">
          <select name="language" class="form-select form-select-sm d-inline-block w-auto" data-autosubmit aria-label="Preferred language">
            <option value="en" @selected($patient->language === 'en')>English</option><option value="es" @selected($patient->language === 'es')>Spanish</option>
          </select></form></dd>
        @if ($patient->is_landline)<dt>Line type</dt><dd><span class="tag bad">Landline</span></dd>@endif
      </dl>
      <div><h3>Consent</h3><dl class="kv">
        <dt>Texts</dt><dd>@if ($patient->opted_out)<span class="tag bad">Opted out {{ \Boca\Sms\Support\Clock::show($patient->opted_out_at, 'M j') }}</span>@elseif ($patient->sms_consent)<span class="tag ok">Yes</span>@else<span class="tag neu">No</span>@endif</dd>
        <dt>WhatsApp</dt><dd><span class="tag {{ $patient->whatsapp_consent ? 'ok' : 'neu' }}">{{ $patient->whatsapp_consent ? 'Yes' : 'No' }}</span></dd>
        <dt>Marketing</dt><dd><span class="tag {{ $patient->marketing_consent ? 'ok' : 'neu' }}">{{ $patient->marketing_consent ? 'Yes' : 'No' }}</span></dd>
      </dl></div>
      <div><h3>Prescriptions</h3>
        @forelse ($patient->prescriptions as $rx)
          <div class="rxline"><span class="rx">Rx {{ $rx->rx_number }}</span><span class="tag {{ $rx->status === 'ready' ? 'ok' : ($rx->status === 'insurance_hold' ? 'warn' : 'neu') }}">{{ $rx->status_label }}</span></div>
        @empty
          <p class="small text-muted mb-0">No prescriptions synced from PMP.</p>
        @endforelse
        <p class="small text-muted mt-2 mb-0">Drug names stay in PMP so they don't end up in texts.</p>
      </div>
    @else
      <div><h3>Link this number</h3>
        <p class="small text-muted">{{ \Boca\Sms\Support\Phone::pretty($conv->phone) }} isn't on file. Find the patient to see their prescriptions and consent.</p>
        <form method="get" class="mb-2"><input type="hidden" name="f" value="{{ $f }}"><input type="search" name="lq" value="{{ $lq }}" class="form-control form-control-sm" placeholder="Patient name" aria-label="Find patient"></form>
        @if ($linkGuess->isNotEmpty() && ! $lq)<p class="small fw-semibold text-muted mb-1">Possible match from the message</p>@endif
        <div class="picklist">
          @foreach ($linkResults->isNotEmpty() ? $linkResults : $linkGuess as $x)
            <form method="post" action="{{ route('sms.conversation.action', $conv) }}">@csrf<input type="hidden" name="action" value="link"><input type="hidden" name="patient_id" value="{{ $x->id }}">
              <button><b>{{ $x->name }}</b><br><span class="small text-muted">DOB {{ $x->dob ? $x->dob->format('m/d/Y') : '—' }} · on file {{ $x->masked_phone }}</span></button></form>
          @endforeach
        </div>
      </div>
    @endif
    <div><h3>Conversation</h3>
      <form method="post" action="{{ route('sms.conversation.action', $conv) }}" class="mb-2">@csrf<input type="hidden" name="action" value="assign">
        <label class="form-label" for="sms-assign">Assigned to</label>
        <select id="sms-assign" name="user_id" class="form-select form-select-sm js-select2" data-autosubmit>
          <option value="">Unassigned</option>
          @foreach ($staff as $s)<option value="{{ $s->getKey() }}" @selected($conv->assigned_to == $s->getKey())>{{ \Boca\Sms\Support\Roles::displayName($s) }}</option>@endforeach
        </select></form>
      <div class="d-flex justify-content-between small"><span class="text-muted">Status</span><span class="tag {{ $conv->is_open ? 'info' : 'ok' }}">{{ $conv->is_open ? 'Open' : 'Resolved' }}</span></div>
    </div>
  </aside>
  @endif
</div>
</div>
@endsection
