@extends('layouts.app')
@section('title', __('Explore majors'))

@section('content')
<div class="wrap" x-data="{
        q: @js($q), college: @js($college), shown: 0,
        match(el) { return (!this.college || el.dataset.college === this.college) && (!this.q || masariMatch(el.dataset.text, this.q)); },
        count() { this.$nextTick(() => this.shown = [...this.$refs.list.children].filter(el => el.style.display !== 'none').length); }
    }" x-init="count(); $watch('q', () => count()); $watch('college', () => count())">
    <x-page-head :title="__('Explore majors')" />

    <div class="sticky top-14 z-20 -mx-4 bg-canvas/95 px-4 pb-4 backdrop-blur lg:top-16">
        <div class="relative" role="search">
            <label for="q" class="sr-only">{{ __('Search majors') }}</label>
            <x-icon name="search" class="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-muted" />
            <input id="q" type="search" x-model.debounce.120ms="q" class="field field-pill h-12 border-line bg-surface" placeholder="{{ __('Search by major name in Arabic or English') }}" autocomplete="off">
        </div>
        <div class="-mx-4 mt-3 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="{{ __('Filter by college') }}">
            <label class="chip shrink-0"><input type="radio" name="college" value="" x-model="college"><span>{{ __('All colleges') }}</span></label>
            @foreach ($colleges as $c)
                <label class="chip shrink-0"><input type="radio" name="college" value="{{ $c->id }}" x-model="college"><span>{{ $c->t('name') }}<span class="opacity-60">{{ $c->majors_count }}</span></span></label>
            @endforeach
        </div>
    </div>

    <p class="mt-2 text-sm text-muted" aria-live="polite"><span x-text="shown"></span> {{ __('majors shown') }}</p>

    <div x-ref="list" class="mt-4 grid gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
        @foreach ($majors as $m)
            <div x-show="match($el)" data-college="{{ $m->college_id }}" data-text="{{ $m->name_en }} {{ $m->name_ar }} {{ $m->field_en }} {{ $m->field_ar }}">
                <x-major-card :major="$m" :saved="in_array($m->id, $savedIds)" />
            </div>
        @endforeach
    </div>

    <x-empty x-cloak x-show="shown === 0" icon="search" sticker="pip-detective" :title="__('No major matches this search')" class="mt-4">
        <x-slot:action><button type="button" class="btn btn-white btn-sm" @click="q = ''; college = ''">{{ __('Clear search and filter') }}</button></x-slot:action>
    </x-empty>

    <x-notice tone="plain" class="mt-10">{{ __('Major descriptions are sample records. Admission rules come from Kuwait University.') }}</x-notice>
</div>
@endsection
