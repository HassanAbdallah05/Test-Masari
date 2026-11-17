@extends('layouts.admin')
@section('title', $scholarship->exists ? __('Edit scholarship') : __('Add scholarship'))

@section('content')
@php
$fields = [['title', __('Scholarship name'), 'input', 1], ['provider', __('Provider'), 'input', 1], ['summary', __('Short description'), 'textarea', 3],
    ['eligibility', __('Who can apply, one condition per line'), 'list', 5]];
@endphp
<x-admin-head :title="$scholarship->exists ? __('Edit :name', ['name' => $scholarship->t('title')]) : __('Add scholarship')">
    <a href="{{ route('admin.scholarships') }}" class="btn btn-white btn-sm">{{ __('Back to scholarships') }}</a>
</x-admin-head>

@if ($errors->any())<x-notice tone="warn" class="mb-6">{{ $errors->first() }}</x-notice>@endif

<form method="POST" action="{{ $scholarship->exists ? route('admin.scholarships.update', $scholarship) : route('admin.scholarships.store') }}" class="space-y-6">
    @csrf @if ($scholarship->exists) @method('PUT') @endif
    <section class="card space-y-4">
        @foreach ($fields as [$name, $label, $type, $rows])
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['en' => ['ltr', __('English')], 'ar' => ['rtl', __('Arabic')]] as $lang => [$dir, $langLabel])
                    @php $n = $name.'_'.$lang; $v = old($n, $type === 'list' ? implode("\n", $scholarship->{$n} ?? []) : $scholarship->{$n}); @endphp
                    <div><label class="label" for="{{ $n }}">{{ $label }} ({{ $langLabel }})</label>
                        @if ($type === 'input')<input id="{{ $n }}" name="{{ $n }}" class="field" dir="{{ $dir }}" value="{{ $v }}" @if ($name === 'title') required @endif>
                        @else<textarea id="{{ $n }}" name="{{ $n }}" rows="{{ $rows }}" class="field" dir="{{ $dir }}">{{ $v }}</textarea>@endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </section>
    <section class="card space-y-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="deadline">{{ __('Application deadline') }}</label><input id="deadline" type="date" name="deadline" class="field" value="{{ old('deadline', $scholarship->deadline?->toDateString()) }}"></div>
            <div><label class="label" for="url">{{ __('Official page') }}</label><input id="url" type="url" name="url" class="field" dir="ltr" placeholder="https://" value="{{ old('url', $scholarship->url) }}"></div>
        </div>
        <label class="flex min-h-11 items-center gap-2.5 text-sm font-medium"><input type="checkbox" name="verified" value="1" class="h-4 w-4 accent-iris" @checked(old('verified', $scholarship->exists && ! $scholarship->is_sample))>{{ __('This record has been checked against the official page') }}</label>
    </section>
    <div class="flex gap-3"><button class="btn btn-primary">{{ __('Save scholarship') }}</button><a href="{{ route('admin.scholarships') }}" class="btn btn-quiet">{{ __('Cancel') }}</a></div>
</form>
@endsection
