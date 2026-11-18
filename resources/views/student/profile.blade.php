@extends('layouts.app')
@section('title', __('Academic profile'))

@section('content')
<div class="wrap max-w-[760px]">
    <x-page-head :title="__('Academic profile')" :back="route('dashboard')" :backLabel="__('Dashboard')" />
    <form method="POST" action="{{ route('profile.update') }}" class="card sm:p-8">
        @csrf @method('PUT')
        @include('student._academic-fields')
        <div class="mt-8 flex flex-col gap-3 border-t border-line pt-6 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-muted">@if ($record->updated_at){{ __('Grades last updated :date', ['date' => $record->updated_at->translatedFormat('j M Y')]) }}@endif</p>
            <button class="btn btn-primary">{{ __('Save profile') }}</button>
        </div>
    </form>

    <a href="{{ route('preferences') }}" class="card card-link mt-6 flex items-center gap-4">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-lilac text-iris"><x-icon name="sliders" /></span>
        <h2 class="grow font-semibold">{{ __('My interests and preferences') }}</h2>
        <x-icon name="arrow" :size="18" class="text-muted" />
    </a>

    <section class="card mt-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex gap-4">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-canvas text-muted"><x-icon name="upload" /></span>
            <div><h2 class="font-semibold">{{ __('Read grades from a document') }}</h2><p class="mt-1 text-sm text-muted">{{ __('Upload, review, confirm.') }}</p></div>
        </div>
        <x-planned class="shrink-0 self-start sm:self-center" />
    </section>
</div>
@endsection
