@extends('layouts.app')
@section('title', __('Calculator'))

@section('content')
@php
$fields = collect(\App\Services\AdmissionEvaluator::fields())->map(fn ($label, $name) => [$name, $label])->values()->all();
// Which score fields each major counts, so the form only asks for the ones the chosen major uses.
$needs = $majors->mapWithKeys(fn ($m) => [$m->id => collect($m->rule?->weights ?? [])->keys()->map(fn ($key) => \App\Services\AdmissionEvaluator::COMPONENTS[$key] ?? null)->filter()->values()]);
@endphp
<div class="wrap">
    <x-page-head :title="__('Calculator')" :lead="__('Pick a major and enter the scores you have, or the ones you expect.')" />

    <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
        <form method="POST" action="{{ route('calculator.run') }}" data-keep="calculator" class="card sm:p-8"
            x-data="{ init() { masariKeep(this, 'calculator', ['stage', 'v']) }, stage: @js(old('stage', $stage)), major: @js((string) old('major_id', $picked)), needs: @js($needs),
                asks(name) { return !this.needs[this.major] || this.needs[this.major].includes(name) },
                v: @js(collect($fields)->mapWithKeys(fn ($f) => [$f[0] => old($f[0], $record->{$f[0]} ?? null)])), busy: false }" @submit="busy = true">
            @csrf
            <fieldset>
                <legend class="form-group">{{ __('About your studies') }}</legend>
                <div class="grid gap-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="major_id" class="label">{{ __('Major') }}</label>
                    <select id="major_id" name="major_id" x-model="major" class="field @error('major_id') border-bad @enderror" required>
                        <option value="">{{ __('Choose a major') }}</option>
                        @foreach ($majors->groupBy(fn ($m) => $m->college->t('name')) as $college => $group)
                            <optgroup label="{{ $college }}">
                                @foreach ($group as $m)<option value="{{ $m->id }}" @selected((int) old('major_id', $picked) === $m->id)>{{ $m->t('name') }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('major_id')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="stage" class="label">{{ __('Academic stage') }}</label>
                    <select id="stage" name="stage" x-model="stage" class="field">
                        @foreach ($stages as $key)<option value="{{ $key }}">{{ __(config("masari.stages.$key")) }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="stream" class="label">{{ __('Academic stream') }} <span x-cloak x-show="stage === 'grade10'" class="font-normal text-muted">({{ __('optional') }})</span></label>
                    <select id="stream" name="stream" class="field">
                        <option value="">{{ __('Not chosen yet') }}</option>
                        @foreach (config('masari.streams') as $key => $label)<option value="{{ $key }}" @selected(old('stream', $stream) === $key)>{{ __($label) }}</option>@endforeach
                    </select>
                </div>
                </div>
            </fieldset>

            <fieldset class="mt-8">
                <legend class="form-group">{{ __('Your scores') }}</legend>
                <p class="hint -mt-1 mb-4">{{ __('Each score is a percentage from 0 to 100. Leave one empty to skip it.') }}</p>
                <div class="grid gap-5 sm:grid-cols-2">
                @foreach ($fields as [$name, $label])
                    <div x-show="asks('{{ $name }}')">
                        <label for="{{ $name }}" class="label">{{ $label }}</label>
                        <div class="relative">
                            <input id="{{ $name }}" name="{{ $name }}" :disabled="!asks('{{ $name }}')" type="number" min="0" max="100" step="0.01" inputmode="decimal" x-model="v.{{ $name }}" class="field num pe-9 @error($name) border-bad @enderror">
                            <span class="pointer-events-none absolute end-3 top-1/2 -translate-y-1/2 text-muted">%</span>
                        </div>
                        @error($name)<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                </div>
            </fieldset>

            <div class="mt-8 flex justify-end">
                <button class="btn btn-primary" :disabled="busy"><x-icon name="calculator" :size="18" />
                    <span x-show="!busy">{{ __('Calculate') }}</span><span x-cloak x-show="busy">{{ __('Calculating…') }}</span></button>
            </div>
        </form>

        <aside class="space-y-4">
            <x-notice tone="plain">{{ __('Meeting the published conditions is not a guarantee of admission.') }} <a href="{{ route('about') }}#sources" class="link font-medium">{{ __('Sources') }}</a></x-notice>
            @if ($hasResults)<a href="{{ route('calculator.results') }}" class="card card-link flex items-center justify-between gap-3 font-semibold">{{ __('My eligibility results') }}<x-icon name="arrow" :size="18" class="text-muted" /></a>@endif
            @unless ($student)
                <a href="{{ route('calculator.gpa') }}" class="card card-link flex items-center justify-between gap-3"><span><span class="block font-semibold">{{ __('GPA calculator') }}</span><span class="block text-sm text-muted">{{ __('For current KU students.') }}</span></span><x-icon name="arrow" :size="18" class="shrink-0 text-muted" /></a>
            @endunless
        </aside>
    </div>
</div>
@endsection
