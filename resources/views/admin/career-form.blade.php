@extends('layouts.admin')
@section('title', $career->exists ? __('Edit career') : __('Add career'))

@section('content')
@php
$linked = old('majors', $career->exists ? $career->majors->pluck('id')->all() : []);
$fields = [['title', __('Job title'), 'input', 1], ['category', __('Category'), 'input', 1], ['overview', __('Career overview'), 'textarea', 3],
    ['responsibilities', __('Responsibilities, one per line'), 'list', 5], ['skills', __('Skills, one per line'), 'list', 4]];
@endphp
<x-admin-head :title="$career->exists ? __('Edit :name', ['name' => $career->t('title')]) : __('Add career')">
    <a href="{{ route('admin.careers') }}" class="btn btn-white btn-sm">{{ __('Back to careers') }}</a>
</x-admin-head>

<form method="POST" action="{{ $career->exists ? route('admin.careers.update', $career->id) : route('admin.careers.store') }}" class="space-y-6">
    @csrf @if ($career->exists) @method('PUT') @endif
    <section class="card space-y-4">
        @foreach ($fields as [$name, $label, $type, $rows])
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['en' => ['ltr', __('English')], 'ar' => ['rtl', __('Arabic')]] as $lang => [$dir, $langLabel])
                    @php $n = $name.'_'.$lang; $v = old($n, $type === 'list' ? implode("\n", $career->{$n} ?? []) : $career->{$n}); @endphp
                    <div><label class="label" for="{{ $n }}">{{ $label }} ({{ $langLabel }})</label>
                        @if ($type === 'input')<input id="{{ $n }}" name="{{ $n }}" class="field" dir="{{ $dir }}" value="{{ $v }}" @if ($name === 'title') required @endif>
                        @else<textarea id="{{ $n }}" name="{{ $n }}" rows="{{ $rows }}" class="field" dir="{{ $dir }}">{{ $v }}</textarea>@endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </section>
    <section class="card">
        <h2 class="font-semibold">{{ __('Linked majors') }}</h2>
        <div class="mt-4 flex flex-wrap gap-2">
            @foreach ($majors as $m)<label class="chip"><input type="checkbox" name="majors[]" value="{{ $m->id }}" @checked(in_array($m->id, $linked))><span>{{ $m->t('name') }}</span></label>@endforeach
        </div>
    </section>
    <div class="flex gap-3"><button class="btn btn-primary">{{ __('Save career') }}</button><a href="{{ route('admin.careers') }}" class="btn btn-quiet">{{ __('Cancel') }}</a></div>
</form>
@endsection
