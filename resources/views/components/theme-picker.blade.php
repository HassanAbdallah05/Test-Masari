@props(['up' => false])
@php
$themes = ['masari' => ['#1d4ed8', __('Masari')], 'chalk' => ['#eceff4', __('Chalk')], 'sand' => ['#f3ead9', __('Sand')], 'mint' => ['#ddf1e6', __('Mint')], 'sky' => ['#dcecf9', __('Sky')], 'rose' => ['#f8e1e8', __('Rose')], 'night' => ['#0f172a', __('Night')], 'dusk' => ['#2a2f63', __('Dusk')]];
@endphp
{{-- Theme: a palette button that opens a list of named themes, the current one ticked. --}}
<div {{ $attributes->class('relative') }} x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" aria-label="{{ __('Theme') }}" title="{{ __('Theme') }}"
        class="btn btn-quiet btn-sm gap-1.5 px-3"><x-icon name="palette" :size="18" /><span class="hidden sm:inline">{{ __('Theme') }}</span></button>
    <div x-cloak x-show="open" x-transition.duration.150ms role="menu" aria-label="{{ __('Theme') }}"
        class="absolute z-50 w-44 max-w-[calc(100vw-2rem)] rounded-card border border-line bg-surface p-1.5 shadow-md {{ $up ? 'bottom-full start-0 mb-2' : 'end-0 mt-2' }}">
        @foreach ($themes as $key => [$color, $label])
            <button type="button" role="menuitemradio" :aria-checked="$store.theme.current === '{{ $key }}'" @click="$store.theme.set('{{ $key }}'); open = false"
                class="flex w-full items-center gap-3 rounded-control px-2.5 py-2 text-start text-sm hover:bg-canvas">
                <span class="h-5 w-5 shrink-0 rounded-full border border-ink/15" style="background: {{ $color }}"></span>
                <span class="grow">{{ $label }}</span>
                <span x-cloak x-show="$store.theme.current === '{{ $key }}'" class="text-iris"><x-icon name="check" :size="16" /></span>
            </button>
        @endforeach
    </div>
</div>
