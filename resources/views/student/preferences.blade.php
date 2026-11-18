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

    <a href="{{ route('recommendations') }}" class="link mt-6 inline-flex items-center gap-1.5 text-sm font-semibold">{{ __('See my matches') }}<x-icon name="arrow" :size="16" /></a>
</div>
@endsection
