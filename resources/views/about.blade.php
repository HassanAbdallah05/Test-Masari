@extends('layouts.app')
@section('title', __('How Masari works'))

@section('content')
<div class="wrap max-w-[880px]">
    <x-page-head :title="__('How Masari works')" />

    <div class="space-y-6">
        <section class="card">
            <h2 class="text-lg font-semibold">{{ __('Guidance, not an admission decision') }}</h2>
            <p class="mt-2 text-deep">{{ __('Masari checks what you enter against published Kuwait University rules and explains the result. Seats are competitive and the university decides admission.') }}</p>
        </section>

        <section class="card" id="scope">
            <h2 class="text-lg font-semibold">{{ __('Available and planned features') }}</h2>
            <div class="mt-4 grid gap-6 sm:grid-cols-2">
                <div>
                    <p class="badge badge-ok"><x-icon name="check" :size="14" />{{ __('Working now') }}</p>
                    <ul class="mt-3 space-y-2 text-sm text-deep">
                        @foreach ([__('Profile, save and resume'), __('Majors and careers'), __('Admission calculator'), __('Arabic and English'), __('Admin data management')] as $f)
                            <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-0.5 text-ok" />{{ $f }}</li>
                        @endforeach
                    </ul>
                </div>
                <div>
                    <x-planned />
                    <ul class="mt-3 space-y-2 text-sm text-deep">
                        @foreach ([__('AI ranking'), __('Licensed O*NET questionnaire'), __('Full major comparison'), __('Grade document reading (OCR)'), __('Goal planning'), __('Installable app')] as $f)
                            <li class="flex gap-2"><x-icon name="clock" :size="16" class="mt-0.5 text-warn" />{{ $f }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>

        <section class="card">
            <h2 class="text-lg font-semibold">{{ __('How recommendations are produced') }}</h2>
            <ol class="mt-4 space-y-3 text-sm text-deep">
                @foreach ([__('Your answers become six interest scores.'), __('Laravel compares them with each approved major profile (Pearson correlation).'), __('Majors are ordered by that match. After a completed eligibility check, only majors whose checked requirements you meet are ranked.'), __('The backend verifies the list. At most five are shown.'), __('Admission or transfer status is shown separately.')] as $i => $s)
                    <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-lilac text-xs font-bold text-iris-deep">{{ $i + 1 }}</span>{{ $s }}</li>
                @endforeach
            </ol>
        </section>

        <section class="card" id="ai">
            <h2 class="text-lg font-semibold">{{ __('The four AI functions') }}</h2>
            <ul class="mt-4 space-y-2.5 text-sm">
                @foreach (config('masari.ai.functions') as $key => $fn)
                    <li class="flex items-center justify-between gap-3"><span class="text-deep">{{ __($fn['label']) }}</span>@if ($key === 'assistant' && config('masari.ai.live'))<span class="badge badge-ok shrink-0">{{ __('AI connected for study questions') }}</span>@else<span class="badge badge-warn shrink-0">{{ $fn['mode'] === 'demo' ? __('Demo, no AI connected') : __('Done by an administrator') }}</span>@endif</li>
                @endforeach
            </ul>
        </section>

        <section class="card" id="sources">
            <h2 class="text-lg font-semibold">{{ __('Sources') }}</h2>
            <p class="mt-2 text-sm text-deep">{{ __('Admission weights, minimums and test eligibility come from these publications. Majors, careers and descriptions are still sample records.') }}</p>
            <ul class="mt-4 space-y-3 text-sm">
                @foreach (config('masari.sources') as $src)
                    <li><a href="{{ $src['url'] }}" class="link font-medium" target="_blank" rel="noopener" dir="ltr">{{ $src['title'] }}</a><span class="block text-muted">{{ $src['publisher'] }}</span></li>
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
