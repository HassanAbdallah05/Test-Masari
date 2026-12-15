@extends('layouts.app')
@section('title', $major->t('name'))

@section('content')
@php
$rule = $major->rule; $na = __('Not yet available');
$tabs = ['overview' => [__('Overview'), 'book'], 'admission' => [__('Admission'), 'calculator'], 'careers' => [__('Careers'), 'briefcase']];
@endphp
<div class="wrap wrap-read pb-12" x-data="{ tab: @js(array_keys($tabs)).includes(location.hash.slice(1)) ? location.hash.slice(1) : 'overview', go(t) { this.tab = t; history.replaceState(null, '', '#' + t); } }">
    <x-page-head :title="$major->t('name')" :lead="$major->t('summary')" :back="route('majors.index')" :backLabel="__('All majors')" class="sm:pb-5">
        <x-slot:actions><x-save-button :major="$major" :saved="$saved" /></x-slot:actions>
    </x-page-head>

    <div class="flex flex-wrap items-center gap-2 text-sm text-muted">
        <span class="inline-flex items-center gap-1.5"><x-icon name="building" :size="16" />{{ $major->college->t('name') }}</span>
        @if ($major->t('field'))<span class="badge badge-iris">{{ $major->t('field') }}</span>@endif
    </div>

    @if ($major->is_discontinued)
        <p class="mt-6 rounded-card border-2 border-edge bg-surface px-4 py-3 text-sm font-medium">{{ __('Kuwait University no longer offers this major, so it is not listed, checked or recommended.') }}</p>
    @endif

    {{-- What the student can do with this major: one main action and a quiet one; saving sits at the top of the page --}}
    <div class="mt-6 flex flex-wrap items-center gap-2">
        @unless ($major->is_discontinued)<a href="{{ route('calculator', ['major' => $major->slug]) }}" class="btn btn-primary"><x-icon name="calculator" :size="18" />{{ __('Check my eligibility') }}</a>@endunless
        <a href="{{ route('majors.index', ['compare' => $major->id]) }}" class="btn btn-white"><x-icon name="columns" :size="16" />{{ __('Compare with another major') }}</a>
    </div>
    @if ($check)
        <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-card border-2 border-edge bg-surface px-4 py-3 text-sm">
            <span class="font-semibold">{{ __('Your status with saved information') }}</span>
            <x-status :status="$check['status']" />
            @if ($check['missing'])<span class="text-muted">{{ __('Missing: :list', ['list' => implode(__(', '), $check['missing'])]) }}</span>@endif
        </div>
    @endif

    {{-- One topic at a time --}}
    <div class="tabs mt-8" role="tablist" aria-label="{{ __('Sections') }}">
        @foreach ($tabs as $key => [$label, $icon])
            <button type="button" role="tab" id="t-{{ $key }}" aria-controls="p-{{ $key }}" :aria-selected="tab === '{{ $key }}'" aria-selected="{{ $key === 'overview' ? 'true' : 'false' }}" @click="go('{{ $key }}')" class="tab">{{ $label }}</button>
        @endforeach
    </div>

    <div id="p-overview" role="tabpanel" aria-labelledby="t-overview" x-show="tab === 'overview'" class="mt-6 space-y-4">
        <section class="card" aria-labelledby="s-overview">
            <h2 id="s-overview" class="text-lg font-semibold">{{ __('About this major') }}</h2>
            <p class="mt-3 leading-7 text-deep">{{ $major->t('overview') ?: $major->t('summary') ?: $na }}</p>
        </section>
            <section class="card" aria-labelledby="s-study">
                <h2 id="s-study" class="text-lg font-semibold">{{ __('What students study') }}</h2>
                @if ($major->courses->isEmpty())
                    <p class="mt-3 text-muted">{{ $na }}</p>
                @else
                    <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                        @foreach ($major->courses as $c)
                            <li class="flex items-center gap-3 rounded-control bg-canvas px-3 py-2.5 text-sm font-medium"><x-icon name="book" :size="16" class="text-iris" />{{ $c->t('name') }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card" aria-labelledby="s-skills">
                <h2 id="s-skills" class="text-lg font-semibold">{{ __('Skills students develop') }}</h2>
                @if ($major->skills->isEmpty())
                    <p class="mt-3 text-muted">{{ $na }}</p>
                @else
                    <div class="mt-4 flex flex-wrap gap-2">@foreach ($major->skills as $s)<span class="badge badge-neutral px-3 py-1.5 text-sm">{{ $s->t('name') }}</span>@endforeach</div>
                @endif
            </section>

    </div>

    <div id="p-admission" role="tabpanel" aria-labelledby="t-admission" x-cloak x-show="tab === 'admission'" class="mt-6 space-y-4">
            <section class="card" aria-labelledby="s-admission">
                <h2 id="s-admission" class="text-lg font-semibold">{{ __('Admission requirements') }}</h2>
                @if (! $rule)
                    <p class="mt-3 text-muted">{{ $na }}</p>
                @else
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Admission year') }}</dt><dd class="font-medium">{{ $rule->cycle }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Minimum to apply') }}</dt><dd class="text-end font-medium">@php($general = \App\Services\AdmissionEvaluator::generalMinimum())
                            @if ($rule->min_as){{ __(':min or higher from every applicant.', ['min' => $general[$rule->min_as].'%']) }}
                            @elseif ($rule->streams && count($rule->streams) === 1){{ __(':min or higher.', ['min' => $general[$rule->streams[0]].'%']) }}
                            @else{{ __('Science :s% · Arts :a%', ['s' => $general['science'], 'a' => $general['arts']]) }}@endif</dd></div>
                        @if ($rule->streams)<div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Academic stream') }}</dt><dd class="text-end font-medium">{{ \App\Services\AdmissionEvaluator::streamsLabel($rule->streams) }}</dd></div>@endif
                        <div><dt class="text-muted">{{ count($rule->weights) > 1 ? __('Equivalent average') : __('Admission by') }}</dt>
                            <dd class="mt-2 space-y-1.5">
                                @foreach ($rule->weights as $key => $w)
                                    <div class="flex items-center justify-between gap-3 rounded-control bg-canvas px-3 py-2"><span>{{ \App\Services\AdmissionEvaluator::componentLabel($key) }}</span><span class="font-semibold">{{ rtrim(rtrim(number_format($w * 100, 1), '0'), '.') }}%</span></div>
                                @endforeach
                            </dd></div>
                        @if ($rule->min_school !== null)<div class="flex justify-between gap-4"><dt class="text-muted">{{ __('College minimum') }}</dt><dd class="text-end font-medium">{{ __(':min or higher in the high-school certificate.', ['min' => rtrim(rtrim(number_format($rule->min_school, 2), '0'), '.').'%']) }}</dd></div>@endif
                        @foreach ($rule->min_tests ?? [] as $key => $min)<div class="flex justify-between gap-4"><dt class="text-muted">{{ \App\Services\AdmissionEvaluator::componentLabel($key) }}</dt><dd class="font-medium">≥ {{ $min }}%</dd></div>@endforeach
                        @if ($rule->placement_tests)<div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Placement only') }}</dt><dd class="text-end font-medium">{{ collect($rule->placement_tests)->map(fn ($k) => \App\Services\AdmissionEvaluator::componentLabel($k))->join(__(', ')) }}</dd></div>@endif
                        <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Source') }}</dt><dd class="text-end font-medium">@if ($rule->is_demo){{ __('Demonstration data') }}@elseif (str_starts_with((string) $rule->source, 'http'))<a class="link" href="{{ $rule->source }}" target="_blank" rel="noopener">{{ __('Kuwait University') }}</a>@else{{ $rule->source ?: $na }}@endif</dd></div>
                    </dl>
                    @if ($rule->is_demo)
                        <x-notice tone="warn" class="mt-4">{{ __('Demo rule. Not official KU criteria.') }}</x-notice>
                    @elseif ($rule->t('notes'))
                        <x-notice tone="plain" class="mt-4">{{ $rule->t('notes') }}</x-notice>
                    @endif

                @endif
            </section>
            <section class="card" aria-labelledby="s-transfer">
                <h2 id="s-transfer" class="text-lg font-semibold">{{ __('Transfer requirements') }}</h2>
                @if ($major->t('transfer'))
                    <p class="mt-3 text-sm leading-6 whitespace-pre-line text-deep">{{ $major->t('transfer') }}</p>
                    @if ($major->transfer_source)<p class="hint">{{ __('Source') }}: @if (str_starts_with($major->transfer_source, 'http'))<a class="link" href="{{ $major->transfer_source }}" target="_blank" rel="noopener">{{ __('Kuwait University') }}</a>@else{{ $major->transfer_source }}@endif</p>@endif
                @else
                    <p class="mt-3 text-muted">{{ $na }}</p>
                @endif
                @if (auth()->user()?->education_stage === 'ku')<span class="badge badge-neutral mt-3">{{ __('Transfer: Not checked') }}</span>@endif
            </section>
    </div>

    <div id="p-careers" role="tabpanel" aria-labelledby="t-careers" x-cloak x-show="tab === 'careers'" class="mt-6 space-y-4">
            <section class="card" aria-labelledby="s-careers">
                <h2 id="s-careers" class="text-lg font-semibold">{{ __('Related careers') }}</h2>
                @if ($major->careers->isEmpty())
                    <p class="mt-3 text-muted">{{ $na }}</p>
                @else
                    <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                        @foreach ($major->careers as $c)
                            <li><a href="{{ route('careers.show', $c) }}" class="card-link flex h-full items-center justify-between gap-3 rounded-card border-2 border-edge px-4 py-3">
                                <span><span class="block font-medium">{{ $c->t('title') }}</span><span class="text-sm text-muted">{{ $c->t('category') }}</span></span>
                                <x-icon name="arrow" :size="18" class="text-iris" /></a></li>
                        @endforeach
                    </ul>
                @endif
            </section>
    </div>
</div>
@endsection
