<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Log in · BOCA Pharmacy Group</title>
<link rel="icon" type="image/svg+xml" href="{{ route('sms.asset', 'boca-icon.svg') }}">
<link rel="stylesheet" href="{{ config('sms.vendor_assets.css.0') }}">
<link rel="stylesheet" href="{{ route('sms.asset', 'sms.css') }}"></head>
<body class="sms-app"><div class="sms-login"><form method="post" action="{{ route('sms.login.post') }}">@csrf
  <img src="{{ route('sms.asset', 'boca-logo.svg') }}" alt="BOCA Pharmacy Group · Patient Management Program" width="380" height="46">
  <p class="text-muted mb-0">Patient messaging. Log in with your staff account.</p>
  @if (session('sms_error'))<div class="banner bad">{{ session('sms_error') }}</div>@endif
  @foreach ($errors->all() as $e)<div class="banner bad">{{ $e }}</div>@endforeach
  <div><label class="form-label" for="u">Username or email</label><input id="u" name="username" value="{{ old('username') }}" class="form-control" autocomplete="username" required autofocus></div>
  <div><label class="form-label" for="p">Password</label><input id="p" name="password" type="password" class="form-control" autocomplete="current-password" required></div>
  <div class="form-check"><input class="form-check-input" type="checkbox" name="remember" value="1" id="rm"><label class="form-check-label" for="rm">Keep me signed in</label></div>
  <button class="btn btn-primary">Log in</button>
</form></div></body></html>
