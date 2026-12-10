{{-- Pickup code field. Shows only while the message contains {pickup_code} (sms.js toggles it).
     Empty = made automatically at the moment of sending. Typed = that code is used instead. --}}
@php($auto = $patient ? \Boca\Sms\Support\PickupCode::make($patient) : null)
<div class="pickup-row" data-pickup-hint hidden>
  <label class="form-label mb-0" for="{{ $id }}"><i class="fas fa-key"></i> Pickup code</label>
  <input id="{{ $id }}" name="pickup_code" class="form-control form-control-sm pickup-input" maxlength="14" autocomplete="off" spellcheck="false"
         value="{{ $value ?? '' }}" placeholder="{{ $auto ?? 'Auto' }}" data-pickup-auto="{{ $auto ?? 'XX0000' }}" aria-describedby="{{ $id }}-note">
  <button type="button" class="btn btn-sm btn-outline-secondary" data-pickup-reset title="Clear your code and go back to the automatic one"><i class="fas fa-undo"></i> Automatic</button>
  <span class="small text-muted" id="{{ $id }}-note">
    <span data-pickup-mode="auto">@if ($auto)Made when the text goes out from {{ $patient->name }}'s initials and the New York time. Sent now it would be <b>{{ $auto }}</b>. Type in the box to use your own code.@else Link a patient first, or type a code yourself.@endif</span>
    <span data-pickup-mode="manual" hidden>Your code is used instead of the automatic one.</span>
  </span>
</div>
