@extends('layouts.app')
@section('title', __('Eligibility result'))

@section('content')
@php
$E = \App\Services\AdmissionEvaluator::class;
$rule = $r['rule'] ?? null;
$stateTone = ['ok' => 'badge-ok', 'fail' => 'badge-bad', 'unknown' => 'badge-warn'];
$source = $rule?->source;
@endphp
<div class="wrap wrap-read pb-16">
    <x-page-head :title="$major->t('name')" :lead="$major->college->t('name')" :back="route('calculator', ['major' => $major->slug] + ($kind === 'saved' ? [] : ['edit' => 1]))" :backLabel="__('Calculator')" />

    @if ($outdated)<x-notice tone="warn" class="mb-4">{{ __('This result is out of date: a rule or your scores changed after it was saved. Check again to refresh it.') }}</x-notice>@endif

    <section class="card sm:p-8">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <x-status :status="$r['status']" class="px-3 py-1.5 text-sm" />
                {{-- A hypothetical or not-yet-final result is never mistaken for an actual one. --}}
                @if ($kind === 'expected')<span class="badge badge-warn">{{ __('Expected grades') }}</span>@endif
                @if (($in['stage'] ?? null) !== 'graduate')<span class="badge badge-warn">{{ __('Not final') }}</span>@endif
            </div>
            @if (($r['equivalent'] ?? null) !== null)<p class="text-sm text-muted">{{ __('Equivalent average') }} <span class="text-xl font-semibold text-ink">{{ number_format($r['equivalent'], 2) }}%</span></p>@endif
        </div>

        {{-- Only a specific note is shown; the general meaning of the status is already in its badge. --}}
        @if ($r['note'] ?? null)<p class="mt-3 text-sm leading-6 text-deep">{{ $r['note'] }}</p>@endif
        @if ($r['checks'])
            <ul class="mt-5 divide-y divide-line">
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

        <p class="mt-6 border-t border-line pt-4 text-xs leading-5 text-muted">
            {{ __('Meeting the published conditions is not a guarantee of admission.') }}
            @if ($rule && ! $rule->is_demo && str_starts_with((string) $source, 'http'))<a class="link" href="{{ $source }}" target="_blank" rel="noopener">{{ __('Source') }}</a>@endif
        </p>
    </section>

    {{-- What to do next. Saving is the student's choice; chat actions are for signed-in students, and only a saved result is discussed. --}}
    <div class="mt-5 flex flex-wrap gap-2">
        @if ($kind === 'unsaved' && $canSave)
            <form method="POST" action="{{ route('calculator.run') }}">
                @csrf
                <input type="hidden" name="save" value="1">
                <input type="hidden" name="major_id" value="{{ $major->id }}">
                @foreach ($in as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                <button class="btn btn-primary"><x-icon name="bookmark" :size="16" />{{ __('Save this result') }}</button>
            </form>
        @elseif ($kind === 'unsaved' && ! auth()->check())
            <a href="{{ route('login') }}" class="btn btn-primary">{{ __('Log in to save results') }}</a>
        @endif
        <a href="{{ route('calculator', ['major' => $major->slug] + ($kind === 'saved' ? [] : ['edit' => 1])) }}" class="btn {{ $kind === 'saved' ? 'btn-primary' : 'btn-white' }}">{{ __('Edit inputs') }}</a>
        <a href="{{ route('calculator') }}" class="btn btn-white">{{ __('Check another major') }}</a>
        @auth
            @if ($kind === 'saved')
                <a href="{{ route('chat', ['q' => __('Explain my eligibility for :major', ['major' => $major->t('name')])]) }}" class="btn btn-white">{{ __('Discuss with Masari') }}</a>
                <a href="{{ route('calculator.results') }}" class="btn btn-white">{{ __('My eligibility results') }}</a>
            @endif
            @if (session('chat_id'))<a href="{{ route('chat') }}" class="btn btn-quiet">{{ __('Back to chat') }}</a>@endif
        @endauth
    </div>
</div>
@endsection
