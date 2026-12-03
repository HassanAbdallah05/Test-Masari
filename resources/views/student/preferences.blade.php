@extends('layouts.app')
@section('title', __('My interests and preferences'))

@section('content')
{{-- Everything Masari remembers about what the student likes, in one place. What Masari picked up from
     chats comes first, for review; what the student entered follows, with one Save. --}}
@php
$suggested = $profile->profileItems->where('is_confirmed', false);
$confirmedTags = $profile->profileItems->where('is_confirmed', true)->whereNotNull('tag_id');
$own = $profile->profileItems->where('category', 'interest')->where('is_confirmed', true)->whereNull('option_code')->whereNull('tag_id')->pluck('custom_text')->join(', ');
@endphp
<div class="wrap wrap-read pb-16">
    <x-page-head :title="__('My interests and preferences')" :lead="__('You decide what Masari remembers. Recommendations use only what is selected here.')" :back="url()->previous() === route('chat') ? route('chat') : route('profile.hub')" :backLabel="url()->previous() === route('chat') ? __('Back to chat') : __('Profile')" />

    @error('saved')<p class="mb-4 rounded-card bg-warn-bg px-4 py-3 text-sm font-medium text-warn" role="alert">{{ $message }}</p>@enderror

    @if ($suggested->isNotEmpty())
        <section class="card mb-6 sm:p-8" aria-labelledby="suggested">
            <h2 id="suggested" class="text-lg font-semibold">{{ __('Suggested by Masari') }} <span class="badge badge-warn ms-1">{{ $suggested->count() }}</span></h2>
            <p class="mt-1 text-sm text-muted">{{ __('Picked up from your chats. Confirm the ones that are right, remove the rest.') }}</p>
            <ul class="mt-4 divide-y divide-line">
                @foreach ($suggested as $item)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <span class="font-medium">{{ $item->tag?->t('name') ?? $item->custom_text }}
                            <span class="badge badge-warn ms-1">{{ __('Provisional') }}</span>
                            @if ($item->interest_stance === 'avoid')<span class="badge badge-neutral">{{ __('Wants to avoid') }}</span>@endif</span>
                        <span class="flex gap-2">
                            <form method="POST" action="{{ route('preferences.confirm', $item) }}">@csrf @method('PUT')<button class="btn btn-white btn-sm">{{ __('Confirm') }}</button></form>
                            <form method="POST" action="{{ route('preferences.forget', $item) }}">@csrf @method('DELETE')<button class="btn btn-white btn-sm text-bad">{{ __('Remove') }}</button></form>
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <form method="POST" action="{{ route('preferences.update') }}" class="card space-y-8 sm:p-8">
        @csrf @method('PUT')
        <fieldset>
            <legend class="text-lg font-semibold">{{ __('Favourite subjects') }}</legend>
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach (config('masari.subjects') as $s)
                    <label class="chip"><input type="checkbox" name="favorite_subjects[]" value="{{ $s }}" @checked(in_array($s, old('favorite_subjects', $profile->favorite_subjects ?? [])))><span>{{ __($s) }}</span></label>
                @endforeach
            </div>
        </fieldset>

        <fieldset>
            <legend class="text-lg font-semibold">{{ __('Interests') }}</legend>
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach (config('masari.interests') as $s)
                    <label class="chip"><input type="checkbox" name="interests[]" value="{{ $s }}" @checked(in_array($s, old('interests', $profile->interests ?? [])))><span>{{ __($s) }}</span></label>
                @endforeach
            </div>
            <label for="own_interests" class="label mt-5">{{ __('Other interests, in your own words') }}</label>
            <input id="own_interests" name="own_interests" maxlength="500" dir="auto" class="field h-12" value="{{ old('own_interests', $own) }}" placeholder="{{ __('For example: robotics, photography') }}">
            @error('own_interests')<p class="field-error">{{ $message }}</p>@enderror
        </fieldset>

        <div>
            <label for="career_preferences" class="text-lg font-semibold">{{ __('Careers in mind') }}</label>
            <input id="career_preferences" name="career_preferences" maxlength="500" dir="auto" class="field mt-3 h-12" value="{{ old('career_preferences', $profile->career_preferences) }}" placeholder="{{ __('For example: doctor, software developer') }}">
            @error('career_preferences')<p class="field-error">{{ $message }}</p>@enderror
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-6">
            <button class="btn btn-primary">{{ __('Save changes') }}</button>
            <button form="forget-preferences" class="btn btn-white text-bad">{{ __('Remove everything') }}</button>
        </div>
    </form>
    <form id="forget-preferences" method="POST" action="{{ route('preferences.clear') }}" x-data @submit="if (!confirm(@js(__('Remove everything Masari remembers about your interests? This cannot be undone.')))) $event.preventDefault()">@csrf @method('DELETE')</form>

    @if ($confirmedTags->isNotEmpty())
        <section class="card mt-6 sm:p-8" aria-labelledby="confirmed">
            <h2 id="confirmed" class="text-lg font-semibold">{{ __('Confirmed from your chats') }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach ($confirmedTags as $item)
                    <li class="flex items-center justify-between gap-3 py-3 text-sm">
                        <span class="font-medium">{{ $item->tag?->t('name') ?? $item->custom_text }} @if ($item->interest_stance === 'avoid')<span class="badge badge-neutral ms-1">{{ __('Wants to avoid') }}</span>@endif</span>
                        <form method="POST" action="{{ route('preferences.forget', $item) }}">@csrf @method('DELETE')<button class="btn btn-white btn-sm text-bad">{{ __('Remove') }}</button></form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Automatic saving is off unless the student turns it on. Off stops new saving only. --}}
    <div class="card mt-6 flex flex-wrap items-center justify-between gap-4 sm:p-8">
        <div class="min-w-0 basis-72 grow">
            <h2 class="font-semibold">{{ __('Let Masari remember my interests from our chats.') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ $profile->profiling_enabled ? __('On. Masari saves interests it notices as suggestions for you to review.') : __('Off. Masari uses what you say only inside the chat and saves none of it.') }}</p>
        </div>
        <x-switch :action="route('preferences.profiling')" name="profiling_enabled" :on="$profile->profiling_enabled" :label="__('Let Masari remember my interests from our chats.')" />
    </div>

    <a href="{{ route('recommendations') }}" class="link mt-6 inline-flex items-center gap-1.5 text-sm font-semibold">{{ __('See my recommendations') }}<x-icon name="arrow" :size="16" /></a>
</div>
@endsection
