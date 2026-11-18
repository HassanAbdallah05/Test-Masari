@extends('layouts.app')

@section('content')
@php
$does = [
    ['help', __('Study help'), __('Ask about school and studying.')],
    ['sparkle', __('Interest discovery'), __('Find majors that fit what you enjoy.')],
    ['building', __('KU guidance'), __('Check requirements and compare majors.')],
    ['list', __('Study planning'), __('Plan your week, your exams and your next step.')],
];
@endphp
@if (auth()->check() && ! auth()->user()->isAdmin())
{{-- A signed-in student: the companion first, then search and the six places to go. --}}
<section class="wrap max-w-2xl pt-12 pb-12 sm:pt-20">
    <h1 class="h-display text-center">{{ __('Your path starts here') }}</h1>

    {{-- Masari's opening line and its choices. Any tap or typed message opens the chat page with it. --}}
    <div class="card mt-10">
        <div class="flex items-start gap-3">
            <a href="{{ route('chat') }}" class="agent-face" aria-label="{{ __('Open the chat') }}"><x-pet :size="30" /></a>
            <p class="min-w-0 grow pt-2 text-lg leading-7 font-semibold">{{ $opening['text'] }}</p>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach ($opening['options'] ?? [] as $o)
                <a href="{{ $o['url'] ?? route('chat', array_filter(['key' => $opening['key'] ?? null, 'value' => $o['value'] ?? null, 'answer' => $o['answer'] ?? null, 'label' => $o['label']])) }}" class="btn btn-white btn-sm h-auto min-h-10 py-2">{{ $o['label'] }}</a>
            @endforeach
        </div>
        <form action="{{ route('chat') }}" class="mt-4 flex items-center gap-2">
            <label for="home-ask" class="sr-only">{{ __('Message') }}</label>
            <input id="home-ask" name="q" maxlength="500" autocomplete="off" dir="auto" class="field h-12 rounded-full bg-canvas px-4" placeholder="{{ __('Ask me anything') }}" required>
            <button class="btn btn-primary h-12 w-12 shrink-0 px-0" aria-label="{{ __('Send') }}"><x-icon name="arrow" /></button>
        </form>
    </div>

</section>

<section class="wrap max-w-5xl pb-20" aria-label="{{ __('What Masari does') }}">
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 lg:gap-4">
        @foreach ([
            ['majors.index', 'book', __('Explore majors'), __('What each major teaches and requires.'), 'feature-cyan'],
            ['calculator', 'calculator', __('Check my eligibility'), __('See which majors your grades open.'), 'feature-orange'],
            ['recommendations', 'sparkle', __('Find majors that match me'), __('Answer a few questions about what you enjoy.'), 'feature-green'],
            ['careers.index', 'briefcase', __('Explore careers'), __('The jobs each major leads to.'), 'feature-pink'],
            ['compare', 'columns', __('Compare majors'), __('Put majors side by side.'), 'feature-violet'],
            ['scholarships', 'award', __('Find scholarships'), __('Browse scholarships for graduates.'), 'feature-cyan'],
        ] as [$route, $icon, $title, $line, $tone])
            <a href="{{ route($route) }}" class="feature {{ $tone }} group">
                <span class="feature-icon"><x-icon :name="$icon" :size="24" /></span>
                <span class="min-w-0 grow">
                    <h2 class="text-lg leading-6 font-semibold">{{ $title }}</h2>
                    <p class="mt-1 text-sm leading-5 text-muted">{{ $line }}</p>
                </span>
                <span class="feature-go" aria-hidden="true"><x-icon name="arrow" :size="16" /></span>
            </a>
        @endforeach
    </div>

    <form action="{{ route('majors.index') }}" class="relative mx-auto mt-8 max-w-2xl" role="search">
        <label for="hero-q" class="sr-only">{{ __('Search majors') }}</label>
        <x-icon name="search" class="pointer-events-none absolute start-5 top-1/2 -translate-y-1/2 text-muted" />
        <input id="hero-q" name="q" type="search" class="field field-pill h-14 border-line bg-surface ps-13 shadow-sm" placeholder="{{ __('Search majors') }}">
    </form>
</section>
@else
{{-- A visitor: what Masari is and what it does. The companion starts after sign-up. --}}
<section class="wrap max-w-3xl pt-14 pb-10 text-center sm:pt-24">
    <h1 class="h-display">{{ __('Your path starts here') }}</h1>
    <p class="lead mx-auto mt-5 max-w-xl">{{ __('Masari is a companion for students choosing a major at Kuwait University.') }}</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
        <a href="{{ route('register') }}" class="btn btn-primary min-w-44">{{ __('Get started') }}<x-icon name="arrow" :size="18" /></a>
        <a href="{{ route('login') }}" class="btn btn-white min-w-44">{{ __('Log in') }}</a>
    </div>
</section>

<section class="wrap max-w-5xl pb-20" aria-labelledby="does">
    <h2 id="does" class="text-center text-xl font-semibold">{{ __('What Masari does') }}</h2>
    <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:gap-4">
        @foreach ($does as [$icon, $title, $line])
            <div class="card">
                <span class="flex h-11 w-11 items-center justify-center rounded-[14px] bg-lilac text-iris"><x-icon :name="$icon" :size="22" /></span>
                <h3 class="mt-4 font-semibold">{{ $title }}</h3>
                <p class="mt-1 text-sm leading-6 text-muted">{{ $line }}</p>
            </div>
        @endforeach
    </div>
</section>

@endif
@endsection
