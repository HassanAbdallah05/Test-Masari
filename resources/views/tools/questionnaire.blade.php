@extends('layouts.app')
@section('title', __('Interest profiler'))

@section('content')
{{-- The result of the optional interest profiler. The questions themselves are asked in the chat. --}}
<div class="wrap wrap-narrow pt-8 pb-16 sm:pt-14">
    <a href="{{ route('dashboard') }}" class="link mb-4 inline-flex items-center gap-1.5 text-sm font-medium"><x-icon name="arrow" :size="16" class="rotate-180 rtl:rotate-0 rtl:scale-x-100" />{{ __('Dashboard') }}</a>

    <section class="card sm:p-8">
        <h1 class="h-section">{{ __('Your six interest areas') }}</h1>
        <p class="mt-2 text-sm text-muted">{{ __('For your own reflection. This does not change your major recommendations.') }}</p>
        <ul class="mt-6 space-y-5">
            @foreach (collect($scores)->sortDesc() as $d => $v)
                <li>
                    <div class="flex items-baseline justify-between gap-3"><span class="font-semibold">{{ __(config("masari.riasec.$d.0")) }}</span><span class="text-sm font-semibold text-muted">{{ $v }} / {{ $max }}</span></div>
                    <div class="bar mt-2" role="img" aria-label="{{ $v }} / {{ $max }}"><i style="width: {{ $max ? $v / $max * 100 : 0 }}%"></i></div>
                </li>
            @endforeach
        </ul>
        <div class="mt-6 flex flex-col gap-3 sm:flex-row">
            <a href="{{ route('recommendations') }}" class="btn btn-primary">{{ __('See recommendations') }}</a>
            <a href="{{ route('questionnaire', ['retake' => 1]) }}" class="btn btn-white">{{ __('Answer again with Masari') }}</a>
        </div>
        <p class="hint mt-4">{{ __('Demo questions, not the final O*NET set.') }}</p>
    </section>
</div>
@endsection
