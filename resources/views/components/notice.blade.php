@props(['tone' => 'info', 'title' => null])
@php
$tones = ['info' => 'border-iris/25 bg-lilac text-deep', 'warn' => 'border-warn/25 bg-warn-bg text-warn', 'plain' => 'border-line bg-surface text-muted'];
@endphp
<div {{ $attributes->class(['flex gap-3 rounded-card border p-4 text-sm leading-5', $tones[$tone]]) }} role="note">
    <x-icon name="info" class="mt-0.5" :size="18" />
    <div class="min-w-0">
        @if ($title)<p class="font-semibold">{{ $title }}</p>@endif
        {{ $slot }}
    </div>
</div>
