@extends('layouts.app')
@section('title', __('Eligibility result'))

@section('content')
@php
$E = \App\Services\AdmissionEvaluator::class;
$val = fn ($v) => $v !== null ? rtrim(rtrim(number_format($v, 2), '0'), '.').'%' : __('Not entered');
$rule = $r['rule'] ?? null;
$stateTone = ['ok' => 'badge-ok', 'fail' => 'badge-bad', 'unknown' => 'badge-warn'];
$used = collect([($in['stream'] ?? null) ? __(config('masari.streams.'.$in['stream'])) : null])
    ->merge(collect($E::fields())->map(fn ($label, $column) => $label.': '.$val($in[$column] ?? null)))->filter()->values();
$source = $rule?->source;
@endphp
<div class="wrap wrap-read pb-16">
    <x-page-head :title="$major->t('name')" :lead="$major->college->t('name')" :back="route('calculator', ['major' => $major->slug] + ($kind === 'saved' ? [] : ['edit' => 1]))" :backLabel="__('Calculator')" />

    @if ($outdated)<x-notice tone="warn" class="mb-4">{{ __('This result is out of date: a rule or your scores changed after it was saved. Check again to refresh it.') }}</x-notice>@endif

    <section class="card sm:p-8">
        <div class="flex flex-wrap items-center gap-2">
            {{-- What kind of result this is, so a hypothetical or unsaved one is never mistaken for an actual one. --}}
            @if ($kind === 'expected')<span class="badge badge-warn">{{ __('Expected grades') }}</span>
            @elseif ($kind === 'unsaved')<span class="badge badge-neutral">{{ __('Not saved') }}</span>
            @else<span class="badge badge-iris">{{ __('Saved result') }}</span>@endif
            @if (($in['stage'] ?? null) !== 'graduate')<span class="badge badge-warn">{{ __('Not final') }}</span>@endif
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <x-status :status="$r['status']" class="px-3 py-1.5 text-sm" />
            @if (($r['equivalent'] ?? null) !== null)<p class="text-sm text-muted">{{ __('Equivalent average') }} <span class="text-xl font-semibold text-ink">{{ number_format($r['equivalent'], 2) }}%</span></p>@endif
        </div>
        <p class="mt-3 text-sm leading-6 text-deep">{{ $r['note'] ?? $E::statusHelp($r['status']) }}</p>
        @if ($kind === 'expected')<p class="mt-2 text-sm text-muted">{{ __('This uses the grades you expect, so it shows where they would take you. It is not a result.') }}</p>
        @elseif (($in['stage'] ?? null) === 'grade12')<p class="mt-2 text-sm text-muted">{{ __('You are still in Grade 12, so this uses the scores you have today. It is not a final result.') }}</p>@endif

        @if ($r['checks'])
            <h2 class="mt-6 font-semibold">{{ __('Conditions checked') }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach ($r['checks'] as $c)
                    <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-3 text-sm">
                        <span class="min-w-0 grow basis-60"><span class="block font-medium">{{ $c['label'] }}</span><span class="text-muted">{{ $c['detail'] }}</span></span>
                        <span class="badge {{ $stateTone[$c['state']] ?? 'badge-warn' }}">{{ $E::conditionLabel($c['state']) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($r['missing'])
            <p class="mt-4 rounded-control bg-warn-bg px-3 py-2 text-sm text-warn"><span class="font-semibold">{{ __('Missing information:') }}</span> {{ implode(__(', '), $r['missing']) }}</p>
        @endif

        <dl class="mt-6 space-y-2 border-t border-line pt-5 text-sm">
            <div class="flex flex-wrap justify-between gap-x-4"><dt class="text-muted">{{ __('Based on') }}</dt><dd class="text-end">{{ $used->join(' · ') }}</dd></div>
            @if ($r['formula'] ?? null)<div class="flex flex-wrap justify-between gap-x-4"><dt class="text-muted">{{ __('Equivalent average') }}</dt><dd class="text-end">{{ $r['formula'] }}</dd></div>@endif
            @if ($year)<div class="flex flex-wrap justify-between gap-x-4"><dt class="text-muted">{{ __('Admission year') }}</dt><dd>{{ $year }}</dd></div>@endif
            @if ($ruleVersion)<div class="flex flex-wrap justify-between gap-x-4"><dt class="text-muted">{{ __('Rule version') }}</dt><dd>{{ $ruleVersion }}</dd></div>@endif
            @if ($rule)<div class="flex flex-wrap justify-between gap-x-4"><dt class="text-muted">{{ __('Source') }}</dt><dd class="text-end">@if ($rule->is_demo){{ __('Demonstration data') }}@elseif (str_starts_with((string) $source, 'http'))<a class="link" href="{{ $source }}" target="_blank" rel="noopener">{{ __('Kuwait University') }}</a>@else{{ $source ?: __('Not yet available') }}@endif</dd></div>@endif
            @if ($savedAt)<div class="flex flex-wrap justify-between gap-x-4"><dt class="text-muted">{{ __('Saved') }}</dt><dd>{{ $savedAt->translatedFormat('j M Y, H:i') }}</dd></div>@endif
        </dl>

        <p class="mt-5 rounded-control bg-canvas px-3 py-2.5 text-sm font-medium text-deep">{{ __('Meeting the published conditions is not a guarantee of admission.') }}</p>
    </section>

    {{-- Saving is the student's choice. It keeps the result and these scores as their actual ones. --}}
    @if ($kind === 'unsaved' && $canSave)
        <form method="POST" action="{{ route('calculator.run') }}" class="mt-5 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-card border border-line bg-surface px-4 py-3 sm:px-5">
            @csrf
            <input type="hidden" name="save" value="1">
            <input type="hidden" name="major_id" value="{{ $major->id }}">
            @foreach ($in as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <p class="min-w-0 grow basis-60 text-sm text-deep">{{ __('Are these your actual scores? Saving keeps this result and the scores in your profile.') }}</p>
            <button class="btn btn-primary btn-sm"><x-icon name="bookmark" :size="16" />{{ __('Save this result') }}</button>
        </form>
    @elseif ($kind === 'unsaved' && ! auth()->check())
        <p class="mt-5 rounded-card border border-line bg-surface px-4 py-3 text-sm text-deep sm:px-5">{{ __('This result is not saved.') }} <a href="{{ route('login') }}" class="link font-semibold">{{ __('Log in to save results') }}</a></p>
    @endif

    {{-- What to do next. Chat actions are for signed-in students, and only a saved result is discussed. --}}
    <div class="mt-5 flex flex-wrap gap-2">
        <a href="{{ route('calculator', ['major' => $major->slug] + ($kind === 'saved' ? [] : ['edit' => 1])) }}" class="btn {{ $kind === 'unsaved' && $canSave ? 'btn-white' : 'btn-primary' }}">{{ __('Edit inputs') }}</a>
        <a href="{{ route('calculator') }}" class="btn btn-white">{{ __('Check another major') }}</a>
        @auth
            @if ($kind === 'saved')
                <a href="{{ route('chat', ['q' => __('Explain my eligibility for :major', ['major' => $major->t('name')])]) }}" class="btn btn-white">{{ __('Discuss with Masari') }}</a>
                <a href="{{ route('calculator.results') }}" class="btn btn-white">{{ __('My eligibility results') }}</a>
            @endif
            @if (session('chat_id'))<a href="{{ route('chat') }}" class="btn btn-quiet">{{ __('Back to chat') }}</a>@endif
        @endauth
        <a href="{{ route('majors.show', $major) }}" class="btn btn-quiet">{{ __('View details') }}</a>
    </div>
</div>
@endsection
