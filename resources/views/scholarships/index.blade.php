@extends('layouts.app')
@section('title', __('Scholarships'))

@section('content')
<div class="wrap pb-10">
    <x-page-head :title="__('Scholarships')" />
    <div class="grid gap-4 sm:gap-6 lg:grid-cols-2">
        @foreach ($scholarships as $s)
            <article x-data="{ more: false }" class="card flex flex-col">
                <div class="flex items-start gap-3.5">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-lilac text-iris"><x-icon name="award" /></span>
                    <div class="min-w-0 grow">
                        <h2 class="text-lg leading-6 font-semibold">{{ $s->t('title') }}</h2>
                        <p class="text-sm text-muted">{{ $s->t('provider') }}</p>
                    </div>
                    @if ($s->is_sample)<x-sample class="shrink-0" />@endif
                </div>
                <p class="mt-3 text-sm leading-6 text-deep">{{ $s->t('summary') }}</p>

                <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                    @if ($s->isClosed())
                        <span class="badge badge-neutral">{{ __('Closed') }}</span>
                    @elseif ($s->deadline)
                        <span class="badge badge-iris"><x-icon name="clock" :size="14" />{{ __('Apply by :date', ['date' => $s->deadline->translatedFormat('j F Y')]) }}</span>
                    @else
                        <span class="badge badge-neutral">{{ __('No deadline listed') }}</span>
                    @endif
                </div>

                @if ($s->t('eligibility'))
                    <button type="button" @click="more = !more" :aria-expanded="more" class="mt-4 inline-flex items-center gap-1.5 self-start text-sm font-semibold text-iris">
                        {{ __('Who can apply') }}<x-icon name="arrow" :size="14" class="rotate-90 transition-transform" ::class="more && '-rotate-90'" />
                    </button>
                    <ul x-cloak x-show="more" x-collapse class="mt-2 space-y-1.5 text-sm leading-6 text-deep">
                        @foreach ($s->t('eligibility') as $condition)<li class="flex gap-2"><x-icon name="check" :size="16" class="mt-1 shrink-0 text-iris" />{{ $condition }}</li>@endforeach
                    </ul>
                @endif

                <div class="mt-5 grow border-t border-line pt-4">
                    @if ($s->url)
                        <a href="{{ $s->url }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm">{{ __('Open the official page') }}<x-icon name="arrow" :size="16" /></a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>

    @if ($scholarships->isEmpty())<x-empty icon="award" :title="__('No scholarships yet')" />@endif

</div>
@endsection
