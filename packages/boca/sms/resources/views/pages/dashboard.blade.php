@extends(config('sms.layout') ?: 'sms::layouts.standalone')
@section('title', 'Dashboard')
@section(config('sms.layout_section', 'content'))
<div class="sms-app">
@include('sms::partials.top')
<div class="sms-page">
  <div class="sms-head">
    <div><h1>{{ $sent ? $deliveredPct.'% of texts arrived' : 'No texts sent yet in this period' }}</h1>
      <p>{{ $start->format('M j') }} to {{ $end->format('M j') }}.@if($mergedSaved > 0) Merging prescriptions per patient saved {{ $mergedSaved }} {{ \Illuminate\Support\Str::plural('text', $mergedSaved) }}.@endif Click a number to see those texts in Logs.</p></div>
    <form method="get"><select name="period" class="form-select w-auto" data-autosubmit aria-label="Period">
      <option value="30" @selected($period === '30')>Last 30 days</option><option value="7" @selected($period === '7')>Last 7 days</option><option value="month" @selected($period === 'month')>This month</option><option value="last" @selected($period === 'last')>Last month</option></select></form>
  </div>

  <div class="tiles">
    <a class="tile" href="{{ route('sms.logs') }}"><span class="l">Texts sent</span><span class="v">{{ number_format($sent) }}</span><span class="d">{{ number_format($segments) }} segments</span></a>
    <a class="tile" href="{{ route('sms.logs', ['f' => 'delivered']) }}"><span class="l">Delivered</span><span class="v">{{ $deliveredPct }}%</span><span class="d">{{ number_format($delivered) }} texts</span></a>
    <a class="tile" href="{{ route('sms.logs', ['f' => 'failed']) }}"><span class="l">Failed</span><span class="v">{{ number_format($failed) }}</span><span class="d">See reasons in Logs</span></a>
    <a class="tile" href="{{ route('sms.inbox', ['f' => 'all']) }}"><span class="l">Patient replies</span><span class="v">{{ number_format($received) }}</span><span class="d">Inbound texts</span></a>
    <div class="tile"><span class="l">Median first reply</span><span class="v">{{ $median !== null ? $median.' min' : '–' }}</span><span class="d">Staff, to patient texts</span></div>
    <div class="tile"><span class="l">Opt-outs</span><span class="v">{{ $optouts }}</span><span class="d">Replied STOP</span></div>
  </div>

  <div class="sms-grid-2">
    <div class="sms-panel d-grid gap-2"><h2>Texts per day</h2>
      <div class="legend"><span><i></i>Sent</span><span><i class="r"></i>Received</span></div>
      <div class="daybars" role="img" aria-label="Texts sent and received per day">
        @foreach ($days as $d)<div class="d" title="{{ $d['day']->format('M j') }}: {{ $d['sent'] }} sent, {{ $d['received'] }} received"><i style="height:{{ round($d['sent'] / $top * 100) }}%"></i><i class="r" style="height:{{ round($d['received'] / $top * 100) }}%"></i></div>@endforeach
      </div>
      <div class="daylab">@foreach ($days as $d)<span>{{ $loop->first || $d['day']->dayOfWeek === 1 ? $d['day']->format('j') : '' }}</span>@endforeach</div>
    </div>
    <div class="sms-panel d-grid gap-3 align-content-start"><h2>What was sent</h2>
      <div class="hbar">
        @forelse ($byKind as $k)<span>{{ $k->kind ?: 'Other' }}</span><span class="tr"><i style="width:{{ round($k->n / $kindMax * 100) }}%"></i></span><span class="num">{{ number_format($k->n) }}</span>
        @empty<span class="text-muted">Nothing yet</span>@endforelse
      </div>
      <h2>Cost</h2>
      <table class="table table-sm mb-0">
        <tr><td class="text-muted">Segments billed</td><td class="num">{{ number_format($segments) }}</td></tr>
        <tr><td class="text-muted">Estimated cost</td><td class="num">${{ number_format($cost, 2) }}</td></tr>
        <tr><td class="text-muted">Segments per text</td><td class="num">{{ $segPerText }}</td></tr>
      </table>
    </div>
  </div>

  <div class="sms-panel p-0"><h2 class="p-3 pb-0">Replies by staff</h2><div class="table-responsive p-2">
    <table class="table table-hover js-datatable"><thead><tr><th>Staff</th><th class="num">Conversations</th><th class="num">Texts sent</th></tr></thead><tbody>
      @foreach ($staff as $s)<tr><td>{{ $s->sender ? \Boca\Sms\Support\Roles::displayName($s->sender) : 'User #'.$s->sent_by }}</td><td class="num">{{ $s->conversations }}</td><td class="num">{{ $s->texts }}</td></tr>@endforeach
    </tbody></table>
    @if ($staff->isEmpty())<p class="text-muted px-3">No staff replies in this period.</p>@endif
  </div></div>

  <details class="sms-panel small"><summary class="fw-semibold">How each number is counted</summary><ul class="text-muted mt-2 mb-0">
    <li>Texts sent: outbound texts handed to the provider (sent, delivered, read or failed). Scheduled and blocked texts are not counted.</li>
    <li>Delivered: texts with a delivery receipt, divided by texts sent. In test mode every text counts as delivered.</li>
    <li>Patient replies: inbound texts and WhatsApp messages from any number.</li>
    <li>Prescription counts such as "Not picked up" are PMP numbers and belong in PMP reports.</li>
    <li>Cost uses SMS_RATE_PER_SEGMENT from the .env file.</li></ul></details>
</div>
</div>
@endsection
