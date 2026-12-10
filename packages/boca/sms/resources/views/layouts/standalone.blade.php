<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'SMS') · BOCA Pharmacy Group</title>
<link rel="icon" type="image/svg+xml" href="{{ route('sms.asset', 'boca-icon.svg') }}">
@include('sms::partials.assets')
</head>
<body class="sms-standalone">
<div class="sms-app">
  <header class="sms-header">
    <a class="logo" href="{{ route('sms.inbox') }}" aria-label="BOCA Pharmacy Group, Patient Management Program">
      <img src="{{ route('sms.asset', 'boca-logo.svg') }}" alt="BOCA Pharmacy Group · Patient Management Program" width="380" height="46">
    </a>
    <div class="store"><i class="fas fa-store me-1 text-muted"></i> {{ config('sms.store.address') }}</div>
    <div class="tools">
      <a href="{{ route('sms.inbox') }}" title="Unread messages"><i class="far fa-comment-dots"></i> ({{ $smsUnread ?? 0 }})</a>
      <div class="user">
        <div><div class="who">{{ $smsUserName ?? '' }}</div><div class="role">{{ \Boca\Sms\Support\Roles::ALL[$smsRole ?? 'technician'] ?? '' }}</div></div>
        <form method="post" action="{{ route('sms.logout') }}">@csrf<button class="btn btn-sm btn-outline-secondary" title="Log out"><i class="fas fa-sign-out-alt"></i> Log out</button></form>
      </div>
    </div>
  </header>
  @yield(config('sms.layout_section', 'content'))
</div>
</body>
</html>
