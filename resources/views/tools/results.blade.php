@extends('layouts.app')
@section('title', __('Eligibility results'))

@section('content')
@php
$val = fn ($v) => $v !== null ? rtrim(rtrim(number_format($v, 2), '0'), '.').'%' : __('Not entered');
$order = ['meets', 'insufficient', 'not_met', 'not_checked'];
$count = fn ($s) => ($results[$s] ?? collect())->count();
$stillNeeded = ($results['insufficient'] ?? collect())->flatMap(fn ($r) => $r['missing'])->unique()->values();
$E = \App\Services\AdmissionEvaluator::class;
$preliminary = in_array($in['stage'] ?? null, ['grade10', 'grade11']);
$stateIcon = ['ok' => ['check', 'bg-ok-bg text-ok'], 'fail' => ['x', 'bg-bad-bg text-bad'], 'unknown' => ['help', 'bg-warn-bg text-warn']];
@endphp
<div class="wrap" x-data="{ show: 'all' }">
    <x-page-head :title="__('Eligibility results')" :lead="__('Calculated :date', ['date' => $result->created_at->translatedFormat('j M Y, H:i')])" :back="route('calculator')" :backLabel="__('Calculator')">
        <x-slot:actions><a href="{{ route('calculator') }}" class="btn btn-white">{{ __('Change my information') }}</a></x-slot:actions>
    </x-page-head>

    @if (session('done') === 'check')
        <x-done class="mb-6" :title="__('Eligibility check complete')">
            {{ trans_choice('{0} No major meets the checked requirements yet.|{1} You meet the checked requirements of :count major.|[2,*] You meet the checked requirements of :count majors.', $count('meets'), ['count' => $count('meets')]) }}
            @if ($count('insufficient')){{ trans_choice('{1} :count check is waiting for information.|[2,*] :count checks are waiting for information.', $count('insufficient'), ['count' => $count('insufficient')]) }}@endif
            @if (session('recommendations_updated')){{ __('Your recommendations were updated to match.') }}@endif
            <x-slot:actions>
                <a href="{{ route($hasAssessment ? 'recommendations' : 'questionnaire') }}" class="btn btn-primary btn-sm"><x-icon name="sparkle" :size="16" />{{ $hasAssessment ? __('See my recommendations') : __('Find majors that match me') }}</a>
            </x-slot:actions>
        </x-done>
    @endif

    {{-- The answer first: three counts that also filter the list --}}
    @php
    $used = collect([
        __(config('masari.stages.'.($in['stage'] ?? ''), '—')),
        ($in['stream'] ?? null) ? __(config('masari.streams.'.$in['stream'])) : null,
    ])->merge(collect($E::fields())->map(fn ($label, $column) => ($in[$column] ?? null) !== null ? $label.' '.$val($in[$column]) : null))->filter()->values();
    $tiles = [['meets', 'text-ok'], ['insufficient', 'text-warn'], ['not_met', 'text-bad']];
    @endphp
    <div id="results" class="grid scroll-mt-24 gap-3 sm:grid-cols-3" role="group" aria-label="{{ __('Filter results') }}">
        @foreach ($tiles as [$s, $tone])
            <button type="button" @click="show = show === '{{ $s }}' ? 'all' : '{{ $s }}'" :aria-pressed="show === '{{ $s }}'"
                class="card card-link flex items-center gap-4 text-start" :class="show === '{{ $s }}' && 'border-iris shadow-[inset_0_0_0_1px_var(--color-iris)]'">
                <span class="text-4xl leading-none font-bold {{ $tone }}">{{ $count($s) }}</span>
                <span class="text-sm leading-5 font-medium text-deep">{{ $E::statusLabel($s) }}</span>
            </button>
        @endforeach
    </div>

    <p class="mt-4 text-sm text-muted"><span class="font-semibold text-deep">{{ __('Based on') }}:</span> {{ $used->join(' · ') }}</p>

    {{-- What is still owed before the remaining checks can finish --}}
    @if ($stillNeeded->isNotEmpty())
        <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-card bg-warn-bg px-4 py-3 text-sm text-warn">
            <span class="min-w-0 grow basis-64"><span class="font-semibold">{{ __('Still needed') }}:</span> {{ $stillNeeded->join(__(', ')) }}</span>
            <a href="{{ route('calculator') }}" class="font-semibold underline">{{ __('Add what I have') }}</a>
        </p>
    @endif

    {{-- No completed check found an eligible major --}}
    @if ($count('meets') === 0 && $count('not_met') > 0)
        <p class="mt-3 rounded-card border border-line bg-surface px-4 py-3 text-sm leading-6 text-deep">{{ __('None of the completed checks found a major you meet the requirements for.') }} {{ __('Open a major to see the exact requirement that was not met.') }}</p>
    @endif

    <div class="mt-6 flex items-center justify-between gap-3">
        <h2 class="text-lg font-semibold" x-text="show === 'all' ? @js(__('All majors')) : ({ meets: @js($E::statusLabel('meets')), insufficient: @js($E::statusLabel('insufficient')), not_met: @js($E::statusLabel('not_met')) })[show]">{{ __('All majors') }}</h2>
        <button type="button" class="link text-sm font-semibold" x-cloak x-show="show !== 'all'" @click="show = 'all'">{{ __('Show all') }}</button>
    </div>

    <div class="mt-3 space-y-3">
        @foreach ($order as $s)
            @foreach ($results[$s] ?? [] as $r)
                @php $m = $r['major']; @endphp
                <article x-show="show === 'all' || show === '{{ $s }}'" x-data="{ open: false }" class="card p-0 sm:p-0">
                    <button type="button" @click="open = !open" :aria-expanded="open" class="flex w-full flex-wrap items-center gap-x-4 gap-y-2 p-4 text-start sm:p-5">
                        <span class="min-w-0 grow basis-52"><span class="block font-semibold">{{ $m->t('name') }}</span><span class="block text-sm text-muted">{{ $m->college->t('name') }}</span></span>
                        @if ($r['equivalent'] !== null)<span class="text-sm text-muted">{{ __('Equivalent') }} <span class="font-semibold text-ink">{{ number_format($r['equivalent'], 2) }}%</span></span>@endif
                        <x-status :status="$r['status']" />
                        <x-icon name="arrow" :size="18" class="text-muted transition-transform" ::class="open ? '-rotate-90' : 'rotate-90'" />
                    </button>
                    <div x-cloak x-show="open" x-collapse.duration.200ms class="border-t border-line px-4 py-4 sm:px-5">
                        <p class="mb-4 text-sm text-deep">{{ $r['note'] ?? $E::statusHelp($r['status']) }}</p>
                        @if ($r['rule'])
                            <ul class="space-y-3">
                                @foreach ($r['checks'] as $c)
                                    <li class="flex gap-3 text-sm"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full {{ $stateIcon[$c['state']][1] }}"><x-icon :name="$stateIcon[$c['state']][0]" :size="14" /></span>
                                        <span><span class="block font-medium">{{ $c['label'] }} <span class="sr-only">— {{ ['ok' => __('met'), 'fail' => __('not met'), 'unknown' => __('cannot be checked')][$c['state']] }}</span></span><span class="text-muted">{{ $c['detail'] }}</span></span></li>
                                @endforeach
                            </ul>
                            @if ($r['missing'])
                                <p class="mt-4 rounded-control bg-warn-bg px-3 py-2 text-sm text-warn"><span class="font-semibold">{{ __('Missing information:') }}</span> {{ implode(__(', '), $r['missing']) }}</p>
                            @endif
                            <p class="hint mt-3">{{ $r['formula'] }} · {{ __('Rule for admission year :cycle', ['cycle' => $r['rule']->cycle]) }}@if ($r['rule']->t('notes')) · {{ $r['rule']->t('notes') }}@endif</p>
                        @endif
                        <div class="mt-4 flex flex-wrap gap-2">
                            <a href="{{ route('majors.show', $m) }}" class="btn btn-white btn-sm">{{ __('View details') }}</a>
                            <button type="button" class="btn btn-white btn-sm" @click="$store.compare.toggle({{ $m->id }})" :aria-pressed="$store.compare.has({{ $m->id }})" :disabled="!$store.compare.has({{ $m->id }}) && $store.compare.full()">
                                <x-icon name="columns" :size="16" /><span x-text="$store.compare.has({{ $m->id }}) ? @js(__('Added to compare')) : @js(__('Compare major'))">{{ __('Compare major') }}</span></button>
                            <x-save-button :major="$m" :saved="in_array($m->id, $savedIds)" :small="true" />
                            @if ($s === 'not_met')<a href="{{ route('majors.index') }}" class="btn btn-quiet btn-sm">{{ __('Explore other majors') }}</a>@endif
                        </div>
                    </div>
                </article>
            @endforeach
        @endforeach
    </div>

    <p class="mt-6 text-sm text-muted">{{ __('Weights from Kuwait University, :cycle. Seats are competitive, so this is not an admission decision.', ['cycle' => config('masari.admission.cycle')]) }} <a href="{{ route('about') }}#sources" class="link font-medium">{{ __('Sources') }}</a></p>

    {{-- Ways to continue --}}
    <div class="mt-5 flex flex-wrap gap-2">
        <a href="{{ route($hasAssessment ? 'recommendations' : 'questionnaire') }}" class="btn btn-primary"><x-icon name="sparkle" :size="18" />{{ $hasAssessment ? __('See my recommendations') : __('Find majors that match me') }}</a>
        <a href="{{ route('majors.index') }}" class="btn btn-white">{{ __('Explore other majors') }}</a>
    </div>
</div>
@endsection
