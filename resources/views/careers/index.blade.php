@extends('layouts.app')
@section('title', __('Explore careers'))

@section('content')
@php $cats = $careers->map(fn ($c) => $c->t('category'))->filter()->unique()->values(); @endphp
<div class="wrap" x-data="{
        q: @js($q), cat: '', shown: 0,
        match(el) { return (!this.cat || el.dataset.cat === this.cat) && (!this.q || masariMatch(el.dataset.text, this.q)); },
        count() { this.$nextTick(() => this.shown = [...this.$refs.list.children].filter(el => el.style.display !== 'none').length); }
    }" x-init="count(); $watch('q', () => count()); $watch('cat', () => count())">
    <x-page-head :title="__('Explore careers')" />

    <div class="relative" role="search">
        <label for="q" class="sr-only">{{ __('Search careers') }}</label>
        <x-icon name="search" class="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-muted" />
        <input id="q" type="search" x-model.debounce.120ms="q" class="field field-pill h-12 border-line bg-surface" placeholder="{{ __('Search a career, for example Software Developer') }}" autocomplete="off">
    </div>
    @if ($cats->isNotEmpty())
        <div class="-mx-4 mt-3 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="{{ __('Filter by category') }}">
            <label class="chip shrink-0"><input type="radio" name="cat" value="" x-model="cat"><span>{{ __('All categories') }}</span></label>
            @foreach ($cats as $cat)<label class="chip shrink-0"><input type="radio" name="cat" value="{{ $cat }}" x-model="cat"><span>{{ $cat }}</span></label>@endforeach
        </div>
    @endif

    <p class="mt-5 text-sm text-muted" aria-live="polite"><span x-text="shown"></span> {{ __('careers shown') }}</p>

    <div x-ref="list" class="mt-4 grid gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3">
        @foreach ($careers as $c)
            <div x-show="match($el)" data-cat="{{ $c->t('category') }}" data-text="{{ $c->title_en }} {{ $c->title_ar }} {{ $c->category_en }} {{ $c->category_ar }}">
                <article class="card card-link group relative flex h-full flex-col">
                    <span class="flex h-11 w-11 items-center justify-center rounded-full bg-lilac text-iris"><x-icon name="briefcase" /></span>
                    <h2 class="mt-4 text-lg leading-6 font-semibold"><a href="{{ route('careers.show', $c) }}" class="after:absolute after:inset-0 after:rounded-card">{{ $c->t('title') }}</a></h2>
                    <p class="text-sm text-muted">{{ $c->t('category') }}</p>
                    <p class="mt-3 grow text-sm leading-5 text-deep">{{ $c->t('overview') }}</p>
                    <div class="mt-5 flex items-center justify-between border-t border-line pt-4 text-sm">
                        <span class="text-muted">{{ trans_choice('{1} :count linked major|[2,*] :count linked majors', $c->majors_count, ['count' => $c->majors_count]) }}</span>
                        <span class="inline-flex items-center gap-1 font-semibold text-iris">{{ __('View career') }}<x-icon name="arrow" :size="16" class="transition-transform group-hover:translate-x-1 rtl:group-hover:-translate-x-1" /></span>
                    </div>
                </article>
            </div>
        @endforeach
    </div>

    <x-empty x-cloak x-show="shown === 0" icon="search" sticker="pip-detective" :title="__('No career matches this search')" class="mt-4">
        <x-slot:action><button type="button" class="btn btn-white btn-sm" @click="q = ''; cat = ''">{{ __('Clear search and filter') }}</button></x-slot:action>
    </x-empty>
</div>
@endsection
