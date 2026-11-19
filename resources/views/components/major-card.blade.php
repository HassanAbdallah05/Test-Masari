@props(['major', 'saved' => false, 'comparing' => null])
@php
// While a comparison is being set up, the picked major is marked and every other card opens the comparison.
$picked = $comparing && $comparing->id === $major->id;
$href = $comparing ? route('compare', ['ids' => $comparing->id.','.$major->id]) : route('majors.show', $major);
@endphp
<article {{ $attributes->class(['card relative flex h-full flex-col', 'card-link group' => ! $picked, 'card-picked' => $picked]) }} @if ($picked) aria-current="true" @endif>
    <div class="flex items-start justify-between gap-3">
        <span class="text-sm text-muted">{{ $major->college->t('name') }}</span>
        @if ($picked)<span class="badge badge-iris"><x-icon name="check" :size="14" />{{ __('Selected') }}</span>
        @elseif ($saved)<span class="text-iris" title="{{ __('Saved') }}"><x-icon name="bookmark" :size="18" class="fill-current" /><span class="sr-only">{{ __('Saved') }}</span></span>@endif
    </div>
    <h3 class="mt-2 text-lg leading-6 font-semibold">
        @if ($picked){{ $major->t('name') }}
        @else<a href="{{ $href }}" class="after:absolute after:inset-0 after:rounded-card">{{ $major->t('name') }}</a>@endif
    </h3>
    <p class="text-sm text-muted" lang="{{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}">{{ app()->getLocale() === 'ar' ? $major->name_en : $major->name_ar }}</p>
    <p class="mt-3 grow text-sm leading-6 text-deep">{{ $major->t('summary') }}</p>
    @unless ($picked)
        <p class="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-iris">{{ $comparing ? __('Compare with this') : __('View details') }}<x-icon name="arrow" :size="16" class="transition-transform group-hover:translate-x-1 rtl:group-hover:-translate-x-1" /></p>
    @endunless
</article>
