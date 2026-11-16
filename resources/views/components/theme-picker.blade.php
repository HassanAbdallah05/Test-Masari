@php
$themes = ['masari' => ['#1d4ed8', __('Masari')], 'chalk' => ['#eceff4', __('Chalk')], 'sand' => ['#f3ead9', __('Sand')], 'mint' => ['#ddf1e6', __('Mint')], 'sky' => ['#dcecf9', __('Sky')], 'rose' => ['#f8e1e8', __('Rose')], 'night' => ['#0f172a', __('Night')], 'dusk' => ['#2a2f63', __('Dusk')]];
@endphp
<div {{ $attributes->class('relative') }} x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" @click="open = !open" :aria-expanded="open" aria-label="{{ __('Background theme') }}"
        class="flex h-9 w-9 items-center justify-center rounded-full border border-line bg-surface transition hover:border-iris active:scale-95">
        <span class="h-4 w-4 rounded-full border border-ink/15 bg-canvas"></span>
    </button>
    <div x-cloak x-show="open" role="radiogroup" aria-label="{{ __('Background theme') }}"
        class="absolute end-0 z-50 mt-2 grid w-max grid-cols-4 gap-2 rounded-[20px] border border-line bg-surface p-2.5 shadow-md">
        @foreach ($themes as $key => [$color, $label])
            <button type="button" role="radio" :aria-checked="$store.theme.current === '{{ $key }}'" @click="$store.theme.set('{{ $key }}')" title="{{ $label }}" aria-label="{{ $label }}"
                class="flex h-8 w-8 items-center justify-center rounded-full border-2 transition hover:scale-110 active:scale-95" style="background: {{ $color }}"
                :class="$store.theme.current === '{{ $key }}' ? 'border-iris' : 'border-ink/10'">@if (in_array($key, ['night', 'dusk']))<svg class="mx-auto" width="14" height="14" viewBox="0 0 24 24" fill="{{ $key === 'dusk' ? '#b3bcff' : '#f3cc7c' }}" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/></svg>@endif</button>
        @endforeach
    </div>
</div>
