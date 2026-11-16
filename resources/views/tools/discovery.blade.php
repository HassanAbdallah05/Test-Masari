@extends('layouts.app')
@section('title', __('Quick Discovery'))

@section('content')
<div class="wrap max-w-[640px] pt-8 sm:pt-14"
    x-data="{ i: 0, busy: false, majors: @js($catalogue), career: @js(old('career', $profile->career_preferences ?? '')),
        init() { masariKeep(this, 'discovery', ['i', 'interests', 'subjects', 'activities', 'field', 'career']) },
        interests: @js(old('interests', $profile->interests ?? [])), subjects: @js(old('subjects', $profile->favorite_subjects ?? [])), activities: @js(old('activities', [])), field: @js(old('field')),
        points(m) { return this.interests.filter(x => m.interests.includes(x)).length + this.subjects.filter(x => m.subjects.includes(x)).length + this.activities.filter(x => m.activities.includes(x)).length },
        get fields() {
            const top = this.majors.map(m => ({ m, p: this.points(m) })).filter(r => r.p > 0).sort((a, b) => b.p - a.p).slice(0, 5);
            const seen = new Map(); top.forEach(r => { if (r.m.field_key && !seen.has(r.m.field_key)) seen.set(r.m.field_key, r.m.field) });
            return [...seen].map(([key, label]) => ({ key, label }));
        },
        get flow() { return ['interests', 'subjects', 'activities', ...(this.fields.length > 1 ? ['field'] : []), 'career'] },
        get cur() { return this.flow[this.i] }, get last() { return this.i === this.flow.length - 1 },
        go(n) { this.i = Math.max(0, Math.min(this.flow.length - 1, n)); if (this.cur === 'career') this.$nextTick(() => this.$refs.career?.focus()) },
        unsure(key) { this[key] = key === 'field' ? null : (key === 'career' ? '' : []); if (this.last) this.$nextTick(() => this.$refs.form.requestSubmit()); else this.go(this.i + 1) },
        toggleActivity(d) { this.activities.includes(d) ? this.activities = this.activities.filter(x => x !== d) : (this.activities.length < 2 && this.activities.push(d)) } }">

    <a href="{{ route('recommendations') }}" class="link mb-4 inline-flex items-center gap-1.5 text-sm font-medium"><x-icon name="arrow" :size="16" class="rotate-180 rtl:rotate-0 rtl:scale-x-100" />{{ __('Recommendations') }}</a>

    @error('discovery')<p class="mb-4 rounded-card bg-bad-bg px-4 py-3 text-sm font-medium text-bad" role="alert">{{ $message }}</p>@enderror

    <form x-ref="form" method="POST" action="{{ route('discovery.run') }}" class="card sm:p-8" @submit="busy = true">
        @csrf
        <template x-for="v in interests" :key="'i' + v"><input type="hidden" name="interests[]" :value="v"></template>
        <template x-for="v in subjects" :key="'s' + v"><input type="hidden" name="subjects[]" :value="v"></template>
        <template x-for="v in activities" :key="'a' + v"><input type="hidden" name="activities[]" :value="v"></template>
        <input type="hidden" name="field" :value="flow.includes('field') ? (field ?? '') : ''">

        <div class="flex items-center gap-3">
            <span class="badge badge-warn">{{ __('Preliminary') }}</span>
            <ol class="flex grow gap-1.5" aria-label="{{ __('Progress') }}">
                <template x-for="(key, n) in flow" :key="key">
                    <li class="grow"><button type="button" @click="go(n)" :aria-current="i === n ? 'step' : null" :aria-label="n + 1"
                        class="block h-2 w-full rounded-full transition-colors" :class="i === n ? 'bg-iris' : (i > n ? 'bg-iris/40' : 'bg-lilac')"></button></li>
                </template>
            </ol>
            <span class="text-sm font-medium text-muted"><span x-text="i + 1"></span> / <span x-text="flow.length"></span></span>
        </div>

        <div class="mt-8 min-h-[320px]">
            <fieldset x-show="cur === 'interests'" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('What are you interested in?') }}</legend>
                <div class="mt-6 flex flex-wrap gap-2">
                    @foreach (config('masari.interests') as $s)
                        <label class="chip"><input type="checkbox" value="{{ $s }}" x-model="interests"><span>{{ __($s) }}</span></label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset x-cloak x-show="cur === 'subjects'" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('Which subjects do you like most?') }}</legend>
                <div class="mt-6 flex flex-wrap gap-2">
                    @foreach (config('masari.subjects') as $s)
                        <label class="chip"><input type="checkbox" value="{{ $s }}" x-model="subjects"><span>{{ __($s) }}</span></label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset x-cloak x-show="cur === 'activities'" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('Which sounds most like you?') }}</legend>
                <p class="hint mt-1">{{ __('Pick up to two.') }}</p>
                <div class="mt-5 grid gap-2.5">
                    @foreach (config('masari.riasec') as $d => [$name, $desc])
                        <button type="button" @click="toggleActivity('{{ $d }}')" :aria-pressed="activities.includes('{{ $d }}')" :disabled="!activities.includes('{{ $d }}') && activities.length >= 2"
                            class="flex min-h-14 items-center gap-3 rounded-card border px-4 py-3 text-start font-medium transition active:scale-[.985] disabled:opacity-40"
                            :class="activities.includes('{{ $d }}') ? 'border-iris bg-lilac text-iris-deep shadow-[inset_0_0_0_1px_var(--color-iris)]' : 'border-line bg-surface text-deep hover:border-iris'">{{ __($desc) }}</button>
                    @endforeach
                </div>
            </fieldset>

            {{-- Follow-up chosen from the answers so far: only asked when they point to more than one field --}}
            <fieldset x-cloak x-show="cur === 'field'" x-transition:enter.opacity.duration.200ms>
                <legend class="h-section">{{ __('Your answers point to more than one field. Which draws you more?') }}</legend>
                <div class="mt-6 grid gap-3 sm:grid-cols-2">
                    <template x-for="f in fields" :key="f.key">
                        <label class="tile"><input type="radio" :value="f.key" x-model="field"><div x-text="f.label"></div></label>
                    </template>
                </div>
            </fieldset>

            {{-- Last question: a career in mind, if any. Kept on the profile as well. --}}
            <div x-cloak x-show="cur === 'career'" x-transition:enter.opacity.duration.200ms>
                <label for="career" class="h-section block">{{ __('Any careers in mind?') }}</label>
                <p class="hint mt-1">{{ __('Optional. For example: doctor, software developer, teacher.') }}</p>
                <textarea id="career" name="career" x-ref="career" x-model="career" rows="4" maxlength="500" class="field mt-5"></textarea>
            </div>
        </div>

        <div class="mt-6 flex flex-wrap items-center gap-2 border-t border-line pt-5">
            <button type="button" class="btn btn-white" @click="go(i - 1)" :disabled="i === 0"><x-icon name="arrow" :size="16" class="rotate-180 rtl:rotate-0 rtl:scale-x-100" />{{ __('Back') }}</button>
            <span class="grow"></span>
            <button type="button" class="btn btn-quiet" @click="unsure(cur)">{{ __('Not sure') }}</button>
            <button type="button" class="btn btn-primary" x-show="!last" @click="go(i + 1)">{{ __('Next') }}<x-icon name="arrow" :size="16" /></button>
            <button class="btn btn-primary" x-cloak x-show="last" :disabled="busy"><x-icon name="sparkle" :size="16" />{{ __('See suggestions') }}</button>
        </div>
    </form>
    <p class="mt-4 text-center text-sm text-muted">{{ __('No grades needed. Suggestions are preliminary.') }}</p>
</div>
@endsection
