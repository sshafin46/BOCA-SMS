{{-- Menu bar and messages. Included at the top of every SMS page. --}}
@if (config('sms.layout'))
  @include('sms::partials.assets')
@endif
@php($r = request()->route() ? request()->route()->getName() : '')
<nav class="sms-nav" aria-label="SMS">
  <a href="{{ route('sms.inbox') }}" class="{{ in_array($r, ['sms.inbox', 'sms.conversation']) ? 'active' : '' }}"><i class="fas fa-inbox"></i> Inbox @if($smsUnread)<span class="count">{{ $smsUnread }}</span>@endif</a>
  <a href="{{ route('sms.bulk') }}" class="{{ in_array($r, ['sms.bulk', 'sms.bulk.post', 'sms.send']) ? 'active' : '' }}"><i class="fas fa-paper-plane"></i> Send</a>
  <a href="{{ route('sms.automations') }}" class="{{ $r === 'sms.automations' ? 'active' : '' }}"><i class="fas fa-bolt"></i> Automations</a>
  <a href="{{ route('sms.templates') }}" class="{{ str_starts_with($r, 'sms.templates') ? 'active' : '' }}"><i class="fas fa-file-alt"></i> Templates</a>
  <a href="{{ route('sms.logs') }}" class="{{ $r === 'sms.logs' ? 'active' : '' }}"><i class="fas fa-receipt"></i> Logs</a>
  <a href="{{ route('sms.dashboard') }}" class="{{ $r === 'sms.dashboard' ? 'active' : '' }}"><i class="fas fa-chart-bar"></i> Dashboard</a>
  <a href="{{ route('sms.settings') }}" class="{{ $r === 'sms.settings' ? 'active' : '' }}"><i class="fas fa-sliders-h"></i> Settings</a>
  <span class="status">Server status: @if($smsTestMode)<b class="test">Test mode</b>@else<b>Connected</b>@endif</span>
</nav>
@php($flashes = array_filter(['success' => session('sms_success'), 'error' => session('sms_error'), 'warning' => session('sms_warning'), 'info' => session('sms_info')]))
@if ($flashes || $errors->any())
<div class="sms-flash" role="status">
  @foreach ($flashes as $type => $text)<div class="{{ $type }}">{{ $text }}</div>@endforeach
  @foreach ($errors->all() as $e)<div class="error">{{ $e }}</div>@endforeach
</div>
@endif
