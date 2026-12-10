@extends(config('sms.layout') ?: 'sms::layouts.standalone')
@section('title', 'Templates')
@section(config('sms.layout_section', 'content'))
<div class="sms-app">
@include('sms::partials.top')
<div class="sms-page">
  <div class="sms-head">
    <div><h1>Templates</h1><p>One template per situation, with English and Spanish versions. Patients get the version in their language.</p></div>
    @if ($manager)<a class="btn btn-primary" href="{{ route('sms.templates.create') }}"><i class="fas fa-plus"></i> New template</a>@endif
  </div>

  <div class="row g-3 align-items-start">
    <div class="col-lg-4 tlist">
      <div class="seg">
        @foreach (['active' => 'Active', 'draft' => 'Drafts', 'archived' => 'Archived'] as $k => $l)
          <a href="{{ route('sms.templates', ['status' => $k]) }}" class="{{ $status === $k ? 'on' : '' }}">{{ $l }}<span class="n">{{ $counts[$k] ?? 0 }}</span></a>
        @endforeach
      </div>
      <form method="get" action="{{ route('sms.templates') }}" class="mt-2"><input type="hidden" name="status" value="{{ $status }}">
        <input name="q" type="search" value="{{ $q }}" class="form-control form-control-sm" placeholder="Search templates" aria-label="Search templates"></form>
      @forelse ($groups as $g => $items)
        <div class="grp">{{ $g }}</div>
        @foreach ($items as $x)
          <a class="titem {{ $t && $x->id === $t->id ? 'on' : '' }}" href="{{ route('sms.templates.edit', [$x, 'status' => $status, 'q' => $q ?: null]) }}">
            <b>{{ $x->name }}</b>
            <span class="tags">@if($x->kind === 'marketing')<span class="tag info">Marketing</span>@endif
              <span class="tag neu">EN {{ $x->seg_en }} {{ \Illuminate\Support\Str::plural('text', $x->seg_en) }}</span>
              @if ($x->body_es)<span class="tag neu">ES {{ $x->seg_es }} {{ \Illuminate\Support\Str::plural('text', $x->seg_es) }}</span>@else<span class="tag warn">No ES</span>@endif</span>
          </a>
        @endforeach
      @empty
        <p class="text-muted p-3 mb-0">No templates here.</p>
      @endforelse
    </div>

    <div class="col-lg-8">
    @if ($t)
      <form method="post" action="{{ route('sms.templates.update', [$t, 'status' => $status]) }}" class="sms-panel d-grid gap-3">@csrf
        @if ($t->status === 'archived' && $t->archived_reason)<div class="banner warn"><i class="fas fa-archive"></i><span>{{ $t->archived_reason }}</span></div>@endif
        @unless ($manager)<div class="banner info"><i class="fas fa-eye"></i><span>Read only. Ask a manager to change templates.</span></div>@endunless
        @if ($blockers)<div class="banner bad"><i class="fas fa-exclamation-circle"></i><span>Fix these before making the template active: {{ implode(' ', $blockers) }}</span></div>@endif
        <fieldset @disabled(! $manager) class="d-grid gap-3">
          <div class="row g-3">
            <div class="col-md-7"><label class="form-label" for="t-name">Name</label><input id="t-name" name="name" class="form-control" value="{{ old('name', $values->name) }}" required maxlength="80"></div>
            <div class="col-md-5"><label class="form-label" for="t-group">Group</label>
              <select id="t-group" name="group" class="form-select">@foreach (\Boca\Sms\Models\Template::GROUPS as $g)<option @selected(old('group', $values->group) === $g)>{{ $g }}</option>@endforeach</select></div>
            <div class="col-md-7"><label class="form-label" for="t-kind">Type</label>
              <select id="t-kind" name="kind" class="form-select">@foreach (\Boca\Sms\Models\Template::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind', $values->kind) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="col-md-5"><label class="form-label" for="t-status">Status</label>
              <select id="t-status" name="status" class="form-select">@foreach (\Boca\Sms\Models\Template::STATUSES as $k => $l)<option value="{{ $k }}" @selected(old('status', $values->status) === $k)>{{ $l }}</option>@endforeach</select></div>
          </div>
          <div class="d-flex flex-wrap gap-1 align-items-center small text-muted">Insert into the box you're typing in:
            @foreach ($variables as $v)<button type="button" class="btn btn-sm btn-outline-secondary varbtn" data-insert="{{ $v }}">{{ '{'.$v.'}' }}</button>@endforeach</div>
          <div><label class="form-label" for="t-en">English</label>
            <textarea id="t-en" name="body_en" rows="4" class="form-control" data-count="seg-en">{{ old('body_en', $values->body_en) }}</textarea><span class="small text-muted" id="seg-en"></span></div>
          <div><label class="form-label" for="t-es">Spanish</label>
            <textarea id="t-es" name="body_es" rows="4" class="form-control" data-count="seg-es">{{ old('body_es', $values->body_es) }}</textarea><span class="small text-muted" id="seg-es"></span></div>
        </fieldset>
        @if ($issues)
          <div class="d-grid gap-2">
          @foreach ($issues as [$level, $msg, $field])
            <div class="issue {{ $level === 'error' ? 'bad' : 'warn' }}"><i class="fas {{ $level === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle' }} mt-1"></i><span class="flex-grow-1">{{ $msg }}</span>
              @if ($manager && $field)<button class="btn btn-sm btn-outline-secondary" name="action" value="{{ $field === 'body_en' ? 'friendly_en' : 'friendly_es' }}">Make it 160-character friendly</button>@endif</div>
          @endforeach
          </div>
        @endif
        @if ($manager)
          <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-primary" name="action" value="save"><i class="fas fa-save"></i> Save</button>
            <button class="btn btn-outline-secondary" name="action" value="duplicate"><i class="fas fa-copy"></i> Duplicate</button>
            @if ($t->status !== 'archived')<button class="btn btn-outline-secondary" name="action" value="archive"><i class="fas fa-archive"></i> Archive</button>@endif
          </div>
        @endif
      </form>

      <div class="sms-panel d-grid gap-2 mt-3">
        <form method="get" class="d-flex align-items-center gap-2 flex-wrap"><input type="hidden" name="status" value="{{ $status }}"><h2 class="me-2">Preview for</h2>
          <select name="sample" class="form-select form-select-sm w-auto" data-autosubmit aria-label="Preview patient">
            @foreach ($samples as $p)<option value="{{ $p->id }}" @selected($sample && $p->id === $sample->id)>{{ $p->name }} ({{ $p->language_label }})</option>@endforeach
          </select></form>
        <div class="phone-prev"><div class="bub">{{ $preview }}</div></div>
        <p class="small text-muted mb-0">Filled with this patient's details and a sample pickup code.</p>
      </div>
    @else
      <div class="sms-panel text-muted">Pick a template to edit.</div>
    @endif
    </div>
  </div>
</div>
</div>
@endsection
