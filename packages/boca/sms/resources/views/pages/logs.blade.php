@extends(config('sms.layout') ?: 'sms::layouts.standalone')
@section('title', 'Logs')
@section(config('sms.layout_section', 'content'))
<div class="sms-app">
@include('sms::partials.top')
<div class="sms-page">
  <div class="sms-head">
    <div><h1>Logs</h1><p>Every text sent, who sent it, whether it arrived, and why not. Times are Eastern.</p></div>
    <a class="btn btn-outline-secondary" href="{{ route('sms.logs.csv', request()->query()) }}"><i class="fas fa-download"></i> Download CSV</a>
  </div>
  <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <div class="seg">@foreach ($filters as $k => $l)<a href="{{ route('sms.logs', array_filter(['f' => $k, 'channel' => $channel, 'q' => $q, 'kind' => $kind])) }}" class="{{ $f === $k ? 'on' : '' }}">{{ $l }}<span class="n">{{ $counts[$k] }}</span></a>@endforeach</div>
    <form method="get" class="d-flex flex-wrap gap-2"><input type="hidden" name="f" value="{{ $f }}">
      <select name="channel" class="form-select form-select-sm w-auto" data-autosubmit aria-label="Channel"><option value="">All channels</option><option value="sms" @selected($channel === 'sms')>SMS</option><option value="whatsapp" @selected($channel === 'whatsapp')>WhatsApp</option></select>
      <select name="kind" class="form-select form-select-sm w-auto" data-autosubmit aria-label="Type"><option value="">All types</option>@foreach ($kinds as $k)<option @selected($k === $kind)>{{ $k }}</option>@endforeach</select>
      <input name="q" type="search" value="{{ $q }}" class="form-control form-control-sm w-auto" placeholder="Patient, phone, type or pickup code" aria-label="Search logs">
    </form>
  </div>
  <div class="sms-panel p-0"><div class="table-responsive">
    <table class="table table-hover">
      <thead><tr><th>Time (ET)</th><th>Patient</th><th>Channel</th><th>Type</th><th class="num">Rx</th><th>Sent by</th><th>Status</th><th>Message</th></tr></thead>
      <tbody>
      @forelse ($page as $m)
        @php($c = $m->conversation)
        <tr>
          <td class="text-nowrap">{{ \Boca\Sms\Support\Clock::show($m->created_at) }}</td>
          <td><a href="{{ route('sms.conversation', $c) }}"><b>{{ $c->display_name }}</b></a><div class="small text-muted">{{ \Boca\Sms\Support\Phone::mask($c->phone) }}</div></td>
          <td>{{ $c->channel === 'whatsapp' ? 'WhatsApp' : 'SMS' }}</td>
          <td>{{ $m->kind }}@if ($m->pickup_code)<div class="small text-muted"><i class="fas fa-key"></i> {{ $m->pickup_code }}{{ $m->pickup_code_manual ? ' · edited' : ' · auto' }}</div>@endif</td>
          <td class="num">{{ $m->rx_count ?: '–' }}@if($m->rx_count > 1) <span class="tag info">1 text</span>@endif</td>
          <td>{{ $m->sender_label }}</td>
          <td>@include('sms::partials.status', ['status' => $m->status])
            @if ($m->error)<div class="small text-danger mt-1">{{ $m->error }}</div>@endif
            @if ($m->status === 'failed')<form method="post" action="{{ route('sms.logs.retry') }}" class="mt-1">@csrf<button class="btn btn-sm btn-outline-secondary" name="retry" value="{{ $m->id }}"><i class="fas fa-redo"></i> Retry</button></form>@endif</td>
          <td><details><summary class="small text-muted">{{ $m->segments }} seg · {{ $m->encoding }}</summary><div class="small mt-1" style="max-width:360px;white-space:pre-wrap">{{ $m->body }}</div></details></td>
        </tr>
      @empty
        <tr><td colspan="8" class="text-center text-muted p-4">No texts match these filters.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div></div>
  @if ($page->hasPages())
    <div class="d-flex justify-content-end align-items-center gap-2 small">
      @if (! $page->onFirstPage())<a class="btn btn-sm btn-outline-secondary" href="{{ $page->previousPageUrl() }}">Newer</a>@endif
      <span class="text-muted">Page {{ $page->currentPage() }} of {{ $page->lastPage() }}</span>
      @if ($page->hasMorePages())<a class="btn btn-sm btn-outline-secondary" href="{{ $page->nextPageUrl() }}">Older</a>@endif
    </div>
  @endif
</div>
</div>
@endsection
