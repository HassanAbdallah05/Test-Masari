@extends('layouts.app')
@section('title', $career->t('title'))

@section('content')
@php $na = __('Not yet available'); @endphp
<div class="wrap">
    <x-page-head :title="$career->t('title')" :lead="$career->t('overview')" :back="route('careers.index')" :backLabel="__('All careers')" />
    @if ($career->t('category'))<p class="-mt-3 mb-8"><span class="badge badge-iris">{{ $career->t('category') }}</span></p>@endif

    <div class="grid gap-6 lg:grid-cols-[1fr_400px]">
        <div class="space-y-6">
            <section class="card" aria-labelledby="c-resp">
                <h2 id="c-resp" class="text-lg font-semibold">{{ __('Common responsibilities') }}</h2>
                @if (empty($career->t('responsibilities')))
                    <p class="mt-3 text-muted">{{ $na }}</p>
                @else
                    <ul class="mt-4 space-y-2.5">
                        @foreach ($career->t('responsibilities') as $r)
                            <li class="flex gap-3 text-deep"><span class="mt-1 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-lilac text-iris"><x-icon name="check" :size="12" /></span>{{ $r }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section class="card" aria-labelledby="c-skills">
                <h2 id="c-skills" class="text-lg font-semibold">{{ __('Relevant skills') }}</h2>
                @if (empty($career->t('skills')))
                    <p class="mt-3 text-muted">{{ $na }}</p>
                @else
                    <div class="mt-4 flex flex-wrap gap-2">@foreach ($career->t('skills') as $s)<span class="badge badge-neutral px-3 py-1.5 text-sm">{{ $s }}</span>@endforeach</div>
                @endif
            </section>
            <x-notice tone="plain">{{ __('Common paths, not guaranteed jobs.') }}</x-notice>
        </div>

        <aside class="lg:sticky lg:top-24 lg:self-start">
            <section class="rounded-card bg-lilac p-5 sm:p-6" aria-labelledby="c-majors">
                <h2 id="c-majors" class="text-lg font-semibold">{{ __('KU majors linked to this career') }}</h2>
                @if ($career->majors->isEmpty())
                    <p class="mt-3 text-muted">{{ $na }}</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach ($career->majors as $m)
                            <li class="rounded-card bg-surface p-4 shadow-sm">
                                <p class="font-semibold">{{ $m->t('name') }}</p>
                                <p class="text-sm text-muted">{{ $m->college->t('name') }}</p>
                                <a href="{{ route('majors.show', $m) }}" class="btn btn-primary btn-sm mt-3">{{ __('Go to major') }}<x-icon name="arrow" :size="16" /></a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </aside>
    </div>
</div>
@endsection
