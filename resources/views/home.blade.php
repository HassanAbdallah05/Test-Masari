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
    <form action="{{ route('chat') }}" class="mx-auto mt-8 flex max-w-2xl items-center gap-2 rounded-full border border-line bg-surface p-1.5 ps-5 shadow-sm transition-shadow focus-within:border-iris focus-within:shadow-md" aria-label="{{ __('Masari') }}"
        style="view-transition-name: ask-bar" x-data="{ sending: false }" @submit="sending = true" :class="sending && 'pointer-events-none opacity-70'">
        <a href="{{ route('chat') }}" class="shrink-0" style="view-transition-name: masari-face" aria-label="{{ __('Open the chat') }}"><x-pet :size="26" /></a>
        <label for="home-ask" class="sr-only">{{ __('Message') }}</label>
        <input id="home-ask" name="q" maxlength="500" autocomplete="off" dir="auto" class="h-11 min-w-0 grow bg-transparent text-base outline-none placeholder:text-fog" placeholder="{{ __('Ask me anything') }}" required>
        <button class="btn btn-primary h-11 w-11 shrink-0 rounded-full px-0" aria-label="{{ __('Send') }}"><x-icon name="arrow" class="-rotate-90 rtl:scale-x-100" /></button>
    </form>
    @if (! empty($opening['options']))
        <div class="mt-4 flex flex-wrap justify-center gap-2">
            @foreach ($opening['options'] as $o)
                <a href="{{ $o['url'] ?? route('chat', array_filter(['key' => $opening['key'] ?? null, 'value' => $o['value'] ?? null, 'answer' => $o['answer'] ?? null, 'label' => $o['label']])) }}"
                    class="inline-flex min-h-10 items-center rounded-full border border-line bg-surface px-4 py-2 text-sm font-medium text-deep transition-colors hover:border-iris hover:text-iris">{{ $o['label'] }}</a>
            @endforeach
        </div>
    @endif

    <nav class="mt-14 grid grid-cols-2 gap-x-4 gap-y-8 sm:grid-cols-4" aria-label="{{ __('What Masari does') }}">
        @foreach ($order as $key)
            @php [$url, $icon, $title] = $cards[$key]; @endphp
            <a href="{{ $url }}" class="{{ ['majors' => 'feature-cyan', 'eligibility' => 'feature-orange', 'gpa' => 'feature-orange', 'interests' => 'feature-green', 'careers' => 'feature-pink'][$key] }} group flex flex-col items-center gap-3 rounded-card p-2 focus-visible:outline-2">
                <span class="feature-icon h-16 w-16 rounded-full transition-transform group-hover:-translate-y-1 group-hover:scale-105"><x-icon :name="$icon" :size="28" /></span>
                <span class="text-sm leading-5 font-semibold group-hover:text-iris">{{ $title }}</span>
            </a>
        @endforeach
    </nav>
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
