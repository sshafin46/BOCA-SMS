@extends(config('sms.layout') ?: 'sms::layouts.standalone')
@section('title', 'Send')
@section(config('sms.layout_section', 'content'))
<div class="sms-app">
@include('sms::partials.top')
<div class="sms-page">
  <div class="sms-head">
    <div><h1>Send</h1><p>Text one patient, or everyone whose prescriptions reached a status. Each patient gets one text, in their language.</p></div>
    <div class="seg"><a href="{{ route('sms.bulk') }}">By prescription status</a><a href="{{ route('sms.send') }}" class="on">One patient</a></div>
  </div>

  @if (! $patient && ! $phone)
    <div class="sms-panel" style="max-width:680px">
      <form method="get"><label class="form-label" for="sms-q">Patient name or mobile number</label>
        <div class="input-group"><span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
          <input id="sms-q" name="q" type="search" value="{{ $q }}" class="form-control" placeholder="Maria Gonzalez or (347) 555-0142" autocomplete="off" autofocus>
          <button class="btn btn-primary">Search</button></div></form>
      <div class="picklist mt-3">
        @forelse ($results as $x)
          <a href="{{ route('sms.send', ['patient' => $x->id]) }}"><b>{{ $x->name }}</b> <span class="small text-muted">· {{ $x->masked_phone }} · DOB {{ $x->dob ? $x->dob->format('m/d/Y') : '—' }}</span></a>
        @empty
          @if ($newNumber)
            <div class="banner warn"><i class="fas fa-question-circle"></i><span>No patient has this number. You can text it as an unverified number, without prescription details.</span>
              <a class="btn btn-sm btn-outline-secondary" href="{{ route('sms.send', ['phone' => $newNumber]) }}">Text this number</a></div>
          @elseif ($q)
            <p class="small text-muted mb-0">No patient found. Enter all 10 digits to text a new number.</p>
          @else
            <p class="small text-muted mb-0">Search by name or at least 3 digits of the phone number.</p>
          @endif
        @endforelse
      </div>
    </div>
  @else
    <div class="sms-panel d-flex flex-wrap gap-3 align-items-center">
      <div><b>{{ $patient ? $patient->name : \Boca\Sms\Support\Phone::pretty($phone) }}</b>
        <div class="small text-muted">{{ $patient ? $patient->masked_phone.' · Prefers '.$patient->language_label : 'Unverified number' }}</div></div>
      <div class="d-flex gap-2 flex-wrap">
        @if ($patient && $patient->opted_out)<span class="tag bad">Opted out</span>@elseif ($patient && $patient->is_landline)<span class="tag bad">Landline</span>@elseif ($patient)<span class="tag ok">Text consent</span>@endif
        @if ($patient && $patient->marketing_consent)<span class="tag neu">Marketing OK</span>@endif
      </div>
      <a class="btn btn-sm btn-outline-secondary ms-auto" href="{{ route('sms.send') }}">Change</a>
    </div>

    @if ($state['lock'])
      <div class="banner bad"><i class="fas fa-ban"></i><span>{{ $state['lock'] }}</span></div>
    @else
      <div class="sms-grid-2">
        <div class="sms-panel d-grid gap-3">
          <form method="get" class="row g-2">
            @if ($patient)<input type="hidden" name="patient" value="{{ $patient->id }}">@else<input type="hidden" name="phone" value="{{ $phone }}">@endif
            <div class="col-md-8"><label class="form-label" for="sms-tpl">Template</label>
              <select id="sms-tpl" name="tpl" class="form-select js-select2" data-autosubmit>
                <option value="">Write my own</option>
                @foreach ($grouped as $g => $items)
                  <optgroup label="{{ $g }}">@foreach ($items as $t)<option value="{{ $t->id }}" @selected(($draft['template_id'] ?? null) == $t->id) @disabled($t->blocked)>{{ $t->name }}{{ $t->blocked ? ' (no marketing consent)' : '' }}</option>@endforeach</optgroup>
                @endforeach
              </select></div>
            <div class="col-md-4"><label class="form-label" for="sms-lang">Language</label>
              <select id="sms-lang" name="lang" class="form-select" data-autosubmit><option value="en" @selected($lang === 'en')>English</option><option value="es" @selected($lang === 'es')>Spanish</option></select></div>
          </form>
          <form method="post" action="{{ route('sms.send.post') }}" class="d-grid gap-2">@csrf
            @if ($patient)<input type="hidden" name="patient_id" value="{{ $patient->id }}">@else<input type="hidden" name="phone" value="{{ $phone }}">@endif
            <input type="hidden" name="template_id" value="{{ $draft['template_id'] ?? '' }}"><input type="hidden" name="template_text" value="{{ $draft['template_text'] ?? '' }}">
            @if (! empty($draft['confirm_drug']))<input type="hidden" name="confirm_drug" value="1">@endif
            <label class="form-label mb-0" for="sms-body">Message</label>
            <textarea id="sms-body" name="body" rows="5" class="form-control" data-count="sms-count" data-preview="sms-prev">{{ $draft['body'] ?? '' }}</textarea>
            @include('sms::partials.pickup-code', ['patient' => $patient, 'id' => 'sms-pickup', 'value' => $draft['pickup_code'] ?? ''])
            <div class="d-flex align-items-center gap-2"><span class="small text-muted me-auto" id="sms-count"></span><button class="btn btn-primary"><i class="fas fa-paper-plane"></i> Send</button></div>
          </form>
        </div>
        <div class="sms-panel d-grid gap-2"><h2>What the patient sees</h2>
          <div class="phone-prev"><div class="bub" id="sms-prev">{{ $draft['body'] ?? '' }}</div></div>
          <p class="small text-muted mb-0"><i class="fas fa-lock"></i> Sent {{ $smsTestMode ? 'in test mode (written to the log, nothing leaves the server)' : 'through Twilio' }}.</p>
        </div>
      </div>
    @endif
  @endif
</div>
</div>
@endsection
