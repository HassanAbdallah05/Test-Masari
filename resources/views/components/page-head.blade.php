@props(['title', 'lead' => null, 'back' => null, 'backLabel' => null])
<div {{ $attributes->class('pt-8 pb-6 sm:pt-12 sm:pb-8') }}>
    @if ($back)
        <a href="{{ $back }}" class="link mb-4 inline-flex items-center gap-1.5 text-sm font-medium">
            <x-icon name="arrow" :size="16" class="rotate-180 rtl:rotate-0 rtl:scale-x-100" />{{ $backLabel ?? __('Back') }}
        </a>
    @endif
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="max-w-2xl min-w-0 flex-1 basis-64">
            <h1 class="h-page">{{ $title }}</h1>
            @if ($lead)<p class="lead mt-2">{{ $lead }}</p>@endif
        </div>
        @isset($actions)<div class="flex shrink-0 flex-wrap gap-2">{{ $actions }}</div>@endisset
    </div>
</div>
