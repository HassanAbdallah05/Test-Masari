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
{{-- A signed-in student: one centred column. The ask bar comes first, Masari's suggestions under it, then the four places to go. --}}
@php
// The same services for everyone, with what matters most at the student's stage first.
$stage = auth()->user()->education_stage;
$cards = [
    'majors' => [route('majors.index'), 'book', __('Explore majors')],
    'eligibility' => [route('calculator'), 'calculator', __('Calculator')],
    'gpa' => [route('calculator.gpa'), 'calculator', __('GPA calculator')],
    'interests' => [route('recommendations'), 'compass', __('Find majors that match me')],
    'careers' => [route('careers.index'), 'briefcase', __('Explore careers')],
];
$order = match ($stage) {
    'grade12', 'graduate' => ['eligibility', 'majors', 'interests', 'careers'],
    'ku' => ['gpa', 'majors', 'interests', 'careers'],
    default => ['majors', 'interests', 'eligibility', 'careers'],
};
@endphp
<div class="wrap max-w-3xl pt-12 pb-16 text-center sm:pt-24">
    <h1 class="h-display">{{ __('Find the major that fits you') }}</h1>
    <p class="lead mt-3">{{ $opening['text'] }}</p>

    {{-- Any typed message or tapped suggestion opens the chat page with it. --}}
    <form action="{{ route('chat') }}" class="ask-bar mx-auto mt-8 max-w-2xl" aria-label="{{ __('Masari') }}"
        style="view-transition-name: ask-bar" x-data="{ sending: false }" @submit="sending = true" :class="sending && 'pointer-events-none opacity-70'">
        <a href="{{ route('chat') }}" class="shrink-0" style="view-transition-name: masari-face" aria-label="{{ __('Open the chat') }}"><x-pet :size="26" /></a>
        <label for="home-ask" class="sr-only">{{ __('Message') }}</label>
        <input type="hidden" name="new" value="1">
        <input id="home-ask" name="q" maxlength="500" autocomplete="off" dir="auto" placeholder="{{ __('Ask me anything') }}" required>
        <button class="btn btn-primary" aria-label="{{ __('Send') }}"><x-icon name="arrow" class="-rotate-90 rtl:scale-x-100" /></button>
    </form>
    @if (! empty($opening['options']))
        <div class="mt-4 flex flex-wrap justify-center gap-2">
            @foreach ($opening['options'] as $o)
                <a href="{{ $o['url'] ?? route('chat', array_filter(['new' => 1, 'key' => $opening['key'] ?? null, 'value' => $o['value'] ?? null, 'answer' => $o['answer'] ?? null, 'label' => $o['label']])) }}"
                    class="pill">{{ $o['label'] }}</a>
            @endforeach
        </div>
    @endif

    <nav class="mt-14 grid grid-cols-2 gap-x-4 gap-y-8 sm:grid-cols-4" aria-label="{{ __('What Masari does') }}">
        @foreach ($order as $key)
            @php [$url, $icon, $title] = $cards[$key]; @endphp
            <a href="{{ $url }}" class="{{ ['majors' => 'feature-cyan', 'eligibility' => 'feature-orange', 'gpa' => 'feature-orange', 'interests' => 'feature-green', 'careers' => 'feature-pink'][$key] }} service">
                <span class="feature-icon"><x-icon :name="$icon" :size="28" /></span>
                <span class="text-sm leading-5 font-semibold transition-colors">{{ $title }}</span>
            </a>
        @endforeach
    </nav>
</div>
@else
{{-- A visitor: the headline beside a board of Masari's tools, three facts, a gallery of what it does, then who it is for. --}}
@php
// The board: 6 by 4 squares. A filled square is [route, icon, label, colour, light?]; null is an empty square.
$sky = '#0284c7'; $teal = 'var(--color-teal)'; $navy = '#1e3a8a'; $blue = 'var(--color-iris)';
$board = [
    null, null, null, ['majors.index', 'book', __('Explore majors'), $blue, false], ['calculator', 'calculator', __('Calculator'), $teal, true], null,
    null, null, ['recommendations', 'compass', __('Recommendations'), $navy, false], ['careers.index', 'briefcase', __('Explore careers'), $sky, false], null, ['compare', 'columns', __('Compare majors'), $blue, true],
    null, ['questionnaire', 'list', __('Interest questionnaire'), $teal, false], ['chat', 'bot', __('Ask me anything'), $blue, false], null, ['calculator.gpa', 'award', __('GPA calculator'), $navy, true], ['saved', 'bookmark', __('Saved majors'), $sky, false],
    null, null, ['about', 'shield', __('How Masari works'), $navy, true], ['majors.index', 'search', __('Search by name'), $teal, false], null, null,
];
@endphp
<div class="wrap">
    <section class="hero" aria-labelledby="hero-title">
        <div class="hero-text max-w-xl">
            <h1 id="hero-title" class="h-hero">{{ __('Find the major') }} <span class="hero-accent">{{ __('that fits you') }}</span></h1>
            <p class="mt-5 text-lg leading-7 text-muted sm:text-xl sm:leading-8">{{ __('Masari is a companion for students choosing a major at Kuwait University.') }}</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('register') }}" class="btn btn-primary btn-lg">{{ __('Get started') }}<x-icon name="arrow" :size="20" /></a>
                <a href="{{ route('majors.index') }}" class="btn btn-white btn-lg"><x-icon name="book" :size="20" />{{ __('Explore majors') }}</a>
            </div>
        </div>
        <nav class="board" aria-label="{{ __('Masari tools') }}">
            @php $n = 0; @endphp
            @foreach ($board as $cell)
                @if ($cell)
                    <a href="{{ route($cell[0]) }}" @class(['is-light' => $cell[4]]) style="--a: {{ $cell[3] }}; --i: {{ $n++ }}" aria-label="{{ $cell[2] }}" title="{{ $cell[2] }}"><x-icon :name="$cell[1]" /></a>
                @else
                    <span aria-hidden="true"></span>
                @endif
            @endforeach
        </nav>
    </section>

    <div class="band">
        <p><strong>{{ $counts['colleges'] }}</strong><span>{{ __('Kuwait University colleges') }}</span></p>
        <p><strong>{{ $counts['majors'] }}</strong><span>{{ __('majors to explore') }}</span></p>
        <p><strong dir="ltr">2026/2027</strong><span>{{ __('admission rules, from the university guide') }}</span></p>
    </div>

    <section class="pt-16 sm:pt-24" aria-labelledby="does" x-data="{ tab: 'does' }">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 id="does" class="h-display">{{ __('What Masari does') }}</h2>
            <form action="{{ route('majors.index') }}" class="relative w-full sm:w-72" role="search">
                <label for="land-q" class="sr-only">{{ __('Search by name') }}</label>
                <x-icon name="search" :size="18" class="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-fog" />
                <input id="land-q" name="q" type="search" class="field field-pill rounded-full" placeholder="{{ __('Search by name') }}" autocomplete="off">
            </form>
        </div>
        <div class="seg mt-6" role="tablist" aria-label="{{ __('What Masari does') }}">
            @foreach (['does' => __('Tools'), 'majors' => __('Majors'), 'careers' => __('Careers')] as $key => $label)
                <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" :aria-selected="tab === '{{ $key }}'" @click="tab = '{{ $key }}'">{{ $label }}</button>
            @endforeach
        </div>

        <div id="panel-does" role="tabpanel" aria-labelledby="tab-does" x-show="tab === 'does'" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($does as $i => [$icon, $title, $line])
                <a href="{{ route(['chat', 'questionnaire', 'calculator', 'chat'][$i]) }}" class="shot">
                    <div class="shot-view" aria-hidden="true">
                        @if ($i === 0)
                            <p class="say say-me">{{ __('How do I revise for a physics exam?') }}</p>
                            <p class="say say-it">{{ __('Start with the past papers. Which chapter is hardest for you?') }}</p>
                        @elseif ($i === 1)
                            @foreach ([[__('I enjoy solving problems'), 92], [__('I like working with people'), 64], [__('I like building things'), 78]] as [$text, $width])
                                <div class="shot-row justify-between"><span class="truncate">{{ $text }}</span><span class="bar w-14 shrink-0"><i style="width: {{ $width }}%"></i></span></div>
                            @endforeach
                        @elseif ($i === 2)
                            @foreach ([__('Academic stream'), __('Minimum to apply'), __('English aptitude test')] as $text)
                                <div class="shot-row"><x-icon name="check" :size="16" class="shrink-0 text-ok" /><span class="truncate">{{ $text }}</span></div>
                            @endforeach
                        @else
                            @foreach ([[__('Mathematics revision'), true], [__('Physics past paper'), true], [__('English reading'), false]] as [$text, $done])
                                <div class="shot-row"><span @class(['flex h-4 w-4 shrink-0 items-center justify-center rounded-[5px] border', 'border-teal bg-teal text-white' => $done, 'border-fog' => ! $done])>@if ($done)<x-icon name="check" :size="12" />@endif</span><span class="truncate">{{ $text }}</span></div>
                            @endforeach
                        @endif
                    </div>
                    <div class="p-5">
                        <h3 class="flex items-center gap-2 font-bold leading-6"><x-icon :name="$icon" :size="18" class="shrink-0 text-iris" />{{ $title }}</h3>
                        <p class="mt-1 text-sm leading-6 text-muted">{{ $line }}</p>
                    </div>
                </a>
            @endforeach
        </div>

        <div id="panel-majors" role="tabpanel" aria-labelledby="tab-majors" x-cloak x-show="tab === 'majors'" class="mt-6">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($majors as $major)
                    <x-major-card :major="$major" />
                @endforeach
            </div>
            <a href="{{ route('majors.index') }}" class="btn btn-white mt-6">{{ __('See all majors') }}<x-icon name="arrow" :size="18" /></a>
        </div>

        <div id="panel-careers" role="tabpanel" aria-labelledby="tab-careers" x-cloak x-show="tab === 'careers'" class="mt-6">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($careers as $career)
                    <article class="card card-link group relative flex h-full flex-col">
                        <span class="text-sm text-muted">{{ $career->t('category') }}</span>
                        <h3 class="mt-2 text-lg leading-6 font-semibold"><a href="{{ route('careers.show', $career) }}" class="after:absolute after:inset-0 after:rounded-card">{{ $career->t('title') }}</a></h3>
                        <p class="mt-auto inline-flex items-center gap-1 pt-4 text-sm font-semibold text-iris">{{ __('View details') }}<x-icon name="arrow" :size="16" class="transition-transform group-hover:translate-x-1 rtl:group-hover:-translate-x-1" /></p>
                    </article>
                @endforeach
            </div>
            <a href="{{ route('careers.index') }}" class="btn btn-white mt-6">{{ __('Explore careers') }}<x-icon name="arrow" :size="18" /></a>
        </div>
    </section>

    <section class="pt-16 sm:pt-24" aria-labelledby="audiences">
        <h2 id="audiences" class="h-display">{{ __('Who Masari is for') }}</h2>
        <div class="mt-8 grid gap-4 lg:grid-cols-3">
            @foreach ($audiences as [$icon, $tone, $title, $stage, $points])
                <div class="card {{ $tone }} flex flex-col gap-4">
                    <div class="flex items-center gap-3.5">
                        <span class="feature-icon"><x-icon :name="$icon" :size="24" /></span>
                        <div class="min-w-0">
                            <h3 class="font-bold leading-6">{{ $title }}</h3>
                            <p class="text-sm leading-5 text-muted">{{ $stage }}</p>
                        </div>
                    </div>
                    <ul class="grow space-y-2 text-sm leading-6">
                        @foreach ($points as $point)
                            <li class="flex items-start gap-2"><x-icon name="check" :size="18" class="mt-0.5 shrink-0 text-iris" />{{ $point }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </section>

    <section class="mt-16 flex flex-col items-center rounded-feature bg-band px-6 py-14 text-center sm:mt-24 sm:py-20" aria-labelledby="start">
        <h2 id="start" class="h-display text-white">{{ __('Start your path') }}</h2>
        <p class="mt-3 max-w-md text-lg leading-7 text-white/75">{{ __('Tell Masari your grade level and it takes you from there.') }}</p>
        <a href="{{ route('register') }}" class="btn btn-primary btn-lg mt-8">{{ __('Get started') }}<x-icon name="arrow" :size="20" /></a>
    </section>
</div>

@endif
@endsection
