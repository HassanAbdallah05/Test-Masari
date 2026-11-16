@extends('layouts.app')
@section('title', __('Dashboard'))

@section('content')
@php
$stageLabel = $profile->stage ? __(config('masari.stages.'.$profile->stage)) : __('Not set');
$val = fn ($v) => $v !== null ? rtrim(rtrim(number_format($v, 2), '0'), '.').'%' : '—';
@endphp
<div class="wrap">
    <x-page-head :title="__('Welcome, :name', ['name' => $user->name])" :lead="__(':stage · profile :percent% complete', ['stage' => $stageLabel, 'percent' => $completion])" />

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Continue my journey --}}
        <section class="rounded-card bg-band p-6 text-white lg:col-span-2" aria-labelledby="d-next">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-sm text-white/70">{{ __('Continue my journey') }}</p>
                    <h2 id="d-next" class="mt-1 text-xl font-semibold text-white sm:text-2xl">{{ $next ? $next['label'] : __('Every step is done. Review your results.') }}</h2>
                </div>
                <div class="flex flex-wrap gap-2">
                <button type="button" x-data @click="$dispatch('open-assistant')" class="btn border border-white/40 ps-1.5 text-white hover:bg-white/10"><span class="flex h-8 w-8 items-center justify-center rounded-full bg-white"><x-mascot head :size="26" /></span>{{ __('Ask the assistant') }}</button>
                <a href="{{ route($next['route'] ?? 'calculator.results') }}" class="btn bg-surface text-ink hover:bg-lilac">{{ $next ? __('Continue') : __('Open results') }}<x-icon name="arrow" :size="18" /></a>
                </div>
            </div>
            <div class="mt-6 h-2 overflow-hidden rounded-full bg-white/15"><div class="h-full rounded-full bg-[#2dd4bf] transition-all duration-700" style="width: {{ $completion }}%"></div></div>
            <ul class="mt-5 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                @foreach ($steps as $s)
                    <li><a href="{{ route($s['route']) }}" class="flex items-center gap-2.5 rounded-control py-1 {{ $s['done'] ? 'text-white/60' : 'text-white hover:underline' }}">
                        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full {{ $s['done'] ? 'bg-surface text-ink' : 'border border-white/50' }}">@if ($s['done'])<x-icon name="check" :size="12" />@endif</span>
                        <span class="{{ $s['done'] ? 'line-through decoration-white/40' : '' }}">{{ $s['label'] }}</span><span class="sr-only">{{ $s['done'] ? __('Done') : __('To do') }}</span></a></li>
                @endforeach
            </ul>
        </section>

        @if (config('masari.stickers'))
        {{-- Sticker board --}}
        @php $earned = collect($steps)->where('done', true)->count(); @endphp
        <section class="card lg:col-span-3" aria-labelledby="d-stickers">
            <div class="flex items-center justify-between gap-3">
                <h2 id="d-stickers" class="font-semibold">{{ __('My stickers') }} <span class="font-normal text-muted">{{ $earned }} / {{ count($steps) }}</span></h2>
                <span class="text-sm text-muted">{{ __('One per finished step. Drag them around.') }}</span>
            </div>
            <ul class="mt-5 grid gap-3 {{ count($steps) > 6 ? 'grid-cols-4 sm:grid-cols-8' : 'grid-cols-3 sm:grid-cols-6' }}">
                @foreach ($steps as $i => $s)
                    <li class="flex flex-col items-center gap-2 text-center" title="{{ $s['label'] }}">
                        <span class="flex h-20 w-full items-center justify-center rounded-card {{ $s['done'] ? 'bg-lilac' : 'border border-dashed border-line' }}">
                            <x-sticker :name="$s['sticker']" :size="60" :rotate="$i % 2 ? 6 : -6" :locked="! $s['done']" />
                        </span>
                        <span class="sr-only">{{ $s['label'] }}: {{ $s['done'] ? __('Done') : __('To do') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
        @endif

        {{-- Academic profile --}}
        <section class="card" aria-labelledby="d-profile">
            <div class="flex items-center justify-between"><h2 id="d-profile" class="font-semibold">{{ __('My academic profile') }}</h2><a href="{{ route('profile') }}" class="link text-sm font-semibold">{{ __('Edit') }}</a></div>
            <dl class="mt-4 space-y-2.5 text-sm">
                @foreach (array_merge([
                    [__('Academic stage'), $stageLabel],
                ], $isKu ? [
                    [__('College'), $profile->currentMajor?->college->t('name') ?? __('Not set')],
                    [__('Current major'), $profile->currentMajor?->t('name') ?? __('Not set')],
                ] : [
                    [__('Academic stream'), $profile->stream ? __(config('masari.streams.'.$profile->stream)) : __('Not decided yet')],
                    [__('High-school percentage'), $val($record->school_percentage)],
                ], $canSit ? [
                    [__('English aptitude test'), $val($record->apt_english)],
                    [__('Mathematics aptitude test'), $val($record->apt_math)],
                ] : []) as [$k, $v])
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ $k }}</dt><dd class="font-medium">{{ $v }}</dd></div>
                @endforeach
            </dl>
        </section>

        {{-- Admission results --}}
        <section class="card" aria-labelledby="d-results">
            <h2 id="d-results" class="font-semibold">{{ $isKu ? __('Transfer') : __('My admission results') }}</h2>
            @if (! $canSit)
                <div class="mt-4 flex flex-wrap gap-2"><span class="badge badge-ok">{{ __('Interest suitability: Available') }}</span><span class="badge badge-neutral">{{ $isKu ? __('Transfer: Not checked') : __('Admission: Not checked') }}</span></div>
                <p class="mt-3 text-sm text-muted">{{ $isKu ? __('Transfer rules are not in Masari yet.') : __('Admission is checked from Grade 12') }}</p>
                <a href="{{ route('questionnaire') }}" class="btn btn-white btn-sm mt-5 w-full">{{ __('Explore by interest') }}</a>
            @elseif ($result)
                <p class="mt-1 text-sm text-muted">{{ __('Calculated :date', ['date' => $result->created_at->translatedFormat('j M Y')]) }}</p>
                <ul class="mt-4 space-y-2">
                    @foreach (['meets', 'insufficient', 'not_met'] as $s)
                        <li class="flex items-center justify-between gap-2"><x-status :status="$s" /><span class="text-lg font-semibold">{{ $result->summary[$s] ?? 0 }}</span></li>
                    @endforeach
                </ul>
                <a href="{{ route('calculator.results') }}" class="btn btn-white btn-sm mt-5 w-full">{{ __('Open results') }}</a>
            @else
                <p class="mt-3 text-sm text-muted">{{ __('No calculation yet.') }}</p>
                <a href="{{ route('calculator') }}" class="btn btn-primary btn-sm mt-5 w-full"><x-icon name="calculator" :size="16" />{{ __('Open the calculator') }}</a>
            @endif
        </section>

        {{-- Saved majors --}}
        <section class="card" aria-labelledby="d-saved">
            <div class="flex items-center justify-between"><h2 id="d-saved" class="font-semibold">{{ __('My saved majors') }}</h2>@if ($user->savedMajors->isNotEmpty())<a href="{{ route('saved') }}" class="link text-sm font-semibold">{{ __('See all') }}</a>@endif</div>
            @forelse ($user->savedMajors->take(4) as $m)
                <a href="{{ route('majors.show', $m) }}" class="mt-3 flex items-center justify-between gap-3 rounded-control bg-canvas px-3 py-2.5 text-sm transition-colors hover:bg-lilac hover:text-iris first:mt-4">
                    <span class="min-w-0"><span class="block truncate font-medium">{{ $m->t('name') }}</span><span class="block truncate text-xs text-muted">{{ $m->college->t('name') }}</span></span><x-icon name="arrow" :size="16" /></a>
            @empty
                <p class="mt-3 text-sm text-muted">{{ __('Nothing saved yet.') }}</p>
                <a href="{{ route('majors.index') }}" class="btn btn-white btn-sm mt-5 w-full">{{ __('Explore majors') }}</a>
            @endforelse
        </section>

        {{-- Interests + recommendations --}}
        <section class="card" aria-labelledby="d-interest">
            <h2 id="d-interest" class="font-semibold">{{ __('My interests and recommendations') }}</h2>
            @if ($assessment)
                <div class="mt-4 space-y-2">
                    @foreach (collect($assessment->scores)->sortDesc()->take(3) as $d => $v)
                        <div class="flex items-center gap-3 text-sm"><span class="w-28 shrink-0 font-medium">{{ __(config("masari.riasec.$d.0")) }}</span><span class="bar grow"><i style="width: {{ $v / 20 * 100 }}%"></i></span></div>
                    @endforeach
                </div>
                <a href="{{ route('recommendations') }}" class="btn btn-white btn-sm mt-5 w-full"><x-icon name="sparkle" :size="16" />{{ $recommendation ? __('Open recommendations') : __('Get recommendations') }}</a>
            @else
                <p class="mt-3 text-sm text-muted">{{ __('A few short questions. No grades needed.') }}</p>
                <a href="{{ route('discovery') }}" class="btn btn-primary btn-sm mt-5 w-full"><x-icon name="sparkle" :size="16" />{{ __('Start Quick Discovery') }}</a>
                <a href="{{ route('questionnaire') }}" class="btn btn-white btn-sm mt-2 w-full">{{ __('Full interest assessment') }}</a>
            @endif
            </section>

        {{-- Career interests --}}
        <section class="card lg:col-span-2" aria-labelledby="d-careers">
            <h2 id="d-careers" class="font-semibold">{{ __('My career interests') }}</h2>
            @if (! empty($profile->interests) || $profile->career_preferences)
                <div class="mt-4 flex flex-wrap gap-2">@foreach ($profile->interests ?? [] as $i)<span class="badge badge-iris px-3 py-1.5 text-sm">{{ __($i) }}</span>@endforeach</div>
                @if ($profile->career_preferences)<p class="mt-3 text-sm text-deep">{{ $profile->career_preferences }}</p>@endif
            @else
                <p class="mt-3 text-sm text-muted">{{ __('Nothing added yet.') }}</p>
            @endif
            <a href="{{ route('careers.index') }}" class="btn btn-white btn-sm mt-5"><x-icon name="briefcase" :size="16" />{{ __('Explore careers') }}</a>
        </section>

        {{-- Recent activity --}}
        <section class="card" aria-labelledby="d-activity">
            <h2 id="d-activity" class="font-semibold">{{ __('Recent activity') }}</h2>
            @forelse ($activity as $a)
                <a href="{{ $a['url'] }}" class="mt-3 flex items-start gap-3 text-sm first:mt-4 hover:text-iris"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-iris"></span><span><span class="block font-medium">{{ $a['text'] }}</span><span class="text-xs text-muted">{{ $a['at']->diffForHumans() }}</span></span></a>
            @empty
                <p class="mt-3 text-sm text-muted">{{ __('Nothing yet.') }}</p>
            @endforelse
        </section>
    </div>
</div>
@endsection
