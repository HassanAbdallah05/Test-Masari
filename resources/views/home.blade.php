@extends('layouts.app')

@section('content')
{{-- Hero: one sentence, one search, then the places to start --}}
<section class="wrap relative pt-14 pb-10 text-center sm:pt-24 sm:pb-12">
    <div class="pointer-events-none absolute inset-0 hidden md:block">
        <x-sticker name="pip-rocket" :size="100" :rotate="-10" class="sticker-float pointer-events-auto absolute start-[4%] top-16" />
        <x-sticker name="star" :size="72" :rotate="12" class="sticker-float pointer-events-auto absolute end-[7%] top-14" />
        <x-sticker name="pip-thinking" :size="92" :rotate="8" class="sticker-float pointer-events-auto absolute end-[4%] bottom-6" />
        <x-sticker name="sparkles" :size="60" :rotate="-6" class="sticker-float pointer-events-auto absolute start-[9%] bottom-10" />
    </div>
    @if (config('masari.stickers'))
        <div class="mb-4 flex justify-center gap-3 md:hidden"><x-sticker name="pip-rocket" :size="64" :rotate="-8" /><x-sticker name="star" :size="48" :rotate="10" /></div>
    @endif
    <h1 class="h-display mx-auto max-w-3xl">{{ __('Find Your Path. Discover Your Future.') }}</h1>
    <p class="lead mx-auto mt-5 max-w-2xl">{{ __('Explore KU majors, check your options, find what fits you.') }}</p>

    <form action="{{ route('majors.index') }}" class="relative mx-auto mt-9 max-w-xl" role="search">
        <label for="hero-q" class="sr-only">{{ __('Search majors') }}</label>
        <x-icon name="search" class="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-muted" />
        <input id="hero-q" name="q" type="search" class="field field-pill h-14 border-line bg-surface pe-28 shadow-sm" placeholder="{{ __('Search a major, for example Computer Science') }}">
        <button class="btn btn-primary btn-sm absolute end-2.5 top-1/2 -translate-y-1/2">{{ __('Search') }}</button>
    </form>
    <div class="mt-7 flex justify-center">
        <a href="{{ auth()->check() ? route('dashboard') : route('register') }}" class="btn btn-primary">{{ __('Get started') }}<x-icon name="arrow" :size="18" /></a>
    </div>
</section>

{{-- Where to start --}}
<section class="wrap pb-6" aria-labelledby="features">
    <h2 id="features" class="sr-only">{{ __('What Masari does') }}</h2>
    @php
    $features = [
        ['majors.index', 'book', __('Discover university majors'), 'feature-cyan'],
        ['calculator', 'calculator', __('Check admission requirements'), 'feature-orange'],
        ['recommendations', 'sparkle', __('Find your best-fit majors'), 'feature-green'],
        ['careers.index', 'briefcase', __('Explore career opportunities'), 'feature-pink'],
        ['compare', 'columns', __('Compare academic paths'), 'feature-violet'],
    ];
    @endphp
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:gap-4">
        @foreach ($features as [$route, $icon, $title, $tone])
            <a href="{{ route($route) }}" class="feature {{ $tone }} group">
                <span class="feature-icon"><x-icon :name="$icon" :size="24" /></span>
                <h3 class="grow text-base leading-6 font-semibold">{{ $title }}</h3>
                <span class="feature-go" aria-hidden="true"><x-icon name="arrow" :size="16" /></span>
            </a>
        @endforeach
    </div>
    <p class="mt-8 text-center text-sm text-muted">{{ __('Guidance only. Not an official admission result.') }}</p>
</section>
@endsection
