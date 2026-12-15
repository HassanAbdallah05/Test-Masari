{{-- Used by onboarding and by the academic profile page. Expects $profile, $record. --}}
@php
$stage = old('stage', $profile->education_stage);
@endphp
<div x-data="{ stage: @js($stage) }" class="space-y-8">
    <fieldset>
        <legend class="text-lg font-semibold">{{ __('What is your current academic stage?') }}</legend>
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            @foreach (config('masari.stages') as $key => $label)
                <label class="tile"><input type="radio" name="stage" value="{{ $key }}" x-model="stage"><div>{{ __($label) }}</div></label>
            @endforeach
        </div>
        @error('stage')<p class="field-error">{{ $message }}</p>@enderror
    </fieldset>

    <fieldset>
        <legend class="text-lg font-semibold">{{ __('Gender') }}</legend>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach (config('masari.genders') as $key => $label)
                <label class="chip"><input type="radio" name="gender" value="{{ $key }}" @checked(old('gender', $profile->gender) === $key)><span>{{ __($label) }}</span></label>
            @endforeach
            <label class="chip"><input type="radio" name="gender" value="" @checked(! old('gender', $profile->gender))><span>{{ __('Prefer not to say') }}</span></label>
        </div>
        @error('gender')<p class="field-error">{{ $message }}</p>@enderror
    </fieldset>

    <div x-cloak x-show="stage === 'ku'">
        <p class="text-lg font-semibold">{{ __('Current college and major') }}</p>
        <div class="mt-4">@include('student._major-picker')</div>
    </div>

    <fieldset x-show="stage !== 'ku'">
        <legend class="text-lg font-semibold">{{ __('Academic stream') }}</legend>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach (config('masari.streams') as $key => $label)
                <label class="chip"><input type="radio" name="stream" value="{{ $key }}" @checked(old('stream', $profile->actual_stream) === $key)><span>{{ __($label) }}</span></label>
            @endforeach
            <label class="chip" x-show="stage !== 'graduate'"><input type="radio" name="stream" value="" @checked(! old('stream', $profile->actual_stream)) :disabled="stage === 'graduate'"><span>{{ __('Not decided yet') }}</span></label>
        </div>
    </fieldset>

    <fieldset x-show="stage !== 'ku'">
        <legend class="text-lg font-semibold">{{ __('Grades') }}</legend>
        <div class="mt-4 max-w-xs"><x-input name="school_percentage" type="number" :label="__('High-school percentage')" :value="$record->school_percentage" min="0" max="100" step="0.01" inputmode="decimal" placeholder="—" /></div>
    </fieldset>

    <fieldset x-cloak x-show="stage === 'grade12' || stage === 'graduate'">
        <legend class="text-lg font-semibold">{{ __('Aptitude test scores') }}</legend>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            @foreach ([['apt_english', __('English aptitude test')], ['apt_math', __('Mathematics aptitude test')]] as [$name, $label])
                <x-input :name="$name" type="number" :label="$label" :value="$record->{$name}" min="0" max="100" step="0.01" inputmode="decimal" placeholder="—" />
            @endforeach
        </div>
    </fieldset>
    <p class="rounded-card bg-lilac px-4 py-3 text-sm text-deep" x-cloak x-show="stage === 'grade10' || stage === 'grade11'">{{ __('Aptitude tests open in Grade 12. Until then, explore by interest.') }}</p>

    <fieldset>
        <legend class="text-lg font-semibold">{{ __('Favourite subjects') }}</legend>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach (config('masari.subjects') as $s)
                <label class="chip"><input type="checkbox" name="favorite_subjects[]" value="{{ $s }}" @checked(in_array($s, old('favorite_subjects', $profile->favorite_subjects ?? [])))><span>{{ __($s) }}</span></label>
            @endforeach
        </div>
    </fieldset>

    <fieldset>
        <legend class="text-lg font-semibold">{{ __('Academic interests') }}</legend>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach (config('masari.interests') as $s)
                <label class="chip"><input type="checkbox" name="interests[]" value="{{ $s }}" @checked(in_array($s, old('interests', $profile->interests ?? [])))><span>{{ __($s) }}</span></label>
            @endforeach
        </div>
    </fieldset>

    <div>
        <label for="career_preferences" class="text-lg font-semibold">{{ __('Career preferences') }}</label>
        <textarea id="career_preferences" name="career_preferences" rows="3" maxlength="500" class="field mt-3">{{ old('career_preferences', $profile->career_preferences) }}</textarea>
    </div>
</div>
