@extends('layouts.app')
@section('title', __('Interest questionnaire'))

@section('content')
@php
$loc = app()->getLocale() === 'ar' ? 'ar' : 'en';
$scale = config('masari.questionnaire.scale');
$questions = collect($items)->map(fn ($i) => ['id' => $i['id'], 'text' => $i[$loc]])->values();
$retake = $errors->any() || request()->boolean('retake');
@endphp
<div class="wrap max-w-[640px] pt-8 sm:pt-14"
    x-data="{ items: @js($questions), answers: {}, step: {{ ($latest && ! $retake) ? -2 : -1 }}, busy: false, timer: null,
        init() { masariKeep(this, 'questionnaire', ['answers', 'step']) },
        get total() { return this.items.length }, get done() { return Object.keys(this.answers).length },
        get firstSkipped() { return this.items.findIndex(q => this.answers[q.id] === undefined) },
        choose(v) { const i = this.step; this.answers[this.items[i].id] = v; clearTimeout(this.timer); this.timer = setTimeout(() => { if (this.step === i) this.step = (this.done === this.total || i === this.total - 1) ? this.total : i + 1 }, 220) } }"
    @keydown.window="if (step >= 0 && step < total && ['1','2','3','4','5'].includes($event.key)) choose(Number($event.key) - 1)">
    <a href="{{ route('recommendations') }}" class="link mb-4 inline-flex items-center gap-1.5 text-sm font-medium"><x-icon name="arrow" :size="16" class="rotate-180 rtl:rotate-0 rtl:scale-x-100" />{{ __('Recommendations') }}</a>

    @error('answers')<p class="mb-4 rounded-card bg-bad-bg px-4 py-3 text-sm font-medium text-bad" role="alert">{{ __('Answer every question before finishing.') }}</p>@enderror
    @if (session('status'))<p class="mb-4 rounded-card bg-ok-bg px-4 py-3 text-sm font-medium text-ok" role="status">{{ session('status') }}</p>@endif

    {{-- Saved result --}}
    @if ($latest)
        <section x-show="step === -2" class="card sm:p-8">
            <h2 class="h-section">{{ __('Your six interest areas') }}</h2>
            <p class="mt-2 text-sm text-muted">{{ __('Scores from 0 to :max.', ['max' => $max]) }}</p>
            <ul class="mt-6 space-y-5">
                @foreach (collect($latest->scores)->sortDesc() as $d => $v)
                    <li>
                        <div class="flex items-baseline justify-between gap-3"><span class="font-semibold">{{ __(config("masari.riasec.$d.0")) }}</span><span class="text-sm font-semibold text-muted">{{ $v }} / {{ $max }}</span></div>
                        <div class="bar mt-2" role="img" aria-label="{{ $v }} / {{ $max }}"><i style="width: {{ $max ? $v / $max * 100 : 0 }}%"></i></div>
                    </li>
                @endforeach
            </ul>
            <x-notice tone="plain" class="mt-6">{{ __('What you enjoy, not a diagnosis or a prediction.') }}</x-notice>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('recommendations') }}" class="btn btn-primary"><x-icon name="sparkle" :size="18" />{{ __('See recommendations') }}</a>
                <button type="button" class="btn btn-white" @click="answers = {}; step = -1">{{ __('Retake the questionnaire') }}</button>
                <button type="button" class="btn btn-quiet" x-cloak x-show="done" @click="step = Math.max(0, firstSkipped)">{{ __('Continue where I stopped') }}</button>
            </div>
        </section>
    @endif

    {{-- Introduction --}}
    <section x-cloak x-show="step === -1" class="card sm:p-8">
        <x-sticker name="pip-headphones" :size="88" :rotate="-6" class="mb-4 block" />
        <span class="badge badge-warn">{{ __('Preview') }}</span>
        <h1 class="h-section mt-4">{{ __('30 questions, 5 minutes') }}</h1>
        <p class="mt-3 leading-7 text-deep">{{ __('Say how much you would like each activity. No right answers.') }}</p>
        <p class="hint mt-2">{{ __('Demo questions, not the final O*NET set.') }}</p>
        <button type="button" class="btn btn-primary mt-7" @click="step = done ? Math.max(0, firstSkipped) : 0">{{ __('Start the questionnaire') }}<x-icon name="arrow" :size="18" /></button>
    </section>

    {{-- One question at a time. Each bar returns to its question. --}}
    <section x-cloak x-show="step >= 0 && step < total" class="card sm:p-8">
        <div class="flex items-center gap-3">
            <ol class="flex grow gap-0.5 sm:gap-1" aria-label="{{ __('Progress') }}">
                <template x-for="(q, n) in items" :key="q.id">
                    <li class="grow"><button type="button" @click="step = n" :aria-current="step === n ? 'step' : null" :aria-label="n + 1"
                        class="block h-2 w-full rounded-full transition-colors" :class="step === n ? 'bg-iris' : (answers[q.id] !== undefined ? 'bg-iris/40' : 'bg-lilac')"></button></li>
                </template>
            </ol>
            <span class="shrink-0 text-sm font-medium text-muted" aria-live="polite"><span x-text="step + 1"></span> / <span x-text="total"></span></span>
        </div>

        <div class="mt-8 min-h-[400px]">
            <p class="text-sm font-medium text-muted">{{ __('How much would you like to…') }}</p>
            <template x-for="(q, i) in items" :key="q.id">
                <fieldset x-show="step === i" x-transition:enter.opacity.duration.200ms>
                    <legend class="h-section mt-1" x-text="q.text"></legend>
                    <div class="mt-6 grid gap-2.5">
                        @foreach ($scale as $v => $label)
                            <label class="tile"><input type="radio" :name="`q${q.id}`" value="{{ $v }}" :checked="answers[q.id] === {{ $v }}" @change="choose({{ $v }})">
                                <div><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-line bg-surface text-sm font-semibold text-muted">{{ $v + 1 }}</span>{{ __($label) }}</div></label>
                        @endforeach
                    </div>
                </fieldset>
            </template>
        </div>

        <div class="mt-6 flex items-center gap-2 border-t border-line pt-5">
            <button type="button" class="btn btn-white" @click="step--" :disabled="step === 0"><x-icon name="arrow" :size="16" class="rotate-180 rtl:rotate-0 rtl:scale-x-100" />{{ __('Back') }}</button>
            <span class="grow"></span>
            <button type="button" class="btn btn-quiet" @click="step++" x-show="answers[items[step]?.id] === undefined">{{ __('Skip') }}</button>
            <button type="button" class="btn btn-primary" @click="step++" x-show="answers[items[step]?.id] !== undefined"><span x-show="step < total - 1">{{ __('Next') }}</span><span x-cloak x-show="step === total - 1">{{ __('Finish') }}</span><x-icon name="arrow" :size="16" /></button>
        </div>
    </section>
    <p class="mt-4 text-center text-sm text-muted" x-cloak x-show="step >= 0 && step < total">{{ __('Skip and come back any time. Keys 1 to 5 also answer.') }}</p>

    {{-- Completion --}}
    <form x-cloak x-show="step === total" method="POST" action="{{ route('questionnaire.store') }}" class="card text-center sm:p-10" @submit="busy = true">
        @csrf
        <template x-for="q in items" :key="q.id"><input type="hidden" :name="`answers[${q.id}]`" :value="answers[q.id]"></template>
        <div x-show="done === total">
            @if (config('masari.stickers'))<div class="flex justify-center"><x-sticker name="pip-rocket" :size="96" :rotate="-6" /></div>
            @else<span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-ok-bg text-ok"><x-icon name="check" :size="28" /></span>@endif
            <h2 class="h-section mt-4">{{ __('All 30 answered') }}</h2>
            <div class="mt-7 flex flex-col justify-center gap-3 sm:flex-row">
                <button type="button" class="btn btn-white" @click="step = total - 1">{{ __('Review answers') }}</button>
                <button class="btn btn-primary" :disabled="busy || done < total">{{ __('Save and see my results') }}</button>
            </div>
        </div>
        <div x-cloak x-show="done < total">
            @if (config('masari.stickers'))<div class="flex justify-center"><x-sticker name="pip-detective" :size="96" :rotate="6" /></div>
            @else<span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-warn-bg text-warn"><x-icon name="help" :size="28" /></span>@endif
            <h2 class="h-section mt-4"><span x-text="total - done"></span> {{ __('skipped') }}</h2>
            <p class="mx-auto mt-2 max-w-md text-muted">{{ __('Answer them to see your result.') }}</p>
            <button type="button" class="btn btn-primary mt-7" @click="step = firstSkipped">{{ __('Go to skipped questions') }}<x-icon name="arrow" :size="16" /></button>
        </div>
    </form>
</div>
@endsection
