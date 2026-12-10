@extends(config('sms.layout') ?: 'sms::layouts.standalone')
@section('title', 'Bulk send')
@section(config('sms.layout_section', 'content'))
<div class="sms-app">
@include('sms::partials.top')
<div class="sms-page">
  <div class="sms-head">
    <div><h1>Send</h1><p>Text one patient, or everyone whose prescriptions reached a status. Each patient gets one text, in their language.</p></div>
    <div class="seg"><a href="{{ route('sms.bulk') }}" class="on">By prescription status</a><a href="{{ route('sms.send') }}">One patient</a></div>
  </div>

  <form method="get" class="sms-panel row g-3 align-items-end">
    <div class="col-md-3"><label class="form-label" for="sms-kind">Prescriptions that are</label>
      <select id="sms-kind" name="kind" class="form-select" data-autosubmit>@foreach ($types as $k => $v)<option value="{{ $k }}" @selected($k === $kind)>{{ $v['label'] }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label" for="sms-fac">Facility</label>
      <select id="sms-fac" name="facility" class="form-select" data-autosubmit><option value="">All facilities</option>@foreach ($facilities as $fa)<option @selected($fa === $facility)>{{ $fa }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label" for="sms-days">Status reached</label>
      <select id="sms-days" name="days" class="form-select" data-autosubmit>
        <option value="1" @selected($days === 1)>Today</option><option value="3" @selected($days === 3)>Last 3 days</option><option value="7" @selected($days === 7)>Last 7 days</option></select></div>
    <div class="col-md-3"><span class="form-label d-block">Template</span><span class="tag info" style="font-size:.85rem;padding:.35rem .6rem"><i class="fas fa-file-alt"></i>{{ $template?->name ?? 'No active template with this name' }} · EN and ES</span></div>
  </form>

  <div class="sumbar">
    <div><span class="big">{{ $rxTotal }}</span>prescriptions</div><i class="fas fa-arrow-right arrow"></i>
    <div><span class="big">{{ count($rows) }}</span>patients</div><i class="fas fa-arrow-right arrow"></i>
    <div><span class="big">{{ count($included) }}</span>texts to send</div>
    <div class="cost">{{ $segments }} segments · about ${{ number_format($cost, 2) }}<br><span class="text-muted">One text per prescription would be {{ $unmergedTexts }} texts, {{ $unmergedSegments }} segments</span></div>
  </div>

  <form method="post" action="{{ route('sms.bulk.post') }}">@csrf
    <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="facility" value="{{ $facility }}"><input type="hidden" name="days" value="{{ $days }}">
    <div class="sms-panel p-0"><div class="table-responsive">
      <table class="table table-hover js-datatable">
        <thead><tr><th>Send</th><th>Patient</th><th class="num">Rx</th><th>Language</th><th>Message</th><th class="num">Segments</th><th>Status</th></tr></thead>
        <tbody>
        @foreach ($rows as $r)
          <tr class="{{ $r->reason ? 'off' : '' }}">
            <td>@unless ($r->reason)<input type="checkbox" class="form-check-input" name="patient[]" value="{{ $r->patient->id }}" checked aria-label="Include {{ $r->patient->name }}">@endunless</td>
            <td><b>{{ $r->patient->name }}</b><div class="small text-muted">{{ $r->patient->masked_phone }}</div></td>
            <td class="num">{{ count($r->rx_numbers) }}</td><td>{{ $r->patient->language_label }}</td>
            <td class="msgcell" title="{{ $r->text }}">{{ $r->text }}</td><td class="num">{{ $r->segments }}</td>
            <td>@if ($r->reason)<span class="tag {{ str_starts_with($r->reason, 'Already') ? 'neu' : 'bad' }}">{{ $r->reason }}</span>@else<span class="tag info">Will send</span>@endif</td>
          </tr>
        @endforeach
        </tbody>
      </table>
      @if (empty($rows))<p class="text-muted text-center p-4 mb-0">No prescriptions match. Try another status or date range.</p>@endif
    </div></div>
    <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between mt-3">
      <span class="small text-muted"><i class="fas fa-lock"></i> Sent from {{ $fromNumber }}, set in the server's .env file. {{ $quietText }}: anything sent then waits until morning.</span>
      @if ($canBulk)<button class="btn btn-primary" name="action" value="review" @disabled(empty($included))><i class="fas fa-paper-plane"></i> Review and send</button>
      @else<span class="tag warn">Only pharmacists and managers can send in bulk</span>@endif
    </div>
  </form>
</div>
</div>
@endsection
