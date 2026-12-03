@extends('layouts.app')
@section('title', __('Recommendations'))

@section('content')
@php
$loc = app()->getLocale() === 'ar' ? 'ar' : 'en';
$tagged = (bool) collect($latest?->items)->first(fn ($item) => ! empty($item['evidence']));
$start = route('chat', ['answer' => $latest ? 'profiler_again' : 'profiler_start', 'label' => __('Find majors that match me')]);
@endphp
<div class="wrap max-w-[920px]">
    <x-page-head :title="__('Major recommendations')" :back="route('dashboard')" :backLabel="__('Dashboard')" />

    <x-notice tone="warn">{{ __('Preliminary suggestions. The interest tags and their course links are sample records, not Kuwait University data.') }}</x-notice>

    <a href="{{ $start }}" class="feature feature-row group mt-6 w-full">
        <span class="feature-icon"><x-icon name="compass" :size="24" /></span>
        <span class="min-w-0 grow">
            <span class="block text-base font-semibold">{{ $latest ? __('Answer the 30 questions again') : __('Answer 30 questions with Masari') }}</span>
            <span class="mt-0.5 block text-sm text-muted">{{ __('Masari asks, you answer, and it works out your interests.') }}</span>
        </span>
        <span class="feature-go" aria-hidden="true"><x-icon name="arrow" :size="16" /></span>
    </a>

    <p class="mt-3 text-sm text-muted"><a href="{{ route('chat', ['answer' => 'discover_start', 'label' => __('Describe my interests')]) }}" class="link font-semibold">{{ __('Or describe your interests in your own words') }}</a></p>

    @if ($latest)
        <div id="matches" class="mt-8 flex scroll-mt-24 flex-wrap items-center gap-2">
            <h2 class="h-section">{{ __('Your suggested majors') }}</h2>
            <span class="badge badge-warn">{{ __('Preliminary') }}</span>
        </div>
        <p class="mt-2 text-sm text-muted">{{ __('Suggested :date from your interests only. Grades and eligibility did not affect the order.', ['date' => $latest->recommended_at->translatedFormat('j M Y, H:i')]) }}</p>

        @if ($tagged)
            <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                <span class="text-muted">{{ __('What Masari understood') }}</span>
                @foreach ($latest->interests() as $i)
                    <span class="badge badge-iris">{{ $i["tag_$loc"] ?: $i['tag_en'] }} · {{ __(ucfirst($i['strength']).' interest') }}</span>
                @endforeach
            </div>
        @endif

        <ol class="mt-4 space-y-4">
            @foreach ($latest->items as $item)
                @php $m = $majors[$item['major_id']] ?? null; @endphp
                @continue(! $m)
                <li class="card">
                    <div class="flex flex-wrap items-start gap-4">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-iris font-semibold text-white" aria-label="{{ __('Rank :n', ['n' => $item['rank']]) }}">{{ $item['rank'] }}</span>
                        <div class="min-w-0 grow basis-60">
                            <h3 class="text-xl font-semibold"><a href="{{ route('majors.show', $m) }}" class="hover:text-iris">{{ $m->t('name') }}</a></h3>
                            <p class="text-sm text-muted">{{ $m->college->t('name') }}</p>
                        </div>
                        <a href="{{ route('majors.index', ['compare' => $m->id]) }}" class="btn btn-white btn-sm">{{ __('Compare') }}</a>
                        <x-save-button :major="$m" :saved="in_array($m->id, $savedIds)" :small="true" />
                    </div>

                    @if (! empty($item['evidence']))
                        <div class="mt-5">
                            <p class="text-sm font-semibold">{{ __('Why this major') }}</p>
                            <ul class="mt-2 space-y-2 text-sm">
                                @foreach ($item['evidence'] as $e)
                                    <li class="rounded-control bg-canvas px-3 py-2.5">
                                        <p class="text-deep">{{ __('You mentioned :tag.', ['tag' => $e["tag_$loc"]]) }}
                                            <span class="font-semibold">{{ $e["course_$loc"] }}</span>
                                            <span class="badge badge-neutral ms-1">{{ __(ucfirst($e['category'])) }}</span>
                                            <span class="badge badge-iris">{{ __(ucfirst($e['strength']).' interest') }}</span></p>
                                        <p class="mt-1 text-xs text-muted">{{ __('Source') }}: {{ $e['is_sample'] ? __('Sample record') : $e['source'] }}</p>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <p class="mt-4 text-sm text-muted">{{ __('This list was made with an earlier method and has no course evidence.') }}</p>
                    @endif

                    {{-- Suitability and admission are different questions: the status is shown, never used for the order. --}}
                    <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-line pt-4 text-sm">
                        @if ($stage === 'ku')
                            <span class="text-muted">{{ __('Internal transfer') }}</span><span class="badge badge-neutral">{{ __('Transfer: Not checked') }}</span>
                            <a href="{{ route('majors.show', $m) }}#admission" class="link font-semibold">{{ __('View transfer requirements') }}</a>
                        @elseif (\App\Services\AdmissionEvaluator::canSitAptitude($stage))
                            <span class="text-muted">{{ __('Admission, checked separately') }}</span><x-status :status="$evaluator->evaluate($in, $m)['status']" />
                            <a href="{{ route('calculator') }}" class="link font-semibold">{{ __('Check my eligibility') }}</a>
                        @else
                            <span class="text-muted">{{ __('Admission') }}</span><span class="badge badge-neutral">{{ __('Admission: Not checked') }}</span>
                            <a href="{{ route('majors.show', $m) }}#admission" class="link font-semibold">{{ __('Explore admission requirements') }}</a>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-xs leading-5 text-muted">
            <p>{{ __('Ranked by fixed rules, not by AI: a required course for a strong interest counts first, then a required course for a possible interest, then electives.') }}</p>
            <x-delete-button :action="route('recommendations.forget', $latest)" :name="__('these suggestions')" />
        </div>
    @else
        <x-empty icon="compass" :title="__('No suggestions yet')" class="mt-6">{{ __('Masari suggests up to five majors once it knows what you enjoy.') }}</x-empty>
    @endif

    @if ($history->isNotEmpty())
        <section class="mt-10" aria-labelledby="rec-history">
            <h2 id="rec-history" class="h-section">{{ __('Earlier suggestions') }}</h2>
            <ul class="mt-4 divide-y divide-line rounded-card border border-line bg-surface">
                @foreach ($history as $run)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                        <span class="min-w-0"><span class="block font-medium">{{ $run->recommended_at->translatedFormat('j M Y, H:i') }}</span>
                            <span class="text-muted">{{ collect($run->items)->map(fn ($i) => ($majors[$i['major_id']] ?? null)?->t('name'))->filter()->join(__(', ')) }}</span></span>
                        <x-delete-button :action="route('recommendations.forget', $run)" :name="$run->recommended_at->translatedFormat('j M Y')" />
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
