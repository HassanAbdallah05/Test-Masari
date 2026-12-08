@extends('layouts.app')
@section('title', __('Academic information'))

@section('content')
{{-- Read-only until the student chooses to edit; then Save changes or Cancel. --}}
<div class="wrap wrap-read pb-16" x-data="{ editing: {{ $errors->any() ? 'true' : 'false' }} }">
    <x-page-head :title="__('Academic information')" :back="route('profile.hub')" :backLabel="__('Profile')">
        <x-slot:actions><button type="button" x-show="!editing" @click="editing = true" class="btn btn-primary">{{ __('Edit information') }}</button></x-slot:actions>
    </x-page-head>
    <form method="POST" action="{{ route('profile.update') }}" class="card sm:p-8">
        @csrf @method('PUT')
        <fieldset :disabled="!editing" class="min-w-0 disabled:opacity-80">
            @include('student._academic-fields')
        </fieldset>
        <div x-cloak x-show="editing" class="mt-8 flex flex-wrap gap-3 border-t border-line pt-6">
            <button class="btn btn-primary">{{ __('Save changes') }}</button>
            <a href="{{ route('profile') }}" class="btn btn-white">{{ __('Cancel') }}</a>
        </div>
    </form>
</div>
@endsection
