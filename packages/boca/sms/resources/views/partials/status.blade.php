@php
    $map = ['queued' => ['fa-clock', 'Queued', 'neu'], 'scheduled' => ['fa-calendar', 'Scheduled', 'warn'], 'sent' => ['fa-check', 'Sent', 'neu'],
        'delivered' => ['fa-check-double', 'Delivered', 'ok'], 'read' => ['fa-check-double', 'Read', 'ok'], 'failed' => ['fa-exclamation-circle', 'Failed', 'bad'],
        'blocked' => ['fa-ban', 'Blocked', 'bad'], 'received' => ['fa-arrow-down', 'Received', 'neu']];
    [$icon, $label, $css] = $map[$status ?? ''] ?? ['fa-question', $status ?: '—', 'neu'];
@endphp
<span class="tag {{ $css }}"><i class="fas {{ $icon }}"></i>{{ $label }}</span>
