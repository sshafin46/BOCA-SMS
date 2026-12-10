{{-- Styles and scripts. With SMS_LOAD_VENDOR_ASSETS=false the PMP's own Bootstrap, jQuery, DataTables and Select2 are used. --}}
@if (config('sms.load_vendor_assets'))
@foreach (config('sms.vendor_assets.css', []) as $href)<link rel="stylesheet" href="{{ $href }}">
@endforeach
@foreach (config('sms.vendor_assets.js', []) as $src)<script src="{{ $src }}"></script>
@endforeach
@endif
<link rel="stylesheet" href="{{ route('sms.asset', 'sms.css') }}">
<script src="{{ route('sms.asset', 'sms.js') }}" defer></script>
