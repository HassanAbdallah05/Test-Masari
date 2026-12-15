@extends('layouts.app')
@section('title', __('How Masari works'))

@section('content')
<div class="wrap wrap-read">
    <x-page-head :title="__('How Masari works')" />

    <div class="space-y-6">
        <section class="card">
            <h2 class="text-lg font-semibold">{{ __('Guidance, not an admission decision') }}</h2>
            <p class="mt-2 text-deep">{{ __('Masari checks what you enter against published Kuwait University rules and explains the result. Seats are competitive and the university decides admission.') }}</p>
        </section>

        <section class="card" id="sources">
            <h2 class="text-lg font-semibold">{{ __('Sources') }}</h2>
            <p class="mt-2 text-sm text-deep">{{ __('Colleges, majors, admission weights, minimums and test rules come from these Kuwait University publications. Careers, course lists and skills are still sample records.') }}</p>
            <ul class="mt-4 space-y-3 text-sm">
                @foreach (array_merge(array_values(config('masari.documents')), config('masari.sources'), [config('masari.gpa.source')]) as $src)
                    <li>@if ($src['url'])<a href="{{ $src['url'] }}" class="link font-medium" target="_blank" rel="noopener" dir="ltr">{{ $src['title'] }}</a>@else<span class="font-medium" dir="ltr">{{ $src['title'] }}</span>@endif<span class="block text-muted">{{ $src['publisher'] }}</span></li>
                @endforeach
            </ul>
        </section>

        <section class="card" id="privacy">
            <h2 class="text-lg font-semibold">{{ __('Privacy and data') }}</h2>
            <p class="mt-2 text-sm text-deep">{{ __('Your data stays with your account.') }}</p>
            <a href="{{ route('data') }}" class="link mt-3 inline-block text-sm font-semibold">{{ __('How Masari uses your data') }}</a>
        </section>
    </div>
</div>
@endsection
