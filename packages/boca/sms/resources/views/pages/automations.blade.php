@extends(config('sms.layout') ?: 'sms::layouts.standalone')
@section('title', 'Automations')
@section(config('sms.layout_section', 'content'))
<div class="sms-app">
@include('sms::partials.top')
<div class="sms-page">
  <div class="sms-head">
    <div><h1>Automations</h1><p>Texts that go out on their own when a prescription changes in PMP. {{ $quietText }}: anything triggered then waits until morning. Prescriptions that become ready within {{ $settings->merge_window_minutes }} minutes of each other go out as one text.</p></div>
    <form method="post" action="{{ route('sms.automations.update') }}">@csrf<button class="btn btn-outline-secondary" name="action" value="run"><i class="fas fa-play"></i> Run now</button></form>
  </div>
  @if ($mergedSaved > 0)<div class="banner info"><i class="fas fa-compress-alt"></i><span>Merging prescriptions into one text per patient saved {{ $mergedSaved }} {{ \Illuminate\Support\Str::plural('text', $mergedSaved) }} in the last 30 days.</span></div>@endif
  <div class="sms-cards">
  @foreach ($autos as $a)
    <div class="sms-panel auto {{ $a->enabled ? '' : 'off' }} d-grid gap-2">
      <div class="ah">
        <span class="ic"><i class="fas {{ ['ready_for_pickup' => 'fa-box', 'not_picked_up' => 'fa-hourglass-half', 'after_hours' => 'fa-moon'][$a->key] ?? 'fa-ban' }}"></i></span>
        <div class="flex-grow-1"><h3>{{ $a->name }}</h3><div class="small text-muted">{{ $a->trigger }}</div></div>
        <form method="post" action="{{ route('sms.automations.update') }}">@csrf<input type="hidden" name="key" value="{{ $a->key }}">
          @if ($a->locked)<span class="tag neu"><i class="fas fa-lock"></i>Always on</span>
          @else<button class="btn btn-sm {{ $a->enabled ? 'btn-primary' : 'btn-outline-secondary' }}" name="action" value="toggle" @disabled(! $smsIsManager)>{{ $a->enabled ? 'On' : 'Off' }}</button>@endif
        </form>
      </div>
      <p class="small mb-0">{{ $a->description }}</p>
      <div class="small text-muted">{{ $a->enabled ? $a->sent_30.' sent in the last 30 days' : 'Off' }}</div>
      @unless ($a->locked)
        <form method="post" action="{{ route('sms.automations.update') }}" class="d-flex align-items-center gap-2">@csrf
          <input type="hidden" name="key" value="{{ $a->key }}"><input type="hidden" name="action" value="template">
          <label class="small text-muted" for="tpl-{{ $a->key }}">Template</label>
          <select id="tpl-{{ $a->key }}" name="template_id" class="form-select form-select-sm" data-autosubmit @disabled(! $smsIsManager)>
            @foreach ($templates as $t)<option value="{{ $t->id }}" @selected($a->template_id === $t->id)>{{ $t->name }}</option>@endforeach
          </select></form>
      @endunless
    </div>
  @endforeach
  </div>
  <div class="sms-panel small text-muted">
    <h2 class="mb-2">How automations run</h2>
    On the server, Laravel's scheduler runs <code>sms:run-automations</code> every minute (keep <code>php artisan schedule:work</code> running, or add the usual cron line for <code>schedule:run</code>).
    On your computer you can press <b>Run now</b> after a prescription changes, or run <code>php artisan sms:run-automations --loop</code>.
  </div>
</div>
</div>
@endsection
