@extends('layouts.app')
@section('title', __('Set up your profile'))

@section('content')
@php
$apt = [['apt_english', __('English')], ['apt_math', __('Mathematics')]];
$stage = old('stage', $profile->stage);
$type = $stage === 'ku' ? 'ku' : ($stage ? 'school' : null);
$schoolStages = collect(config('masari.stages'))->except('ku');
@endphp
<div class="wrap max-w-[640px] pt-8 sm:pt-14"
    x-data="{ i: 0, init() { masariKeep(this, 'onboarding', ['i', 'type', 'stage', 'stream']) }, type: @js($type), stage: @js($stage), stream: @js(old('stream', $profile->stream ?? '')),
        get canSit() { return this.stage === 'grade12' || this.stage === 'graduate' },
        get flow() {
            if (this.type === 'ku') return ['type', 'major', 'subjects', 'interests'];
            return ['type', 'stage', 'stream', 'school', ...(this.canSit ? ['apt'] : []), 'subjects', 'interests'];
        },
        get cur() { return this.flow[this.i] }, get last() { return this.i === this.flow.length - 1 },
        go(n) { this.i = Math.max(0, Math.min(this.flow.length - 1, n)); this.$nextTick(() => this.$refs[this.cur]?.querySelector('input:not([type=radio]):not([type=checkbox]), select, textarea')?.focus()) },
        pick() { setTimeout(() => this.go(this.i + 1), 200) },
        setType(t) { this.type = t; this.stage = t === 'ku' ? 'ku' : (this.stage === 'ku' ? null : this.stage); this.pick() } }">
    <form method="POST" action="{{ route('onboarding.store') }}" data-keep="onboarding" class="card sm:p-8" @keydown.enter="if ($event.target.tagName !== 'TEXTAREA' && $event.target.type !== 'submit' && !last) { $event.preventDefault(); go(i + 1) }">
        @csrf
        <input type="hidden" name="stage" :value="stage ?? ''">

        {{-- Progress: each bar returns to its question --}}
        <div class="flex items-center gap-3">
            <ol class="flex grow gap-1.5" aria-label="{{ __('Progress') }}">
                <template x-for="(key, n) in flow" :key="key">
                    <li class="grow"><button type="button" @click="go(n)" :aria-current="i === n ? 'step' : null" :aria-label="n + 1"
                        class="block h-2 w-full rounded-full transition-colors" :class="i === n ? 'bg-iris' : (i > n ? 'bg-iris/40' : 'bg-lilac')"></button></li>
                </template>
            </ol>
            <span class="text-sm font-medium text-muted" aria-live="polite"><span x-text="i + 1"></span> / <span x-text="flow.length"></span></span>
        </div>

        <div class="mt-8 min-h-[300px]">
            {{-- First question: school or university --}}
            <fieldset x-show="cur === 'type'" x-ref="type" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('Are you in high school or at Kuwait University?') }}</legend>
                <div class="mt-6 grid gap-3 sm:grid-cols-2">
                    <label class="tile"><input type="radio" name="_type" value="school" :checked="type === 'school'" @click="setType('school')">
                        <div class="!min-h-28 flex-col !items-start justify-center"><x-icon name="book" :size="26" class="text-iris" /><span class="text-base font-semibold">{{ __('High-school student') }}</span><span class="text-sm font-normal text-muted">{{ __('Grade 10 to 12, or graduate') }}</span></div></label>
                    <label class="tile"><input type="radio" name="_type" value="ku" :checked="type === 'ku'" @click="setType('ku')">
                        <div class="!min-h-28 flex-col !items-start justify-center"><x-icon name="building" :size="26" class="text-iris" /><span class="text-base font-semibold">{{ __('Current KU student') }}</span><span class="text-sm font-normal text-muted">{{ __('Already enrolled in a major') }}</span></div></label>
                </div>
            </fieldset>

            <fieldset x-cloak x-show="cur === 'stage'" x-ref="stage" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('What is your current academic stage?') }}</legend>
                <div class="mt-6 grid gap-3 sm:grid-cols-2">
                    @foreach ($schoolStages as $key => $label)
                        <label class="tile"><input type="radio" value="{{ $key }}" x-model="stage" @click="pick()"><div>{{ __($label) }}</div></label>
                    @endforeach
                </div>
            </fieldset>

            <div x-cloak x-show="cur === 'major'" x-ref="major" x-transition:enter.opacity.duration.200ms>
                <h2 class="h-section">{{ __('Which college and major are you in?') }}</h2>
                <div class="mt-6">@include('student._major-picker')</div>
                <p class="hint">{{ __('GPA and credits are not needed.') }}</p>
            </div>

            <fieldset x-cloak x-show="cur === 'stream'" x-ref="stream" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('Which stream are you in?') }}</legend>
                <div class="mt-6 grid gap-3">
                    @foreach (config('masari.streams') as $key => $label)
                        <label class="tile"><input type="radio" name="stream" value="{{ $key }}" x-model="stream" @click="pick()"><div>{{ __($label) }}</div></label>
                    @endforeach
                    {{-- A graduate already has a stream, so "not decided" is only offered before graduation --}}
                    <label class="tile" x-show="stage !== 'graduate'"><input type="radio" name="stream" value="" x-model="stream" @click="pick()" :disabled="stage === 'graduate'"><div>{{ __('Not decided yet') }}</div></label>
                </div>
            </fieldset>

            <div x-cloak x-show="cur === 'school'" x-ref="school" x-transition:enter.opacity.duration.200ms>
                <label for="school_percentage" class="h-section block">{{ __('What is your high-school percentage?') }}</label>
                <div class="relative mt-6 max-w-[220px]">
                    <input id="school_percentage" name="school_percentage" type="number" min="0" max="100" step="0.01" inputmode="decimal" placeholder="—" value="{{ old('school_percentage', $record->school_percentage) }}" class="field h-14 pe-10 text-xl font-semibold">
                    <span class="pointer-events-none absolute end-4 top-1/2 -translate-y-1/2 text-muted">%</span>
                </div>
                @error('school_percentage')<p class="field-error">{{ $message }}</p>@enderror
                <p class="hint" x-show="!canSit">{{ __('Leave empty if you have no result yet.') }}</p>
            </div>

            <fieldset x-cloak x-show="cur === 'apt'" x-ref="apt" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('Any aptitude test scores?') }}</legend>
                <div class="mt-6 grid grid-cols-2 gap-4">
                    @foreach ($apt as [$name, $label])
                        <div><label for="{{ $name }}" class="label">{{ $label }}</label>
                            <div class="relative"><input id="{{ $name }}" name="{{ $name }}" type="number" min="0" max="100" step="0.01" inputmode="decimal" placeholder="—" value="{{ old($name, $record->{$name}) }}" class="field pe-9">
                                <span class="pointer-events-none absolute end-3 top-1/2 -translate-y-1/2 text-muted">%</span></div>
                            @error($name)<p class="field-error">{{ $message }}</p>@enderror</div>
                    @endforeach
                </div>
            </fieldset>

            <fieldset x-cloak x-show="cur === 'subjects'" x-ref="subjects" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('Which subjects do you like most?') }}</legend>
                <div class="mt-6 flex flex-wrap gap-2">
                    @foreach (config('masari.subjects') as $s)
                        <label class="chip"><input type="checkbox" name="favorite_subjects[]" value="{{ $s }}" @checked(in_array($s, old('favorite_subjects', $profile->favorite_subjects ?? [])))><span>{{ __($s) }}</span></label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset x-cloak x-show="cur === 'interests'" x-ref="interests" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('What are you interested in?') }}</legend>
                <div class="mt-6 flex flex-wrap gap-2">
                    @foreach (config('masari.interests') as $s)
                        <label class="chip"><input type="checkbox" name="interests[]" value="{{ $s }}" @checked(in_array($s, old('interests', $profile->interests ?? [])))><span>{{ __($s) }}</span></label>
                    @endforeach
                </div>
            </fieldset>
        </div>

        <div class="mt-6 flex items-center gap-2 border-t border-line pt-5">
            <button type="button" class="btn btn-white" @click="go(i - 1)" :disabled="i === 0"><x-icon name="arrow" :size="16" class="rotate-180 rtl:rotate-0 rtl:scale-x-100" />{{ __('Back') }}</button>
            <span class="grow"></span>
            <button type="button" class="btn btn-quiet" x-show="!last" @click="go(i + 1)">{{ __('Skip') }}</button>
            <button type="button" class="btn btn-primary" x-show="!last" @click="go(i + 1)">{{ __('Next') }}<x-icon name="arrow" :size="16" /></button>
            <button class="btn btn-primary" x-cloak x-show="last"><x-icon name="check" :size="16" />{{ __('Finish') }}</button>
        </div>
    </form>
    <p class="mt-4 text-center text-sm text-muted">{{ __('Every question is optional. Change answers any time.') }}</p>
</div>
@endsection
