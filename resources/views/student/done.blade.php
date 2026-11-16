@extends('layouts.app')
@section('title', __('Profile ready'))

@section('content')
@php
$val = fn ($v) => rtrim(rtrim(number_format($v, 2), '0'), '.').'%';
$tests = collect(['apt_english', 'apt_math'])->filter(fn ($c) => $record->{$c} !== null)->count();
$isKu = $profile->stage === 'ku';
$saved = array_filter([
    [__('Academic stage'), $profile->stage ? __(config('masari.stages.'.$profile->stage)) : null],
    $isKu ? [__('Current major'), $profile->currentMajor?->t('name')] : [__('Academic stream'), $profile->stream ? __(config('masari.streams.'.$profile->stream)) : null],
    $isKu ? null : [__('High-school percentage'), $record->school_percentage !== null ? $val($record->school_percentage) : null],
    $canSit ? [__('Aptitude test scores'), $tests ? __(':n of :total entered', ['n' => $tests, 'total' => 2]) : null] : null,
    [__('Favourite subjects'), count($profile->favorite_subjects ?? []) ?: null],
    [__('Academic interests'), count($profile->interests ?? []) ?: null],
]);
$next = array_values(array_filter([
    ['majors.index', 'book', __('Explore KU majors'), __('Browse the directory and open any major.')],
    $isKu ? null : ['calculator', 'calculator', $canSit ? __('Check my eligibility') : __('See what majors require'), $canSit ? __('Run the check with the scores you have.') : __('Plan ahead for Grade 12.')],
    ['recommendations', 'sparkle', __('Find majors that match me'), __('Answer a few questions about what you enjoy.')],
]));
@endphp
<div class="wrap max-w-[720px] pt-8 sm:pt-14">
    <section class="card text-center sm:p-10" role="status">
        @if (config('masari.stickers'))<div class="flex justify-center"><x-sticker name="pip-rocket" :size="96" :rotate="-6" /></div>
        @else<span class="done-check mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-ok-bg text-ok"><x-icon name="check" :size="34" /></span>@endif
        <h1 class="h-section mt-5">{{ __('Your profile is ready, :name', ['name' => $user->first_name ?? $user->name]) }}</h1>
        <p class="mx-auto mt-2 max-w-md text-muted">{{ __('Everything is saved. You can change any answer later from your profile.') }}</p>

        <dl class="mx-auto mt-7 grid max-w-xl gap-x-4 gap-y-3 text-start text-sm sm:grid-cols-2">
            @foreach ($saved as [$k, $v])
                <div class="flex items-center justify-between gap-3 rounded-control bg-canvas px-3 py-2.5">
                    <dt class="text-muted">{{ $k }}</dt>
                    <dd class="font-semibold {{ $v ? '' : 'text-muted' }}">{{ $v ?? __('Skipped') }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="mt-7 flex justify-center"><x-journey at="profile" class="justify-center" /></div>
    </section>

    <h2 class="mt-8 text-lg font-semibold">{{ __('What would you like to do next?') }}</h2>
    <div class="mt-4 grid gap-3 {{ count($next) === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }}">
        @foreach ($next as [$route, $icon, $title, $text])
            <a href="{{ route($route) }}" class="card card-link group flex flex-col">
                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-lilac text-iris"><x-icon :name="$icon" :size="20" /></span>
                <span class="mt-3 font-semibold">{{ $title }}</span>
                <span class="mt-1 grow text-sm text-muted">{{ $text }}</span>
                <span class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-iris">{{ __('Open') }}<x-icon name="arrow" :size="14" class="transition-transform group-hover:translate-x-1 rtl:group-hover:-translate-x-1" /></span>
            </a>
        @endforeach
    </div>
    <p class="mt-6 text-center"><a href="{{ route('dashboard') }}" class="link text-sm font-semibold">{{ __('Go to my dashboard') }}</a></p>
</div>
@endsection
