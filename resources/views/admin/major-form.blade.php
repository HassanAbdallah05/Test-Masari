@extends('layouts.admin')
@section('title', $major->exists ? __('Edit major') : __('Add major'))

@section('content')
@php
$rule = $major->exists ? $major->rule : null;
$lines = fn ($rel) => $major->exists ? $major->{$rel}->map(fn ($x) => $x->name_en.($x->name_ar ? ' | '.$x->name_ar : ''))->join("\n") : '';
$pair = fn ($name, $label, $type = 'input', $rows = 3) => compact('name', 'label', 'type', 'rows');
$linked = old('careers', $major->exists ? $major->careers->pluck('id')->all() : []);
@endphp
<x-admin-head :title="$major->exists ? __('Edit :name', ['name' => $major->t('name')]) : __('Add major')">
    <a href="{{ route('admin.majors') }}" class="btn btn-white btn-sm">{{ __('Back to majors') }}</a>
</x-admin-head>

<form method="POST" action="{{ $major->exists ? route('admin.majors.update', $major->id) : route('admin.majors.store') }}" class="space-y-6">
    @csrf @if ($major->exists) @method('PUT') @endif

    <section class="card space-y-4">
        <h2 class="font-semibold">{{ __('General information') }}</h2>
        <div><label class="label" for="college_id">{{ __('College') }}</label>
            <select id="college_id" name="college_id" class="field" required>
                @foreach ($colleges as $c)<option value="{{ $c->id }}" @selected(old('college_id', $major->college_id) == $c->id)>{{ $c->t('name') }}</option>@endforeach
            </select></div>
        @foreach ([$pair('name', __('Name')), $pair('field', __('Academic field')), $pair('summary', __('Short description'), 'textarea', 2), $pair('overview', __('Programme overview'), 'textarea', 4)] as $f)
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['en' => ['ltr', __('English')], 'ar' => ['rtl', __('Arabic')]] as $lang => [$dir, $langLabel])
                    @php $n = $f['name'].'_'.$lang; @endphp
                    <div><label class="label" for="{{ $n }}">{{ $f['label'] }} ({{ $langLabel }})</label>
                        @if ($f['type'] === 'textarea')<textarea id="{{ $n }}" name="{{ $n }}" rows="{{ $f['rows'] }}" class="field" dir="{{ $dir }}">{{ old($n, $major->{$n}) }}</textarea>
                        @else<input id="{{ $n }}" name="{{ $n }}" class="field" dir="{{ $dir }}" value="{{ old($n, $major->{$n}) }}" @if ($f['name'] === 'name') required @endif>@endif
                    </div>
                @endforeach
            </div>
        @endforeach
        <label class="flex min-h-11 items-center gap-2.5 text-sm font-medium"><input type="checkbox" name="verified" value="1" class="h-4 w-4 accent-iris" @checked(old('verified', $major->exists && ! $major->is_sample))>{{ __('This record has been verified against a Kuwait University source') }}</label>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="review_status">{{ __('Review status') }}</label>
                <select id="review_status" name="review_status" class="field">
                    @foreach (['approved' => __('Approved'), 'pending' => __('Pending review')] as $value => $label)<option value="{{ $value }}" @selected(old('review_status', $major->review_status ?? 'approved') === $value)>{{ $label }}</option>@endforeach
                </select>
                <p class="hint mt-1">{{ __('Students see a major only once it is approved.') }}</p>
            </div>
        </div>
        <label class="flex min-h-11 items-center gap-2.5 text-sm font-medium"><input type="checkbox" name="is_discontinued" value="1" class="h-4 w-4 accent-iris" @checked(old('is_discontinued', $major->is_discontinued))>{{ __('Kuwait University no longer offers this major') }}</label>
    </section>

    <section class="card">
        <h2 class="font-semibold">{{ __('Courses and skills') }}</h2>
        <p class="hint mt-1">{{ __('One per line, written as: English | Arabic') }}</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="courses">{{ __('Courses') }}</label><textarea id="courses" name="courses" rows="7" class="field" dir="auto">{{ old('courses', $lines('courses')) }}</textarea></div>
            <div><label class="label" for="skills">{{ __('Skills') }}</label><textarea id="skills" name="skills" rows="7" class="field" dir="auto">{{ old('skills', $lines('skills')) }}</textarea></div>
        </div>
    </section>

    <section class="card">
        <h2 class="font-semibold">{{ __('Transfer requirements') }}</h2>
        <p class="hint mt-1">{{ __('Published KU transfer rules for this major. Shown to everyone on the major page.') }}</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="transfer_en">{{ __('Transfer requirements') }} ({{ __('English') }})</label><textarea id="transfer_en" name="transfer_en" rows="4" class="field" dir="ltr">{{ old('transfer_en', $major->transfer_en) }}</textarea></div>
            <div><label class="label" for="transfer_ar">{{ __('Transfer requirements') }} ({{ __('Arabic') }})</label><textarea id="transfer_ar" name="transfer_ar" rows="4" class="field" dir="rtl">{{ old('transfer_ar', $major->transfer_ar) }}</textarea></div>
        </div>
        <div class="mt-4"><label class="label" for="transfer_source">{{ __('Source') }}</label><input id="transfer_source" name="transfer_source" class="field" dir="ltr" value="{{ old('transfer_source', $major->transfer_source) }}"></div>
    </section>

    <section class="card">
        <h2 class="font-semibold">{{ __('Quick Discovery tags') }}</h2>
        <fieldset class="mt-4"><legend class="label">{{ __('School subjects') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach (config('masari.subjects') as $s)<label class="chip"><input type="checkbox" name="related_subjects[]" value="{{ $s }}" @checked(in_array($s, old('related_subjects', $major->related_subjects ?? [])))><span>{{ __($s) }}</span></label>@endforeach</div>
        </fieldset>
        <fieldset class="mt-4"><legend class="label">{{ __('Interest areas') }}</legend>
            <div class="flex flex-wrap gap-2">@foreach (config('masari.interests') as $s)<label class="chip"><input type="checkbox" name="related_interests[]" value="{{ $s }}" @checked(in_array($s, old('related_interests', $major->related_interests ?? [])))><span>{{ __($s) }}</span></label>@endforeach</div>
        </fieldset>
    </section>

    <section class="card">
        <h2 class="font-semibold">{{ __('Related careers') }}</h2>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach ($careers as $c)<label class="chip"><input type="checkbox" name="careers[]" value="{{ $c->id }}" @checked(in_array($c->id, $linked))><span>{{ $c->t('title') }}</span></label>@endforeach
        </div>
    </section>

    <section class="card">
        <h2 class="font-semibold">{{ __('Admission rule') }}</h2>
        <p class="hint mt-1">{{ __('Weights must total 100.') }}</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div><label class="label" for="rule_cycle">{{ __('Admission year') }}</label><input id="rule_cycle" name="rule_cycle" class="field" dir="ltr" value="{{ old('rule_cycle', $rule?->cycle) }}" placeholder="2026/2027"></div>
            <div><label class="label" for="rule_min_school">{{ __('Minimum high-school percentage') }}</label><input id="rule_min_school" name="rule_min_school" type="number" min="0" max="100" step="0.01" class="field" value="{{ old('rule_min_school', $rule?->min_school) }}"></div>
            <div><label class="label" for="rule_source">{{ __('Source') }}</label><input id="rule_source" name="rule_source" class="field" value="{{ old('rule_source', $rule?->source) }}"></div>
        </div>
        <fieldset class="mt-4"><legend class="label">{{ __('Component weights (%)') }}</legend>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-5">
                @foreach (array_keys(\App\Services\AdmissionEvaluator::COMPONENTS) as $key)
                    <div><label class="hint mt-0 mb-1.5 block" for="w_{{ $key }}">{{ \App\Services\AdmissionEvaluator::componentLabel($key) }}</label>
                        <input id="w_{{ $key }}" name="rule_weights[{{ $key }}]" type="number" min="0" max="100" step="0.1" class="field" value="{{ old("rule_weights.$key", isset($rule?->weights[$key]) ? $rule->weights[$key] * 100 : '') }}"></div>
                @endforeach
            </div>
        </fieldset>
        <fieldset class="mt-4"><legend class="label">{{ __('Minimum test scores (%)') }}</legend>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach (array_slice(array_keys(\App\Services\AdmissionEvaluator::COMPONENTS), 1) as $key)
                    <div><label class="hint mt-0 mb-1.5 block" for="mt_{{ $key }}">{{ \App\Services\AdmissionEvaluator::componentLabel($key) }}</label>
                        <input id="mt_{{ $key }}" name="rule_min_tests[{{ $key }}]" type="number" min="0" max="100" step="0.1" class="field" value="{{ old("rule_min_tests.$key", $rule?->min_tests[$key] ?? '') }}"></div>
                @endforeach
            </div>
        </fieldset>
        <label class="mt-4 flex min-h-11 items-center gap-2.5 text-sm font-medium"><input type="checkbox" name="rule_demo" value="1" class="h-4 w-4 accent-iris" @checked(old('rule_demo', $rule?->is_demo ?? true))>{{ __('Demonstration rule (students see a warning that it is not official)') }}</label>
    </section>

    <div class="flex gap-3"><button class="btn btn-primary">{{ __('Save major') }}</button><a href="{{ route('admin.majors') }}" class="btn btn-quiet">{{ __('Cancel') }}</a></div>
</form>
@endsection
