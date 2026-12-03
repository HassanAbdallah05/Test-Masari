@extends('layouts.app')

@section('content')
@php
$does = [
    ['help', __('Study help'), __('Ask about school and studying.')],
    ['compass', __('Interest discovery'), __('Find majors that fit what you enjoy.')],
    ['building', __('KU guidance'), __('Check requirements and compare majors.')],
    ['list', __('Study planning'), __('Plan your week, your exams and your next step.')],
];
// The three kinds of student Masari serves, and what each one can do.
$audiences = [
    ['book', 'feature-cyan', __('High-school student'), __('Grades 10 to 12'), [
        __('Discover majors that match what you enjoy.'),
        __('See what each major teaches and requires.'),
        __('Compare majors and the careers they lead to.'),
    ]],
    ['award', 'feature-orange', __('High-school graduate'), __('Applying to Kuwait University'), [
        __('Check which majors your grades open.'),
        __('Compare the majors you can enter.'),
        __('Choose the major that fits you before you apply.'),
    ]],
    ['building', 'feature-green', __('University student'), __('Studying at Kuwait University'), [
        __('Explore other majors and what they require.'),
        __('See the careers each major leads to.'),
        __('Ask for help with your studies.'),
    ]],
];
@endphp
@if (auth()->check() && ! auth()->user()->isAdmin())
{{-- A signed-in student: the companion's question, the four places to go, then search. One column, one width. --}}
<div class="wrap max-w-5xl pt-10 pb-16 sm:pt-16">
    <h1 class="h-display">{{ __('Find the major that fits you') }}</h1>

    {{-- Masari's opening line and its choices. Any tap or typed message opens the chat page with it. --}}
    <section class="card mt-8" aria-label="{{ __('Masari') }}">
        <div class="flex items-start gap-3">
            <a href="{{ route('chat') }}" class="agent-face" aria-label="{{ __('Open the chat') }}"><x-pet :size="30" /></a>
            <p class="min-w-0 grow pt-2 text-lg leading-7 font-semibold">{{ $opening['text'] }}</p>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach ($opening['options'] ?? [] as $o)
                <a href="{{ $o['url'] ?? route('chat', array_filter(['key' => $opening['key'] ?? null, 'value' => $o['value'] ?? null, 'answer' => $o['answer'] ?? null, 'label' => $o['label']])) }}" class="btn btn-white btn-sm h-auto min-h-10 py-2 whitespace-normal">{{ $o['label'] }}</a>
            @endforeach
        </div>
        <form action="{{ route('chat') }}" class="mt-4 flex items-center gap-2">
            <label for="home-ask" class="sr-only">{{ __('Message') }}</label>
            <input id="home-ask" name="q" maxlength="500" autocomplete="off" dir="auto" class="field h-12 min-w-0" placeholder="{{ __('Ask me anything') }}" required>
            <button class="btn btn-primary h-12 w-12 shrink-0 px-0" aria-label="{{ __('Send') }}"><x-icon name="arrow" /></button>
        </form>
    </section>

    <section class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:gap-4" aria-label="{{ __('What Masari does') }}">
        @foreach ([
            ['majors.index', 'book', __('Explore majors'), __('What each major teaches and requires.'), 'feature-cyan'],
            ['calculator', 'calculator', __('Check my eligibility'), __('See which majors your grades open.'), 'feature-orange'],
            ['recommendations', 'compass', __('Find majors that match me'), __('Answer a few questions about what you enjoy.'), 'feature-green'],
            ['careers.index', 'briefcase', __('Explore careers'), __('The jobs each major leads to.'), 'feature-pink'],
        ] as [$route, $icon, $title, $line, $tone])
            <a href="{{ route($route) }}" class="feature {{ $tone }} group">
                <span class="feature-icon"><x-icon :name="$icon" :size="24" /></span>
                <span class="min-w-0 grow">
                    <h2 class="text-base leading-6 font-semibold">{{ $title }}</h2>
                    <p class="mt-1 text-sm leading-5 text-muted">{{ $line }}</p>
                </span>
                <span class="feature-go" aria-hidden="true"><x-icon name="arrow" :size="16" /></span>
            </a>
        @endforeach
    </section>

    <form action="{{ route('majors.index') }}" class="relative mt-4" role="search">
        <label for="hero-q" class="sr-only">{{ __('Search majors') }}</label>
        <x-icon name="search" class="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-muted" />
        <input id="hero-q" name="q" type="search" class="field field-pill h-12" placeholder="{{ __('Search majors') }}">
    </form>
</div>
@else
{{-- A visitor: what Masari is and what it does. The companion starts after sign-up. --}}
<div class="wrap max-w-5xl pt-12 pb-16 sm:pt-24">
    <div class="max-w-2xl">
        <h1 class="h-display">{{ __('Find the major that fits you') }}</h1>
        <p class="lead mt-4">{{ __('Masari is a companion for students choosing a major at Kuwait University.') }}</p>
        <div class="mt-8 flex flex-wrap gap-3">
            <a href="{{ route('register') }}" class="btn btn-primary min-w-40">{{ __('Get started') }}<x-icon name="arrow" :size="18" /></a>
            <a href="{{ route('login') }}" class="btn btn-white min-w-40">{{ __('Log in') }}</a>
        </div>
    </div>

    <section class="mt-14 sm:mt-20" aria-labelledby="audiences">
        <h2 id="audiences" class="h-section">{{ __('Who Masari is for') }}</h2>
        <div class="mt-5 grid gap-3 lg:grid-cols-3 lg:gap-4">
            @foreach ($audiences as [$icon, $tone, $title, $stage, $points])
                <div class="card {{ $tone }} flex flex-col gap-4">
                    <div class="flex items-center gap-3.5">
                        <span class="feature-icon"><x-icon :name="$icon" :size="24" /></span>
                        <div class="min-w-0">
                            <h3 class="font-semibold leading-6">{{ $title }}</h3>
                            <p class="text-sm leading-5 text-muted">{{ $stage }}</p>
                        </div>
                    </div>
                    <ul class="grow space-y-2 text-sm leading-6">
                        @foreach ($points as $point)
                            <li class="flex items-start gap-2"><x-icon name="check" :size="18" class="mt-0.5 shrink-0 text-iris" />{{ $point }}</li>
                        @endforeach
                    </ul>
                    <a href="{{ route('register') }}" class="btn btn-white btn-sm self-start">{{ __('Get started') }}<x-icon name="arrow" :size="16" /></a>
                </div>
            @endforeach
        </div>
    </section>

    <section class="mt-14 sm:mt-20" aria-labelledby="does">
        <h2 id="does" class="h-section">{{ __('What Masari does') }}</h2>
        <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:gap-4">
            @foreach ($does as $i => [$icon, $title, $line])
                <div class="card {{ ['feature-cyan', 'feature-green', 'feature-orange', 'feature-pink'][$i] }} flex items-start gap-3.5 lg:flex-col lg:gap-4">
                    <span class="feature-icon"><x-icon :name="$icon" :size="24" /></span>
                    <div class="min-w-0">
                        <h3 class="font-semibold leading-6">{{ $title }}</h3>
                        <p class="mt-1 text-sm leading-6 text-muted">{{ $line }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
</div>

@endif
@endsection
