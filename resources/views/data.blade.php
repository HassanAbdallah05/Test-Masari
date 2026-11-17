@extends('layouts.app')
@section('title', __('How Masari uses your data'))

@section('content')
@php
$kept = [
    ['user', __('Your name and username'), __('To open your account and greet you.')],
    ['list', __('Your stage and stream'), __('To choose which steps and which admission rules apply to you.')],
    ['calculator', __('Your school percentage and aptitude scores (English and mathematics)'), __('To check each major\'s published requirements. A missing score is never counted as zero.')],
    ['sparkle', __('Favourite subjects, interests and a career you name'), __('To give quick, preliminary major suggestions.')],
    ['help', __('Your questionnaire answers'), __('To work out six interest scores and match them to major profiles.')],
    ['bookmark', __('Saved majors and past results'), __('So you can reopen them later without starting again.')],
    ['clock', __('Your chat with the assistant'), __('Kept for your current visit only, so the conversation can continue. It is not added to your profile.')],
];
$made = [
    [__('Eligibility'), __('Fixed rules'), __('Masari applies Kuwait University\'s published weights and minimums to your scores. No AI is involved.')],
    [__('Recommendations'), __('A formula'), __('Your interest scores are compared with each approved major profile. The same answers always give the same ranking.')],
    config('masari.ai.live')
        ? [__('Assistant'), __('Masari data and AI'), __('Majors, careers and admission come from Masari. Open questions about school and studying are answered by an AI service.')]
        : [__('Assistant'), __('Masari data'), __('It answers from the majors, careers and rules stored in Masari, and says so when it cannot answer.')],
];
@endphp
<div class="wrap max-w-[880px] pb-10">
    <x-page-head :title="__('How Masari uses your data')" />

    <div class="space-y-6">
        <section class="card" id="kept">
            <h2 class="text-lg font-semibold">{{ __('What Masari keeps and why') }}</h2>
            <ul class="mt-4 divide-y divide-line">
                @foreach ($kept as [$icon, $what, $why])
                    <li class="flex gap-3.5 py-3.5 first:pt-0 last:pb-0">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-lilac text-iris"><x-icon :name="$icon" :size="18" /></span>
                        <div><p class="font-medium">{{ $what }}</p><p class="text-sm leading-6 text-muted">{{ $why }}</p></div>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="card" id="results">
            <h2 class="text-lg font-semibold">{{ __('How your results are produced') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                @foreach ($made as [$what, $how, $detail])
                    <div class="rounded-card border border-line p-4">
                        <p class="font-semibold">{{ $what }}</p>
                        <p class="badge badge-iris mt-2">{{ $how }}</p>
                        <p class="mt-3 text-sm leading-6 text-deep">{{ $detail }}</p>
                    </div>
                @endforeach
            </div>
            @if (config('masari.ai.live'))
                <div class="mt-4 rounded-card border border-iris/25 bg-lilac p-4 text-sm leading-6 text-deep" id="ai">
                    <p class="font-semibold">{{ __('What is sent to an AI service') }}</p>
                    <ul class="mt-2 space-y-1.5">
                        <li class="flex gap-2"><x-icon name="arrow" :size="16" class="mt-1 shrink-0 text-iris" />{{ __('Sent to Claude, an AI service by Anthropic: what you type to the assistant about school and studying, the recent messages in that chat, and your stage, stream, favourite subjects and interests.') }}</li>
                        <li class="flex gap-2"><x-icon name="x" :size="16" class="mt-1 shrink-0 text-muted" />{{ __('Never sent: your name, username, school percentage and aptitude scores.') }}</li>
                        <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-1 shrink-0 text-iris" />{{ __('Questions about majors, careers and admission are answered inside Masari, without the AI service.') }}</li>
                    </ul>
                </div>
            @else
                <p class="mt-4 text-sm leading-6 text-deep">{{ __('No outside AI service is connected today, so nothing you enter leaves Masari. If one is connected later, this page will say exactly what is sent to it.') }}</p>
            @endif
            <a href="{{ route('about') }}#sources" class="link mt-3 inline-block text-sm font-semibold">{{ __('See the Kuwait University sources behind the rules') }}</a>
        </section>

        <section class="card" id="limits">
            <h2 class="text-lg font-semibold">{{ __('What Masari does not do') }}</h2>
            <ul class="mt-3 space-y-2 text-sm text-deep">
                @foreach ([__('It does not send your information to Kuwait University or anyone else.'), __('It does not decide admission. The university does.'), __('It does not treat the questionnaire as a diagnosis of you.'), __('It does not show ads or sell data.')] as $line)
                    <li class="flex gap-2"><x-icon name="x" :size="16" class="mt-1 shrink-0 text-muted" />{{ $line }}</li>
                @endforeach
            </ul>
        </section>

        <section class="card" id="control">
            <h2 class="text-lg font-semibold">{{ __('What you control') }}</h2>
            <ul class="mt-3 space-y-2 text-sm text-deep">
                <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-1 shrink-0 text-iris" />{{ __('You can change your stage, grades and scores at any time, then run the check again.') }}</li>
                <li class="flex gap-2"><x-icon name="check" :size="16" class="mt-1 shrink-0 text-iris" />{{ __('You can skip any score you do not have or do not want to enter.') }}</li>
                <li class="flex gap-2"><x-icon name="clock" :size="16" class="mt-1 shrink-0 text-warn" />{{ __('Deleting your account from inside Masari is not built yet.') }}</li>
            </ul>
            @auth
                @unless (auth()->user()->isAdmin())<a href="{{ route('profile') }}" class="btn btn-outline btn-sm mt-4">{{ __('Review my information') }}</a>@endunless
            @endauth
        </section>

        @if (config('masari.open_access'))
            <x-notice tone="warn" :title="__('Demo sign-in')">{{ __('During the demonstration there is no password, so anyone who knows a username can open that account. Enter sample grades if you prefer.') }}</x-notice>
        @endif
        <p class="text-sm text-muted">{{ __('Masari is a graduation project. This page describes how it works today and will change as the project grows.') }}</p>
    </div>
</div>
@endsection
