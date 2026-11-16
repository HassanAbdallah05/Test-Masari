@extends('layouts.app')
@section('title', __('Recommendations'))

@section('content')
@php
$dim = fn ($d) => __(config("masari.riasec.$d.0"));
$interestOnly = ! \App\Services\AdmissionEvaluator::canSitAptitude($in['stage'] ?? null);
$loc = app()->getLocale() === 'ar' ? 'ar' : 'en';
$done = session('done');
@endphp
<div class="wrap max-w-[920px]">
    <x-page-head :title="__('Major recommendations')" :back="route('dashboard')" :backLabel="__('Dashboard')" />

    @if ($done && $latest)
        <x-done class="mb-6" journey="matches" :title="$done === 'discovery' ? __('Quick Discovery complete') : __('Questionnaire complete')">
            {{ $done === 'discovery' ? __('Your answers are saved. Your preliminary suggestions are below.') : __('All 30 answers are saved and your majors are ranked below.') }}
            <x-slot:actions>
                <a href="#matches" class="btn btn-primary btn-sm">{{ __('See my majors') }}<x-icon name="arrow" :size="16" class="rotate-90" /></a>
                @if ($done === 'discovery')<a href="{{ route('questionnaire') }}" class="btn btn-white btn-sm">{{ __('Take the full questionnaire') }}</a>
                @else<a href="{{ route('questionnaire') }}" class="btn btn-white btn-sm">{{ __('See my six interest scores') }}</a>@endif
            </x-slot:actions>
        </x-done>
    @endif

    <x-notice tone="warn">{{ __('Demo ranking. AI not connected yet.') }}</x-notice>

    <div class="mt-4 flex flex-wrap gap-2">
        <span class="badge badge-ok">{{ __('Interest suitability: Available') }}</span>
        <span class="badge badge-neutral">{{ ($in['stage'] ?? null) === 'ku' ? __('Transfer: Not checked') : ($interestOnly ? __('Admission: Not checked') : __('Eligibility: Checked separately')) }}</span>
    </div>

    @error('generate')<p class="mt-4 rounded-card bg-bad-bg px-4 py-3 text-sm font-medium text-bad" role="alert">{{ $message }}</p>@enderror

    {{-- Two ways to get suggestions. Each card is one press. --}}
    <div class="mt-6 grid gap-3 sm:grid-cols-2 sm:gap-4">
        <a href="{{ route('discovery') }}" class="feature feature-row feature-green group">
            <span class="feature-icon"><x-icon name="sparkle" :size="24" /></span>
            <span class="min-w-0 grow">
                <span class="flex flex-wrap items-center gap-2"><span class="text-base font-semibold">{{ __('Quick Discovery') }}</span><span class="badge badge-warn">{{ __('Preliminary') }}</span></span>
                <span class="mt-0.5 block text-sm text-muted">{{ __('A few short questions. No grades needed.') }}</span>
            </span>
            <span class="feature-go" aria-hidden="true"><x-icon name="arrow" :size="16" /></span>
        </a>

        @php $ready = $assessment && ! $blockers; @endphp
        @if ($ready)<form method="POST" action="{{ route('recommendations.generate') }}" x-data="{ busy: false }" @submit="busy = true" class="contents">@csrf @endif
        <{{ $ready ? 'button' : 'a' }} @if ($ready) :disabled="busy" @else href="{{ route('questionnaire', $assessment ? ['retake' => 1] : []) }}" @endif class="feature feature-row feature-orange group w-full">
            <span class="feature-icon"><x-icon name="grid" :size="24" /></span>
            <span class="min-w-0 grow">
                <span class="block text-base font-semibold">{{ $ready ? __('Rank from my questionnaire') : __('Full interest assessment') }}</span>
                <span class="mt-0.5 block text-sm text-muted">{{ $assessment && $blockers ? implode(' ', $blockers) : ($ready ? __('Uses your saved answers.') : __('30 questions, 5 minutes')) }}</span>
            </span>
            <span class="feature-go" aria-hidden="true"><x-icon name="arrow" :size="16" /></span>
        </{{ $ready ? 'button' : 'a' }}>
        @if ($ready)</form>@endif
    </div>

    @if ($latest)
        @php $quick = $latest->basis === 'quick'; @endphp
        <div id="matches" class="mt-8 flex scroll-mt-24 flex-wrap items-center gap-2">
            <h2 class="h-section">{{ $quick ? __('Quick Discovery suggestions') : __('Full RIASEC recommendations') }}</h2>
            @if ($quick)<span class="badge badge-warn">{{ __('Preliminary') }}</span>@endif
        </div>
        @unless ($quick)
            <p class="mt-2 text-sm text-muted">
                @if ($eligibleOnly){{ __('Chosen from the majors whose checked requirements you meet.') }} <a href="{{ route('calculator.results') }}" class="link font-semibold">{{ __('See every eligible major') }}</a>
                @elseif (! $interestOnly && ! $hasCheck){{ __('Chosen from every major. Run the eligibility check to narrow the list to majors you qualify for.') }} <a href="{{ route('calculator') }}" class="link font-semibold">{{ __('Check my eligibility') }}</a>
                @else{{ __('Chosen from every major with an approved interest profile.') }}@endif
            </p>
        @endunless
        <ol class="mt-4 space-y-4">
            @foreach ($latest->items as $item)
                @php $m = $majors[$item['major_id']] ?? null; @endphp
                @continue(! $m)
                @php $check = $evaluator->evaluate($in, $m); @endphp
                <li class="card card-link">
                    <div class="flex flex-wrap items-start gap-4">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-iris text-lg font-bold text-white" aria-label="{{ __('Rank :n', ['n' => $item['rank']]) }}">{{ $item['rank'] }}</span>
                        <div class="min-w-0 grow basis-60">
                            <h2 class="text-xl font-semibold"><a href="{{ route('majors.show', $m) }}" class="hover:text-iris">{{ $m->t('name') }}</a></h2>
                            <p class="text-sm text-muted">{{ $m->college->t('name') }}</p>
                        </div>
                        <button type="button" x-data class="btn btn-white btn-sm" @click="$store.compare.toggle({{ $m->id }})" :aria-pressed="$store.compare.has({{ $m->id }})" :disabled="!$store.compare.has({{ $m->id }}) && $store.compare.full()">
                            <x-icon name="columns" :size="16" /><span x-text="$store.compare.has({{ $m->id }}) ? @js(__('Added to compare')) : @js(__('Compare major'))">{{ __('Compare major') }}</span></button>
                        <x-save-button :major="$m" :saved="in_array($m->id, $savedIds)" :small="true" />
                    </div>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div class="rounded-card bg-canvas p-4">
                            <p class="text-sm font-semibold">{{ __('Interest alignment') }}</p>
                            <p class="mt-1.5 text-sm leading-5 text-deep">
                                @if ($quick)
                                    @php
                                    $why = array_filter([
                                        ($item['reasons']['interests'] ?? []) ? __('Your interests: :list', ['list' => collect($item['reasons']['interests'])->map(fn ($v) => __($v))->join(__(', '))]) : null,
                                        ($item['reasons']['subjects'] ?? []) ? __('Your subjects: :list', ['list' => collect($item['reasons']['subjects'])->map(fn ($v) => __($v))->join(__(', '))]) : null,
                                        ($item['reasons']['activities'] ?? []) ? __('Activities you chose fit this major.') : null,
                                        ($item['reasons']['field'] ?? false) ? __('The field you preferred.') : null,
                                        ($item['reasons']['career'] ?? null) && ($named = $m->careers->firstWhere('id', $item['reasons']['career'])) ? __('Leads to a career you mentioned: :career.', ['career' => $named->t('title')]) : null,
                                    ]);
                                    @endphp
                                    {{ implode(' ', $why) }}
                                @elseif (count($item['shared']))
                                    {{ __('Shared with your top interests.') }}
                                @else
                                    {{ __('Closest overall interest pattern among the remaining majors.') }}
                                @endif
                            </p>
                            <div class="mt-3 flex flex-wrap gap-1.5">@foreach ($item['shared'] as $d)<span class="badge badge-iris">{{ $dim($d) }}</span>@endforeach</div>
                        </div>
                        <div class="rounded-card bg-canvas p-4">
                            <p class="text-sm font-semibold">{{ ($in['stage'] ?? null) === 'ku' ? __('Transfer') : __('Academic eligibility') }}</p>
                            <div class="mt-2"><x-status :status="$check['status']" /></div>
                            <p class="mt-2 text-sm leading-5 text-deep">
                                @if ($check['status'] === 'not_checked'){{ ($in['stage'] ?? null) === 'ku' ? __('Transfer rules are not in Masari yet.') : __('Admission is checked from Grade 12') }}
                                @elseif ($check['equivalent'] !== null){{ __('Equivalent :value', ['value' => number_format($check['equivalent'], 2).'%']) }}@endif

                            </p>
                        </div>
                    </div>

                    {{-- Why this major: something the student enjoys, next to what they would study --}}
                    @php $liked = collect($item['activities'] ?? [])->map(fn ($id) => $questions[$id][$loc] ?? null)->filter(); @endphp
                    <div x-data="{ why: false }" class="mt-4">
                        <button type="button" @click="why = !why" :aria-expanded="why" class="link inline-flex items-center gap-1.5 text-sm font-semibold"><x-icon name="help" :size="16" />{{ __('Why this major?') }}</button>
                        <div x-cloak x-show="why" x-collapse.duration.200ms>
                            <div class="mt-3 grid gap-4 rounded-card border border-line p-4 text-sm sm:grid-cols-2">
                                <div>
                                    <p class="font-semibold">{{ __('What you enjoy') }}</p>
                                    <ul class="mt-2 space-y-1.5 text-deep">
                                        @foreach ($liked as $text)<li class="cmp-item"><span class="cmp-dot"></span>{{ $text }}</li>@endforeach
                                        @foreach ($item['reasons']['interests'] ?? [] as $v)<li class="cmp-item"><span class="cmp-dot"></span>{{ __($v) }}</li>@endforeach
                                        @foreach ($item['reasons']['subjects'] ?? [] as $v)<li class="cmp-item"><span class="cmp-dot"></span>{{ __($v) }}</li>@endforeach
                                        @foreach ($item['shared'] as $d)<li class="cmp-item"><span class="cmp-dot"></span>{{ __(config("masari.riasec.$d.1")) }}</li>@endforeach
                                        @if ($liked->isEmpty() && empty($item['shared']) && empty($item['reasons']['interests'] ?? []) && empty($item['reasons']['subjects'] ?? []))<li class="text-muted">{{ __('Your overall pattern of answers, rather than one activity.') }}</li>@endif
                                    </ul>
                                </div>
                                <div>
                                    <p class="font-semibold">{{ __('What you would study') }}</p>
                                    <ul class="mt-2 space-y-1.5 text-deep">
                                        @forelse ($m->courses->take(4) as $c)<li class="cmp-item"><span class="cmp-dot"></span>{{ $c->t('name') }}</li>@empty<li class="text-muted">{{ __('Not yet available') }}</li>@endforelse
                                    </ul>
                                </div>
                                @if (! $quick && $m->mapping?->t('evidence'))<p class="text-muted sm:col-span-2">{{ $m->mapping->t('evidence') }}</p>@endif
                            </div>
                        </div>
                    </div>

                    @if ($m->careers->isNotEmpty())
                        <div class="mt-4 flex flex-wrap items-center gap-2 text-sm"><span class="text-muted">{{ __('Related careers') }}</span>
                            @foreach ($m->careers as $c)<a href="{{ route('careers.show', $c) }}" class="badge badge-neutral transition-colors hover:bg-lilac hover:text-iris">{{ $c->t('title') }}</a>@endforeach</div>
                    @endif
                    <a href="{{ route('majors.show', $m) }}" class="link mt-4 inline-flex items-center gap-1 text-sm font-semibold">{{ __('View details') }}<x-icon name="arrow" :size="16" /></a>
                </li>
            @endforeach
        </ol>

        <section class="mt-6 rounded-card border border-line bg-surface p-4 text-xs leading-5 text-muted">
            <p><span class="font-semibold text-deep">{{ __('How this list was produced') }}</span> · {{ __('Generated :date', ['date' => $latest->created_at->translatedFormat('j M Y, H:i')]) }} · {{ __('Ranker') }}: {{ $latest->ranker }} · {{ __('Questionnaire') }}: {{ $latest->assessment_version ?? '—' }} · {{ __('Rules') }}: {{ $latest->rule_cycle ?? __('Not used') }}</p>
            <p class="mt-1">{{ $quick ? __('Preliminary. Based on a few answers, not on an assessment. The choice is yours.') : __('Ordered by how closely your six interest scores follow each major\'s approved profile (Pearson correlation). It is not a percentage, a prediction or an eligibility result.') }} @unless ($quick){{ __('The same answers and scores give the same ranking.') }}@endunless</p>
        </section>
    @endif
</div>
@endsection
