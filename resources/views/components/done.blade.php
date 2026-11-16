@props(['title', 'journey' => null])
{{-- Closure after a group of actions: what was just completed, and what comes next. --}}
<section {{ $attributes->class('card border-ok/30 sm:p-7') }} role="status">
    <div class="flex items-start gap-4">
        <span class="done-check flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-ok-bg text-ok"><x-icon name="check" :size="26" /></span>
        <div class="min-w-0 grow">
            <h2 class="text-xl leading-7 font-semibold">{{ $title }}</h2>
            @if (trim($slot))<div class="mt-1 leading-6 text-deep">{{ $slot }}</div>@endif
        </div>
    </div>
    @if ($journey)<x-journey :at="$journey" class="mt-5 border-t border-line pt-4" />@endif
    @isset($actions)<div class="mt-5 flex flex-wrap gap-2">{{ $actions }}</div>@endisset
</section>
