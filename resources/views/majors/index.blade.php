@extends('layouts.app')
@section('title', __('Explore majors'))

@section('content')
<div class="wrap" x-data="{
        q: @js($q), college: @js($college), shown: 0,
        match(el) { return (!this.college || el.dataset.college === this.college) && (!this.q || masariMatch(el.dataset.text, this.q)); },
        count() { this.$nextTick(() => this.shown = [...this.$refs.list.children].filter(el => el.style.display !== 'none').length); }
    }" x-init="count(); $watch('q', () => count()); $watch('college', () => count())">
    <x-page-head :title="$comparing ? __('Choose a major to compare') : __('Explore majors')" />

    @if ($comparing)
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-card border border-iris bg-surface px-4 py-3" role="status">
            <p class="text-sm">{{ __('Comparing with') }} <b class="font-semibold">{{ $comparing->t('name') }}</b>. {{ __('Choose one more major.') }}</p>
            <a href="{{ route('majors.show', $comparing) }}" class="btn btn-white btn-sm">{{ __('Cancel') }}</a>
        </div>
    @endif

    <div class="sticky top-14 z-20 -mx-4 bg-canvas px-4 pb-4 lg:top-16">
        <div class="relative" role="search">
            <label for="q" class="sr-only">{{ __('Search majors') }}</label>
            <x-icon name="search" class="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-muted" />
            <input id="q" type="search" x-model.debounce.120ms="q" class="field field-pill h-12 border-line bg-surface" placeholder="{{ __('Search by major name in Arabic or English') }}" autocomplete="off">
        </div>
        <div class="-mx-4 mt-3 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="{{ __('Filter by college') }}">
            <label class="chip shrink-0"><input type="radio" name="college" value="" x-model="college"><span>{{ __('All colleges') }}</span></label>
            @foreach ($colleges as $c)
                <label class="chip shrink-0"><input type="radio" name="college" value="{{ $c->id }}" x-model="college"><span>{{ $c->t('name') }}</span></label>
            @endforeach
        </div>
    </div>

    <p class="sr-only" aria-live="polite"><span x-text="shown"></span> {{ __('majors shown') }}</p>

    <div x-ref="list" class="mt-4 grid gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
        {{-- The picked major comes first so the student can see what they are comparing with. --}}
        @foreach ($comparing ? $majors->sortByDesc(fn ($m) => $m->id === $comparing->id) : $majors as $m)
            <div x-show="match($el)" data-college="{{ $m->college_id }}" data-text="{{ $m->name_en }} {{ $m->name_ar }} {{ $m->field_en }} {{ $m->field_ar }}">
                <x-major-card :major="$m" :saved="in_array($m->id, $savedIds)" :comparing="$comparing" />
            </div>
        @endforeach
    </div>

    <x-empty x-cloak x-show="shown === 0" icon="search" sticker="pip-detective" :title="__('No major matches this search')" class="mt-4">
        <x-slot:action><button type="button" class="btn btn-white btn-sm" @click="q = ''; college = ''">{{ __('Clear search and filter') }}</button></x-slot:action>
    </x-empty>

    <x-notice tone="plain" class="mt-10">{{ __('Major descriptions are sample records. Admission rules come from Kuwait University.') }}</x-notice>
</div>
@endsection
