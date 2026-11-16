@props(['major', 'saved' => false])
<article {{ $attributes->class('card card-link group relative flex h-full flex-col') }}>
    <div class="flex items-start justify-between gap-3">
        <span class="badge badge-iris">{{ $major->t('field') ?: $major->college->t('name') }}</span>
        @if ($saved)<span class="text-iris" title="{{ __('Saved') }}"><x-icon name="bookmark" :size="18" class="fill-current" /><span class="sr-only">{{ __('Saved') }}</span></span>@endif
    </div>
    <h3 class="mt-4 text-lg leading-6 font-semibold">
        <a href="{{ route('majors.show', $major) }}" class="after:absolute after:inset-0 after:rounded-card">{{ $major->t('name') }}</a>
    </h3>
    <p class="text-sm text-muted" lang="{{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}">{{ app()->getLocale() === 'ar' ? $major->name_en : $major->name_ar }}</p>
    <p class="mt-3 grow text-sm leading-5 text-deep">{{ $major->t('summary') }}</p>
    <div class="mt-5 flex items-center justify-between gap-3 border-t border-line pt-4 text-sm">
        <span class="inline-flex min-w-0 items-center gap-1.5 text-muted"><x-icon name="building" :size="16" /><span class="truncate">{{ $major->college->t('name') }}</span></span>
        <span class="inline-flex shrink-0 items-center gap-1 font-semibold text-iris">{{ __('View details') }}<x-icon name="arrow" :size="16" class="transition-transform group-hover:translate-x-1 rtl:group-hover:-translate-x-1" /></span>
    </div>
</article>
