@extends('layouts.app')
@section('title', __('Profile ready'))

@section('content')
@php
$val = fn ($v) => rtrim(rtrim(number_format($v, 2), '0'), '.').'%';
$tests = collect(['apt_english', 'apt_math'])->filter(fn ($c) => $record->{$c} !== null)->count();
$isKu = $profile->education_stage === 'ku';
$saved = array_filter([
    [__('Academic stage'), $profile->education_stage ? __(config('masari.stages.'.$profile->education_stage)) : null],
    $isKu ? [__('Current major'), $profile->enrolledMajor?->t('name')] : [__('Academic stream'), $profile->actual_stream ? __(config('masari.streams.'.$profile->actual_stream)) : null],
    $isKu ? null : [__('High-school percentage'), $record->school_percentage !== null ? $val($record->school_percentage) : null],
    $canSit ? [__('Aptitude test scores'), $tests ? __(':n of :total entered', ['n' => $tests, 'total' => 2]) : null] : null,
    [__('Favourite subjects'), count($profile->favorite_subjects ?? []) ?: null],
    [__('Academic interests'), count($profile->interests ?? []) ?: null],
]);
@endphp
<div class="wrap max-w-[720px] pt-8 sm:pt-14">
    <section class="card text-center sm:p-10" role="status">
        @if (config('masari.stickers'))<div class="flex justify-center"><x-sticker name="pip-rocket" :size="96" :rotate="-6" /></div>
        @else<span class="done-check mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-ok-bg text-ok"><x-icon name="check" :size="34" /></span>@endif
        <h1 class="h-section mt-5">{{ __('Your profile is ready, :name', ['name' => $user->first_name ?? $user->name]) }}</h1>

        <dl class="mx-auto mt-7 grid max-w-xl gap-x-4 gap-y-3 text-start text-sm sm:grid-cols-2">
            @foreach ($saved as [$k, $v])
                <div class="flex items-center justify-between gap-3 rounded-control bg-canvas px-3 py-2.5">
                    <dt class="text-muted">{{ $k }}</dt>
                    <dd class="font-semibold {{ $v ? '' : 'text-muted' }}">{{ $v ?? __('Skipped') }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="mt-8 flex justify-center"><a href="{{ route('home') }}" class="btn btn-primary min-w-48">{{ __('Go to the home page') }}<x-icon name="arrow" :size="18" /></a></div>
    </section>

</div>
@endsection
