@extends(config('sms.layout') ?: 'sms::layouts.standalone')
@section('title', 'Confirm bulk send')
@section(config('sms.layout_section', 'content'))
<div class="sms-app">
@include('sms::partials.top')
<div class="sms-page" style="max-width:760px">
  <div class="sms-head"><div><h1>Send {{ count($chosen) }} {{ \Illuminate\Support\Str::plural('text', count($chosen)) }}?</h1><p>Check who gets it and what it says. Nothing is sent until you confirm.</p></div></div>
  <div class="sms-panel d-grid gap-3">
    <table class="table table-sm mb-0">
      <tr><th class="text-muted fw-normal">Prescriptions</th><td>{{ $label }}</td></tr>
      <tr><th class="text-muted fw-normal">Facility</th><td>{{ $facility ?: 'All facilities' }}</td></tr>
      <tr><th class="text-muted fw-normal">Recipients</th><td>{{ count($chosen) }} {{ \Illuminate\Support\Str::plural('patient', count($chosen)) }}</td></tr>
      <tr><th class="text-muted fw-normal">Segments</th><td>{{ $segments }} · about ${{ number_format($cost, 2) }}</td></tr>
      <tr><th class="text-muted fw-normal">Left out</th><td>@forelse ($excluded as $r){{ $r->patient->name }} ({{ $r->reason }})@if(! $loop->last), @endif @empty None @endforelse</td></tr>
    </table>
    @if ($quiet)<div class="banner warn"><i class="fas fa-moon"></i><span>It's quiet hours. These texts will be scheduled for the morning instead of sent now.</span></div>@endif
    @if ($chosen)
      <div><span class="form-label d-block">Example, as {{ $chosen[0]->patient->name }} will see it</span><div class="phone-prev" style="min-height:0"><div class="bub">{{ $chosen[0]->text }}</div></div></div>
    @endif
    <form method="post" action="{{ route('sms.bulk.post') }}" class="d-grid gap-3">@csrf
    @if ($usesCode)
      <div class="d-grid gap-2">
        <div><span class="form-label d-block mb-0"><i class="fas fa-key"></i> Pickup codes</span>
          <span class="small text-muted">Made for each patient when their text goes out: initials + New York time{{ $quiet ? ' (the morning send time, since it\'s quiet hours)' : '' }}. Leave a box empty to keep the automatic code, or type your own.</span></div>
        <div class="sms-table-wrap" style="max-height:320px;overflow:auto">
          <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Patient</th><th>Rx</th><th>Automatic code (now)</th><th style="width:11rem">Your code</th></tr></thead>
            <tbody>@foreach ($chosen as $r)
              @php($auto = \Boca\Sms\Support\PickupCode::make($r->patient))
              <tr><td>{{ $r->patient->name }}</td><td>{{ count($r->rx_numbers) }}</td><td class="text-muted">{{ $auto }}</td>
                <td><input name="pickup_code[{{ $r->patient->id }}]" value="{{ $codes[$r->patient->id] ?? '' }}" class="form-control form-control-sm pickup-input" maxlength="14" autocomplete="off" spellcheck="false" placeholder="{{ $auto }}" aria-label="Pickup code for {{ $r->patient->name }}"></td></tr>
            @endforeach</tbody>
          </table>
        </div>
      </div>
    @else
      <details><summary>All {{ count($chosen) }} recipients</summary><ul class="small mt-2 mb-0">@foreach ($chosen as $r)<li>{{ $r->patient->name }} · {{ count($r->rx_numbers) }} Rx · {{ $r->patient->language_label }}</li>@endforeach</ul></details>
    @endif
      <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="facility" value="{{ $facility }}"><input type="hidden" name="days" value="{{ $days }}">
      @foreach ($chosen as $r)<input type="hidden" name="patient[]" value="{{ $r->patient->id }}">@endforeach
      <div class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" id="sms-confirm" data-enables="sms-go"><label class="form-check-label" for="sms-confirm">I checked the recipients and the message</label></div>
      <div class="d-flex justify-content-end gap-2">
        <a class="btn btn-outline-secondary" href="{{ route('sms.bulk', ['kind' => $kind, 'facility' => $facility, 'days' => $days]) }}">Back</a>
        <button class="btn btn-primary" id="sms-go" name="action" value="send"><i class="fas fa-paper-plane"></i> Send {{ count($chosen) }} {{ \Illuminate\Support\Str::plural('text', count($chosen)) }}</button>
      </div>
    </form>
  </div>
</div>
</div>
@endsection
