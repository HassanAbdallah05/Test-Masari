@props(['items'])
{{-- Previous and next for a paginated list, with which rows are showing. Hidden when everything fits on one page. --}}
@if ($items->hasPages())
<nav {{ $attributes->class('mt-3 flex items-center justify-between gap-3 text-sm') }} aria-label="{{ __('Pages') }}">
    <p class="text-muted">{{ __(':from–:to of :total', ['from' => $items->firstItem(), 'to' => $items->lastItem(), 'total' => $items->total()]) }}</p>
    <div class="flex gap-2">
        @if ($items->onFirstPage())<span class="btn btn-white btn-sm pointer-events-none opacity-50" aria-disabled="true">{{ __('Previous') }}</span>
        @else<a href="{{ $items->previousPageUrl() }}" class="btn btn-white btn-sm" rel="prev">{{ __('Previous') }}</a>@endif
        @if ($items->hasMorePages())<a href="{{ $items->nextPageUrl() }}" class="btn btn-white btn-sm" rel="next">{{ __('Next') }}</a>
        @else<span class="btn btn-white btn-sm pointer-events-none opacity-50" aria-disabled="true">{{ __('Next') }}</span>@endif
    </div>
</nav>
@endif
