@extends('layouts.app')
@section('title', __('Recommendations'))

@section('content')
@php $loc = app()->getLocale() === 'ar' ? 'ar' : 'en'; @endphp
<div class="wrap wrap-read pb-16">
    <x-page-head :title="__('Recommendations')" :back="route('dashboard')" :backLabel="__('Dashboard')">
        @if ($runs)
            <x-slot:actions><a href="{{ route('recommendations.history') }}" class="btn btn-white">{{ __('Recommendation history') }}</a></x-slot:actions>
        @endif
    </x-page-head>

    {{-- New recommendations: reuse what is saved, change it first, or tell Masari in the chat. --}}
    @if ($isLatest)
        <x-recommend-start :has-saved="$hasSaved" :again="(bool) $run" />
    @endif

    @if ($run)
        <div id="matches" class="mt-8 flex scroll-mt-24 flex-wrap items-center gap-2">
            <h2 class="h-section">{{ __('Your recommended majors') }}</h2>
            <span class="badge badge-warn">{{ __('Preliminary') }}</span>
        </div>
        <p class="mt-2 text-sm text-muted">{{ __('Recommended :date from your interests only. Grades and eligibility did not affect the order.', ['date' => $run->recommended_at->translatedFormat('j M Y, H:i')]) }}
            @unless ($isLatest)<a href="{{ route('recommendations') }}" class="link font-semibold">{{ __('Open the latest') }}</a>@endunless</p>

        @if ($run->interests())
            <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                <span class="text-muted">{{ __('What Masari understood') }}</span>
                @foreach ($run->interests() as $i)
                    <span class="badge badge-iris">{{ $i["tag_$loc"] ?: $i['tag_en'] }} · {{ __(ucfirst($i['strength']).' interest') }}</span>
                @endforeach
            </div>
        @endif

        {{-- Compact cards: rank, major, why, and admission shown apart. The major page has the full details. --}}
        <ol class="mt-4 space-y-3">
            @foreach ($run->items as $item)
                @php $m = $majors[$item['major_id']] ?? null; @endphp
                @continue(! $m)
                <li class="card">
                    <div class="flex items-start gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-iris text-sm font-semibold text-white" aria-label="{{ __('Rank :n', ['n' => $item['rank']]) }}">{{ $item['rank'] }}</span>
                        <div class="min-w-0 grow">
                            <h3 class="text-lg leading-6 font-semibold"><a href="{{ route('majors.show', $m) }}" class="hover:text-iris">{{ $m->t('name') }}</a></h3>
                            <p class="text-sm text-muted">{{ $m->college->t('name') }}</p>
                        </div>
                        <a href="{{ route('majors.show', $m) }}" class="btn btn-white btn-sm shrink-0">{{ __('View details') }}</a>
                    </div>

                    @if (! empty($item['evidence']))
                        <ul class="mt-4 space-y-2 text-sm">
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
                            <a href="{{ route('calculator', ['major' => $m->slug]) }}" class="link font-semibold">{{ __('Check my eligibility') }}</a>
                        @else
                            <span class="text-muted">{{ __('Admission') }}</span><span class="badge badge-neutral">{{ __('Admission: Not checked') }}</span>
                            <a href="{{ route('majors.show', $m) }}#admission" class="link font-semibold">{{ __('Explore admission requirements') }}</a>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>

        <p class="mt-4 text-xs leading-5 text-muted">{{ __('Ranked by fixed rules, not by AI: a required course for a strong interest counts first, then a required course for a possible interest, then electives.') }}</p>
        @if (session('chat_id'))<a href="{{ route('chat') }}" class="btn btn-quiet mt-3">{{ __('Back to chat') }}</a>@endif
    @else
        <x-empty icon="compass" :title="__('No recommendations yet')" class="mt-6">{{ __('Masari recommends up to five majors once it knows what you enjoy.') }}</x-empty>
    @endif
</div>
@endsection
