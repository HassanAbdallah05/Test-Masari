@extends('layouts.app')
@section('title', __('Recommendation history'))

@section('content')
<div class="wrap wrap-read pb-16">
    <x-page-head :title="__('Recommendation history')" :lead="__('Every set of recommendations is saved with its date. Open one to see it as it was.')" :back="route('recommendations')" :backLabel="__('Recommendations')">
        @if ($runs->isNotEmpty())
            <x-slot:actions>
                <x-delete-all-button :action="route('recommendations.forget-all')" :question="trans_choice('{1} Delete your :count saved set of recommendations? Your interests are kept. This cannot be undone.|[2,*] Delete all :count saved sets of recommendations? Your interests are kept. This cannot be undone.', $runs->count(), ['count' => $runs->count()])" />
            </x-slot:actions>
        @endif
    </x-page-head>

    <x-recommend-start :has-saved="$hasSaved" :again="$runs->isNotEmpty()" />

    @if ($runs->isEmpty())
        <x-empty icon="compass" :title="__('No recommendations yet')" class="mt-6" />
    @else
        <ul class="rows mt-6">
            @foreach ($runs as $n => $run)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3.5 sm:px-5">
                    <a href="{{ route('recommendations', $n === 0 ? [] : ['run' => $run->id]) }}" class="min-w-0 grow basis-56 hover:text-iris">
                        <span class="block font-semibold">{{ $run->recommended_at->translatedFormat('j M Y, H:i') }} @if ($n === 0)<span class="badge badge-iris ms-1">{{ __('Latest') }}</span>@endif</span>
                        <span class="block text-sm text-muted">{{ collect($run->items)->map(fn ($i) => ($majors[$i['major_id']] ?? null)?->t('name'))->filter()->join(__(', ')) }}</span>
                    </a>
                    <x-delete-button :action="route('recommendations.forget', $run)" :name="$run->recommended_at->translatedFormat('j M Y')" />
                </li>
            @endforeach
        </ul>
    @endif
</div>
@endsection
