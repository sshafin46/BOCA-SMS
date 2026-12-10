@extends(config('sms.layout') ?: 'sms::layouts.standalone')
@section('title', 'Settings')
@section(config('sms.layout_section', 'content'))
<div class="sms-app">
@include('sms::partials.top')
<div class="sms-page">
  <div class="sms-head"><div><h1>Settings</h1><p>Sending numbers, compliance rules and who can do what. Only managers can change them.</p></div></div>
  <form method="post" action="{{ route('sms.settings.update') }}">@csrf
  <fieldset @disabled(! $manager)>
  <div class="sms-cards">
    <div class="sms-panel"><h2>Numbers and provider</h2>
      <div class="lockrow"><span>Mode</span>@if($smsTestMode)<span class="tag warn">Test mode (nothing is sent)</span>@else<span class="tag ok">Twilio</span>@endif</div>
      <div class="lockrow"><span>Text number</span><span>{{ config('sms.twilio.from') ?: 'Not set' }} <i class="fas fa-lock text-muted"></i></span></div>
      <div class="lockrow"><span>WhatsApp number</span><span>{{ config('sms.twilio.whatsapp_from') ?: 'Not set' }} <i class="fas fa-lock text-muted"></i></span></div>
      <div class="lockrow"><span>Webhook address</span><span>{{ config('sms.public_url') ?: 'Not set' }}</span></div>
      <p class="small text-muted mt-2 mb-0">These come from the server's .env file, so they can't be changed by accident from this page.</p>
    </div>
    <div class="sms-panel d-grid gap-2"><h2>Quiet hours</h2>
      <p class="small text-muted mb-0">Automated and bulk texts triggered in this window wait until it ends. Replies to a patient who just texted are allowed.</p>
      <div class="row g-2"><div class="col"><label class="form-label" for="qs">From</label><input id="qs" type="time" name="quiet_start" value="{{ old('quiet_start', $s->quiet_start) }}" class="form-control"></div>
        <div class="col"><label class="form-label" for="qe">Until</label><input id="qe" type="time" name="quiet_end" value="{{ old('quiet_end', $s->quiet_end) }}" class="form-control"></div></div>
      <div class="lockrow"><span>Time zone</span><span>{{ config('sms.timezone') }}</span></div>
    </div>
    <div class="sms-panel d-grid gap-2"><h2>Store hours</h2>
      <p class="small text-muted mb-0">Texts that arrive outside these hours get the after-hours reply once per night.</p>
      <div class="row g-2"><div class="col"><label class="form-label" for="ot">Opens</label><input id="ot" type="time" name="open_time" value="{{ old('open_time', $s->open_time) }}" class="form-control"></div>
        <div class="col"><label class="form-label" for="ct">Closes</label><input id="ct" type="time" name="close_time" value="{{ old('close_time', $s->close_time) }}" class="form-control"></div></div>
      <label class="form-label" for="sh">Hours as patients read them</label><input id="sh" name="store_hours" value="{{ old('store_hours', $s->store_hours) }}" class="form-control">
    </div>
    <div class="sms-panel d-grid gap-2"><h2>Opt-out and consent</h2>
      <span class="form-label">Opt out</span><div class="kw">@foreach (\Boca\Sms\Services\Messenger::STOP_WORDS as $w)<span>{{ $w }}</span>@endforeach</div>
      <span class="form-label">Opt back in</span><div class="kw">@foreach (\Boca\Sms\Services\Messenger::START_WORDS as $w)<span>{{ $w }}</span>@endforeach</div>
      <label class="form-label" for="hr">HELP reply</label><textarea id="hr" name="help_reply" rows="2" class="form-control">{{ old('help_reply', $s->help_reply) }}</textarea>
      <div class="form-check"><input class="form-check-input" type="checkbox" checked disabled id="r1"><label class="form-check-label" for="r1">Block texts to opted-out patients (required)</label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" checked disabled id="r2"><label class="form-check-label" for="r2">Marketing only to patients with marketing consent (required)</label></div>
    </div>
    <div class="sms-panel d-grid gap-2"><h2>Sending rules</h2>
      <label class="form-label" for="mw">Merge prescriptions that become ready within (minutes)</label><input id="mw" type="number" min="0" max="240" name="merge_window_minutes" value="{{ old('merge_window_minutes', $s->merge_window_minutes) }}" class="form-control">
      <label class="form-label" for="cb">Ask for confirmation above this many patients</label><input id="cb" type="number" min="1" name="confirm_bulk_over" value="{{ old('confirm_bulk_over', $s->confirm_bulk_over) }}" class="form-control">
      <div class="form-check"><input class="form-check-input" type="checkbox" name="warn_on_drug_names" value="1" id="wd" @checked($s->warn_on_drug_names)><label class="form-check-label" for="wd">Warn when a text names a medication</label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="mask_phone_numbers" value="1" id="mp" @checked($s->mask_phone_numbers)><label class="form-check-label" for="mp">Mask phone numbers; showing a full number is logged</label></div>
      <div class="form-check"><input class="form-check-input" type="checkbox" checked disabled id="r3"><label class="form-check-label" for="r3">WhatsApp: templates only after 24 hours without a patient message (required)</label></div>
    </div>
    <div class="sms-panel d-grid gap-2"><h2>Pickup codes</h2>
      @php($order = \Boca\Sms\Support\PickupCode::order())
      <p class="small text-muted mb-0">Filled into <b>{pickup_code}</b> when a text goes out: two initials + the New York time in 12-hour format. Staff can still type their own code before sending.</p>
      <label class="form-label" for="pco">Initials</label>
      <select id="pco" name="pickup_code_order" class="form-select">
        <option value="first_last" @selected($order === 'first_last')>First name, then last name (TAVERAS GLENNI &rarr; GT)</option>
        <option value="last_first" @selected($order === 'last_first')>Last name, then first name (TAVERAS GLENNI &rarr; TG)</option>
      </select>
      <span class="form-label mb-0">Time</span>
      <div class="small">12-hour, no colon: 3:30 PM &rarr; <b>0330</b>, 11:05 AM &rarr; <b>1105</b></div>
      <p class="small mb-0">Right now TAVERAS GLENNI would get <b>{{ \Boca\Sms\Support\PickupCode::make(new \Boca\Sms\Models\Patient(['first_name' => 'Glenni', 'last_name' => 'Taveras'])) }}</b>.</p>
    </div>
  </div>
  @if ($manager)<div class="mt-3"><button class="btn btn-primary" name="action" value="settings"><i class="fas fa-save"></i> Save settings</button></div>@endif
  </fieldset>
  </form>

  <form method="post" action="{{ route('sms.settings.update') }}" class="sms-panel">@csrf
    <h2>Who can do what</h2>
    <p class="small text-muted">Technicians reply and add notes. Pharmacists can also send in bulk and see full numbers. Managers can also change templates, automations, settings and roles.</p>
    <div class="table-responsive"><table class="table table-hover js-datatable"><thead><tr><th>Staff</th><th>Email</th><th>Role</th></tr></thead><tbody>
      @foreach ($users as $u)
        <tr><td>{{ \Boca\Sms\Support\Roles::displayName($u) }}</td><td class="text-muted">{{ $u->email ?? '' }}</td>
          <td><select name="role[{{ $u->getKey() }}]" class="form-select form-select-sm w-auto" @disabled(! $manager) aria-label="Role for {{ \Boca\Sms\Support\Roles::displayName($u) }}">
            @foreach (\Boca\Sms\Support\Roles::ALL as $k => $l)<option value="{{ $k }}" @selected(($roles[$u->getKey()] ?? 'technician') === $k)>{{ $l }}</option>@endforeach</select></td></tr>
      @endforeach
    </tbody></table></div>
    @if ($manager)<button class="btn btn-primary mt-2" name="action" value="roles"><i class="fas fa-save"></i> Save roles</button>@endif
  </form>

  <div class="sms-panel"><h2>Recent audit events</h2>
    @forelse ($audit as $e)<div class="lockrow"><span>{{ $e->action }} · {{ $e->detail }}</span><span class="small text-muted">{{ $e->user ? \Boca\Sms\Support\Roles::displayName($e->user) : '' }} · {{ \Boca\Sms\Support\Clock::show($e->created_at) }}</span></div>
    @empty<p class="small text-muted mb-0">Nothing yet.</p>@endforelse
  </div>
</div>
</div>
@endsection
