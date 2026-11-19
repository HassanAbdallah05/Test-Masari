@extends('layouts.app')
@section('title', __('Admission calculator'))

@section('content')
@php
$fields = collect(\App\Services\AdmissionEvaluator::fields())->map(fn ($label, $name) => [$name, $label])->values()->all();
@endphp
<div class="wrap">
    <x-page-head :title="$plan->isNotEmpty() ? __('Plan ahead for admission') : __('Check my eligibility')" />
    @if ($canSit)<x-agent-ask class="mb-6">{{ __('Which scores do you have? An empty field never counts as zero.') }}</x-agent-ask>@endif

    @unless ($canSit)
        @php $ku = $profile->stage === 'ku'; @endphp
        @if ($plan->isNotEmpty())
            {{-- Grade 10 and 11: nothing can be checked yet, so show what each major will ask for --}}
            <x-notice>{{ __('The eligibility check opens in Grade 12, when aptitude tests can be taken. Until then, this is what each major asks for and what you will need to have ready.') }}</x-notice>
            <div class="mt-4 flex flex-wrap gap-2"><span class="badge badge-ok">{{ __('Interest suitability: Available') }}</span><span class="badge badge-neutral">{{ __('Admission: Not checked') }}</span></div>

            <div class="mt-6 space-y-3">
                @foreach ($plan as $row)
                    @php $m = $row['major']; @endphp
                    <article x-data="{ open: {{ $row['saved'] ? 'true' : 'false' }} }" class="card p-0 sm:p-0">
                        <button type="button" @click="open = !open" :aria-expanded="open" class="flex w-full flex-wrap items-center gap-x-4 gap-y-2 p-4 text-start sm:p-5">
                            <span class="min-w-0 grow basis-52"><span class="block font-semibold">{{ $m->t('name') }}</span><span class="block text-sm text-muted">{{ $m->college->t('name') }}</span></span>
                            @if ($row['saved'])<span class="badge badge-iris"><x-icon name="bookmark" :size="12" class="fill-current" />{{ __('Saved') }}</span>@endif
                            <x-icon name="arrow" :size="18" class="text-muted transition-transform" ::class="open ? '-rotate-90' : 'rotate-90'" />
                        </button>
                        <div x-cloak x-show="open" x-collapse.duration.200ms class="border-t border-line px-4 py-4 text-sm sm:px-5">
                            @if ($row['needs'])
                                <div class="grid gap-5 sm:grid-cols-2">
                                    <div>
                                        <p class="font-semibold">{{ __('Requirements') }}</p>
                                        <ul class="mt-2 space-y-1.5 text-deep">@foreach ($row['needs']['minimums'] as $line)<li class="cmp-item"><span class="cmp-dot"></span>{{ $line }}</li>@endforeach</ul>
                                        <p class="hint mt-3">{{ __('Equivalent average') }}: {{ $row['needs']['formula'] }}</p>
                                    </div>
                                    <div>
                                        <p class="font-semibold">{{ __('What you will need later') }}</p>
                                        <ul class="mt-2 space-y-1.5 text-deep">@foreach ($row['needs']['needs'] as $line)<li class="cmp-item"><span class="cmp-dot"></span>{{ $line }}</li>@endforeach</ul>
                                    </div>
                                </div>
                            @else
                                <p class="text-muted">{{ \App\Services\AdmissionEvaluator::statusHelp('not_checked') }}</p>
                            @endif
                            <div class="mt-4 flex flex-wrap gap-2">
                                <a href="{{ route('majors.show', $m) }}" class="btn btn-white btn-sm">{{ __('View details') }}</a>
                                <x-save-button :major="$m" :saved="$row['saved']" :small="true" />
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="mt-8 flex flex-wrap gap-2">
                <a href="{{ route('recommendations') }}" class="btn btn-primary"><x-icon name="compass" :size="18" />{{ __('Find majors that match me') }}</a>
                <a href="{{ route('profile') }}" class="btn btn-white">{{ __('Update my profile') }}</a>
            </div>
        @else
        <x-empty sticker="pip-thinking" :title="$ku ? __('This calculator is for high-school applicants') : __('Admission is checked from Grade 12')">
            {{ $ku ? __('Transfer rules are not in Masari yet.') : __('Aptitude tests open in Grade 12. Until then, explore by interest.') }}
            <div class="mt-3 flex flex-wrap justify-center gap-2"><span class="badge badge-ok">{{ __('Interest suitability: Available') }}</span><span class="badge badge-neutral">{{ $ku ? __('Transfer: Not checked') : __('Admission: Not checked') }}</span></div>
            <x-slot:action>
                <a href="{{ route('questionnaire') }}" class="btn btn-primary btn-sm">{{ __('Start the questionnaire') }}</a>
                <a href="{{ route('profile') }}" class="btn btn-white btn-sm">{{ __('Update my profile') }}</a>
            </x-slot:action>
        </x-empty>
        @endif
    @else

    <div class="grid gap-6 lg:grid-cols-[1fr_360px]">
        <form method="POST" action="{{ route('calculator.run') }}" data-keep="calculator" class="card sm:p-8"
            x-data="{ init() { masariKeep(this, 'calculator', ['stage', 'v']) }, stage: @js(old('stage', $profile->stage)), v: @js(collect($fields)->mapWithKeys(fn ($f) => [$f[0] => old($f[0], $record->{$f[0]})])), busy: false,
                get filled() { return Object.values(this.v).filter(x => x !== null && x !== '').length } }" @submit="busy = true">
            @csrf
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="stage" class="label">{{ __('Academic stage') }}</label>
                    <select id="stage" name="stage" x-model="stage" class="field">
                        @foreach (config('masari.admission.aptitude_stages') as $key)<option value="{{ $key }}">{{ __(config("masari.stages.$key")) }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="stream" class="label">{{ __('Academic stream') }}</label>
                    <select id="stream" name="stream" class="field">
                        <template x-if="stage !== 'graduate'"><option value="">{{ __('Not chosen yet') }}</option></template>
                        @foreach (config('masari.streams') as $key => $label)<option value="{{ $key }}" @selected(old('stream', $profile->stream) === $key)>{{ __($label) }}</option>@endforeach
                    </select>
                </div>
                @foreach ($fields as [$name, $label])
                    <div>
                        <label for="{{ $name }}" class="label">{{ $label }}</label>
                        <div class="relative">
                            <input id="{{ $name }}" name="{{ $name }}" type="number" min="0" max="100" step="0.01" inputmode="decimal" x-model="v.{{ $name }}" placeholder="—" class="field pe-9 @error($name) border-bad @enderror">
                            <span class="pointer-events-none absolute end-3 top-1/2 -translate-y-1/2 text-muted">%</span>
                        </div>
                        @error($name)<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>

            <div class="mt-6 rounded-card bg-canvas p-4">
                <div class="flex items-center justify-between text-sm"><span class="font-medium">{{ __('Filled') }}</span><span class="font-semibold"><span x-text="filled"></span> / {{ count($fields) }}</span></div>
                <div class="bar mt-2"><i :style="`width: ${filled / {{ count($fields) }} * 100}%`"></i></div>
            </div>

            <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <span></span>
                <button class="btn btn-primary" :disabled="busy"><x-icon name="calculator" :size="18" /><span x-show="!busy">{{ __('Check requirements') }}</span><span x-cloak x-show="busy">{{ __('Checking…') }}</span></button>
            </div>
        </form>

        <aside class="space-y-6">
            <x-notice tone="plain">{{ __('Weights from Kuwait University, :cycle. Seats are competitive, so this is not an admission decision.', ['cycle' => config('masari.admission.cycle')]) }} <a href="{{ route('about') }}#sources" class="link font-medium">{{ __('Sources') }}</a></x-notice>
            @if ($history->isNotEmpty())
                <section class="card">
                    <h2 class="font-semibold">{{ __('Earlier calculations') }}</h2>
                    <ul class="mt-3 divide-y divide-line text-sm">
                        @foreach ($history as $h)
                            <li><a href="{{ route('calculator.results', $h) }}" class="flex items-center justify-between gap-3 py-2.5 hover:text-iris"><span>{{ $h->created_at->translatedFormat('j M Y, H:i') }}</span><span class="badge badge-ok">{{ $h->summary['meets'] ?? 0 }} <x-icon name="check" :size="12" /></span></a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
    @endunless
</div>
@endsection
