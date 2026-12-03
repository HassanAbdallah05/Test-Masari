@extends('layouts.app')
@section('title', __('My interests and preferences'))

@section('content')
{{-- Everything Masari remembers about what the student likes, in one place. Selected means remembered;
     the student adds, changes or removes anything, and recommendations use only what is here. --}}
<div class="wrap max-w-[760px] pb-16">
    <x-page-head :title="__('My interests and preferences')" :lead="__('You decide what Masari remembers. Suggestions use only what is selected here.')" :back="url()->previous() === route('chat') ? route('chat') : route('dashboard')" />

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
            @php $own = $profile->profileItems->where('category', 'interest')->where('is_confirmed', true)->whereNull('option_code')->whereNull('tag_id')->pluck('custom_text')->join(', '); @endphp
            <label for="own_interests" class="label mt-5">{{ __('Other interests, in your own words') }}</label>
            <input id="own_interests" name="own_interests" maxlength="500" dir="auto" class="field h-12" value="{{ old('own_interests', $own) }}" placeholder="{{ __('For example: robotics, photography') }}">
            @error('own_interests')<p class="field-error">{{ $message }}</p>@enderror
        </fieldset>

        <div>
            <label for="career_preferences" class="text-lg font-semibold">{{ __('Careers in mind') }}</label>
            <input id="career_preferences" name="career_preferences" maxlength="500" dir="auto" class="field mt-3 h-12" value="{{ old('career_preferences', $profile->career_preferences) }}" placeholder="{{ __('For example: doctor, software developer, teacher') }}">
            @error('career_preferences')<p class="field-error">{{ $message }}</p>@enderror
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-6">
            <button class="btn btn-primary">{{ __('Save') }}</button>
            <button form="forget-preferences" class="btn btn-white text-bad">{{ __('Remove everything') }}</button>
        </div>
    </form>
    <form id="forget-preferences" method="POST" action="{{ route('preferences.clear') }}">@csrf @method('DELETE')</form>

    {{-- What the companion picked up from chats. It is saved only while the student allows it, and stays provisional until confirmed. --}}
    @php $inferred = $profile->profileItems->whereNotNull('tag_id'); @endphp
    <section class="card mt-6 sm:p-8" aria-labelledby="inferred">
        <h2 id="inferred" class="text-lg font-semibold">{{ __('Picked up from your chats') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ $profile->profiling_enabled ? __('Masari saves interests it notices in your chats. Confirm the ones that are right.') : __('This is off. Masari uses what you say only inside the chat and saves none of it.') }}
            <a href="{{ route('settings') }}" class="link font-semibold">{{ __('Change in settings') }}</a></p>
        @if ($inferred->isNotEmpty())
            <ul class="mt-4 divide-y divide-line">
                @foreach ($inferred as $item)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <span class="font-medium">{{ $item->tag?->t('name') ?? $item->custom_text }}
                            <span class="badge {{ $item->is_confirmed ? 'badge-ok' : 'badge-warn' }} ms-1">{{ $item->is_confirmed ? __('Confirmed') : __('Provisional') }}</span>
                            @if ($item->interest_stance === 'avoid')<span class="badge badge-neutral">{{ __('Wants to avoid') }}</span>@endif</span>
                        <span class="flex gap-2">
                            @unless ($item->is_confirmed)<form method="POST" action="{{ route('preferences.confirm', $item) }}">@csrf @method('PUT')<button class="btn btn-white btn-sm">{{ __('Confirm') }}</button></form>@endunless
                            <form method="POST" action="{{ route('preferences.forget', $item) }}">@csrf @method('DELETE')<button class="btn btn-white btn-sm text-bad">{{ __('Remove') }}</button></form>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <a href="{{ route('recommendations') }}" class="link mt-6 inline-flex items-center gap-1.5 text-sm font-semibold">{{ __('See my matches') }}<x-icon name="arrow" :size="16" /></a>
</div>
@endsection
